<?php

namespace Tests\Feature;

use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\PurchaseOptions\Pages\ManagePurchaseOptions;
use App\Models\Artist;
use App\Models\ArtistCategory;
use App\Models\Artwork;
use App\Models\Order;
use App\Models\PurchaseOption;
use App\Models\User;
use App\Notifications\NewOrder;
use App\Notifications\OrderReceived;
use App\Notifications\OrderStatusChanged;
use App\Support\PurchaseSettings;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/** Compra con opciones (presentación, marco, envío) y pedido con pago coordinado. */
class OrderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Filament::setCurrentPanel('panel');
        // «Enmarcada» ya no se vende por defecto, pero sus extras (madera, acabado…) siguen funcionando.
        PurchaseOption::where('name', 'Enmarcada')->update(['is_active' => true]);
    }

    private function artwork(array $attrs = []): Artwork
    {
        $artist = Artist::firstOrCreate(['slug' => 'rosa'], ['name' => 'Rosa Huamán', 'status' => Artist::STATUS_APROBADO]);

        return Artwork::create([
            'artist_id' => $artist->id, 'title' => 'Montaña de colores', 'status' => Artwork::STATUS_PUBLICADO,
            'price' => 280, 'currency' => 'PEN', 'show_price' => true, 'availability' => 'disponible', 'support' => 'Lienzo',
            ...$attrs,
        ]);
    }

    private function option(string $name): PurchaseOption
    {
        return PurchaseOption::where('name', $name)->sole();
    }

    private function order(Artwork $artwork, array $data = [])
    {
        return $this->postJson("/api/artworks/{$artwork->id}/orders", [
            'name' => 'Lucía Quispe', 'email' => 'lucia@example.com', 'phone' => '+51 984 000 000',
            'country' => 'PE', 'option_id' => $this->option('Enrollada en tubo')->id, 'consent' => true,
            ...$data,
        ]);
    }

    public function test_the_artwork_offers_the_options_that_fit_it_in_its_currency(): void
    {
        $offer = $this->getJson('/api/artworks/'.$this->artwork()->id)->assertOk()->json('purchase');

        $this->assertSame('PEN', $offer['currency']);
        $this->assertSame(['Enrollada en tubo', 'Bastidor profundo', 'Enmarcada'], array_column($offer['options'], 'name')); // passepartout: solo papel
        $this->assertEquals(110, collect($offer['options'])->firstWhere('name', 'Enmarcada')['price']);
        $this->assertSame(['Madera', 'Acabado', 'Protección'], array_column(collect($offer['options'])->firstWhere('name', 'Enmarcada')['extras'], 'name'));
        $this->assertSame('PE', $offer['countries'][0]['code']);

        $paper = $this->getJson('/api/artworks/'.$this->artwork(['support' => 'Papel de algodón', 'currency' => 'USD'])->id)->json('purchase');
        $this->assertContains('Con passepartout', array_column($paper['options'], 'name'));
        $this->assertEquals(16, collect($paper['options'])->firstWhere('name', 'Con passepartout')['price']);
    }

    public function test_only_available_priced_artworks_can_be_bought(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);

        foreach ([['show_price' => false], ['availability' => 'reservada'], ['is_sample' => true], ['price' => null]] as $attrs) {
            $artwork = $this->artwork($attrs);
            $this->assertNull($this->getJson("/api/artworks/{$artwork->id}")->json('purchase'));
            $this->order($artwork)->assertStatus(422);
        }

        PurchaseSettings::save(['compras_activas' => false]);
        $this->assertNull($this->getJson('/api/artworks/'.$this->artwork()->id)->json('purchase'));
    }

    public function test_an_order_is_priced_on_the_server_and_both_emails_go_out(): void
    {
        $team = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $artwork = $this->artwork();

        $response = $this->order($artwork, [
            'option_id' => $this->option('Enmarcada')->id,
            'extras' => [1, 1, 1], // Cedro, Nogal oscuro, Acrílico
            'total' => 1, // lo que mande el navegador se ignora
        ])->assertCreated();

        $order = Order::sole();
        $this->assertMatchesRegularExpression('/^AH-PED-\d{4}-000001$/', $order->code);
        $this->assertEquals(280 + 110 + 40 + 0 + 35, (float) $order->total);
        $this->assertSame('Enmarcada (Cedro, Nogal oscuro, Acrílico)', $order->presentationSummary());
        $this->actingAs($team)->get("/panel/pedidos/{$order->id}")->assertOk()->assertSee('Madera: Cedro (+ S/ 40.00)');
        $this->assertSame(Order::STATUS_PENDIENTE, $order->status);
        $response->assertJsonPath('code', $order->code)->assertJsonPath('token', $order->token);

        Notification::assertSentOnDemand(OrderReceived::class, fn ($n, $channels, AnonymousNotifiable $to) => $to->routes['mail'] === ['lucia@example.com' => 'Lucía Quispe']);
        Notification::assertSentTo($team, NewOrder::class);

        // El correo de confirmación lleva el resumen y las instrucciones de pago.
        $html = (string) (new OrderReceived($order))->toMail(new AnonymousNotifiable)->render();
        $this->assertStringContainsString($order->code, $html);
        $this->assertStringContainsString('S/ 465.00', $html);
        $this->assertStringContainsString('transferencia bancaria o Yape', $html);

        // La página privada del pedido.
        $this->getJson("/api/orders/{$order->token}")->assertOk()->assertJsonPath('status_label', 'Pendiente de pago');
        $this->getJson('/api/orders/otro-token')->assertNotFound();
    }

    public function test_frames_only_ship_inside_peru(): void
    {
        $artwork = $this->artwork();

        $this->order($artwork, ['country' => 'US', 'option_id' => $this->option('Enmarcada')->id])
            ->assertUnprocessable()->assertJsonValidationErrors('option_id');
        $this->order($artwork, ['country' => 'US'])->assertCreated();
        $this->order($artwork, ['country' => 'ZZ'])->assertUnprocessable()->assertJsonValidationErrors('country');
    }

    public function test_the_team_confirms_payment_and_the_buyer_is_notified(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $artwork = $this->artwork();
        $this->order($artwork)->assertCreated();
        $order = Order::sole();

        $this->actingAs($admin)->get('/panel/pedidos')->assertOk()->assertSee($order->code);
        $this->get("/panel/pedidos/{$order->id}")->assertOk()->assertSee('Lucía Quispe');

        Livewire::test(ViewOrder::class, ['record' => $order->id])
            ->callAction(TestAction::make('confirmPayment'), ['note' => 'Recibimos tu Yape.'])
            ->assertHasNoActionErrors();

        $this->assertSame(Order::STATUS_PAGADO, $order->fresh()->status);
        $this->assertSame('reservada', $artwork->fresh()->availability);
        Notification::assertSentOnDemand(OrderStatusChanged::class, fn (OrderStatusChanged $n) => $n->note === 'Recibimos tu Yape.');

        Livewire::test(ViewOrder::class, ['record' => $order->id])->callAction(TestAction::make('cancel'));
        $this->assertSame('disponible', $artwork->fresh()->availability);
    }

    public function test_buyers_see_only_their_orders_and_not_the_team_screens(): void
    {
        $buyer = User::factory()->create(['role' => User::ROLE_COMPRADOR, 'email' => 'lucia@example.com']);
        $this->order($this->artwork())->assertCreated();
        $this->order($this->artwork(), ['email' => 'otra@example.com'])->assertCreated();

        $this->actingAs($buyer)->get('/panel/mis-pedidos')->assertOk()->assertSee(Order::first()->code)->assertDontSee(Order::find(2)->code);
        foreach (['/panel/pedidos', '/panel/opciones-de-compra', '/panel/envios-y-pagos', '/panel/categorias-de-artistas'] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_the_team_edits_purchase_options_and_artist_categories_from_the_panel(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->actingAs($admin);
        foreach (['/panel/opciones-de-compra', '/panel/envios-y-pagos', '/panel/categorias-de-artistas'] as $url) {
            $this->get($url)->assertOk();
        }

        Livewire::test(ManagePurchaseOptions::class)
            ->callAction('create', [
                'name' => 'Lista para colgar', 'price_pen' => 20, 'price_usd' => 6, 'ships_international' => true, 'is_active' => true,
                'extras' => [['name' => 'Gancho', 'choices' => [['name' => 'Simple', 'price_pen' => 0, 'price_usd' => 0]]]],
            ])
            ->assertHasNoActionErrors();
        $this->assertTrue(PurchaseOption::where('name', 'Lista para colgar')->exists());

        // La categoría del artista sale en el catálogo y lo filtra.
        $artwork = $this->artwork();
        $artwork->artist->update(['artist_category_id' => ArtistCategory::where('slug', 'grandes-maestros')->value('id')]);
        $this->getJson('/api/artworks?category=grandes-maestros')->assertOk()
            ->assertJsonPath('data.0.artist_category.name', 'Grandes maestros')
            ->assertJsonPath('facets.categories.0.slug', 'grandes-maestros');
        $this->getJson('/api/artworks?category=nuevos-talentos')->assertOk()->assertJsonCount(0, 'data');
    }
}
