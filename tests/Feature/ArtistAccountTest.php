<?php

namespace Tests\Feature;

use App\Filament\Pages\UsosDeImagen;
use App\Filament\Resources\Appointments\Pages\ManageAppointments;
use App\Filament\Resources\Availability\Pages\ListAvailability;
use App\Filament\Resources\MyImages\Pages\ListMyImages;
use App\Filament\Resources\MySales\Pages\ListMySales;
use App\Filament\Resources\Sales\Pages\ListSales;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\Appointment;
use App\Models\Artist;
use App\Models\Artwork;
use App\Models\ArtworkImage;
use App\Models\Order;
use App\Models\PurchaseOption;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Notifications\PanelNotice;
use App\Support\Permisos;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/** Cuenta del artista: aprobar imágenes, disponibilidad, ventas, citas, usos de imagen y acceso. */
class ArtistAccountTest extends TestCase
{
    use RefreshDatabase;

    private const SCREENS = ['aprobar-imagenes', 'confirmar-disponibilidad', 'mis-ventas', 'citas', 'uso-de-imagenes'];

    private User $admin;

    private User $manuel;

    private User $fredy;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Filament::setCurrentPanel('panel');
        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->manuel = $this->artistUser('Manuel');
        $this->fredy = $this->artistUser('Fredy');
    }

    private function artistUser(string $name): User
    {
        $user = User::factory()->create(['role' => User::ROLE_ARTISTA, 'name' => $name]);
        $user->artist()->create(['name' => $name, 'slug' => strtolower($name), 'status' => Artist::STATUS_APROBADO, 'contact_phone' => '999888777']);

        return $user->fresh();
    }

    private function artwork(User $user, string $title): Artwork
    {
        $artwork = Artwork::create([
            'artist_id' => $user->artist->id, 'title' => $title, 'status' => Artwork::STATUS_PUBLICADO,
            'price' => 1000, 'currency' => 'PEN', 'show_price' => true, 'availability' => 'disponible',
        ]);
        $artwork->images()->create(['path' => '/obras/a.jpg']);

        return $artwork->fresh();
    }

    private function order(Artwork $artwork): Order
    {
        $option = PurchaseOption::active()->where('ships_international', true)->first();
        $this->postJson("/api/artworks/{$artwork->id}/orders", [
            'name' => 'Lucía Quispe', 'email' => 'lucia@example.com', 'phone' => '+51 984 111 222',
            'country' => 'PE', 'option_id' => $option->id, 'consent' => true,
        ])->assertCreated();

        return Order::latest('id')->first();
    }

    public function test_each_screen_follows_the_permissions_of_the_role(): void
    {
        $this->actingAs($this->manuel)->get('/panel')->assertOk()->assertSee('Imágenes por aprobar')->assertSee('Disponibilidad por confirmar');
        foreach (self::SCREENS as $screen) {
            $this->get("/panel/{$screen}")->assertOk();
        }

        // El equipo usa sus propias pantallas (las citas son la misma, con las de todos).
        $this->actingAs($this->admin)->get('/panel/citas')->assertOk();
        foreach (array_diff(self::SCREENS, ['citas']) as $screen) {
            $this->get("/panel/{$screen}")->assertForbidden();
        }
        $buyer = User::factory()->create(['role' => User::ROLE_COMPRADOR]);
        $this->actingAs($buyer);
        foreach ([...self::SCREENS, 'mi-perfil'] as $screen) {
            $this->get("/panel/{$screen}")->assertForbidden();
        }
        $this->assertNull($buyer->fresh()->artist); // abrir «Mi perfil» no le crea un perfil de artista

        // Quitar un permiso en «Roles» quita sus pantallas.
        Role::where('name', 'artista')->first()->update(['permissions' => [Permisos::OBRAS_PROPIAS]]);
        $this->actingAs($this->manuel->fresh())->get('/panel')->assertOk()->assertDontSee('Disponibilidad por confirmar');
        $this->get('/panel/aprobar-imagenes')->assertOk();
        foreach (['confirmar-disponibilidad', 'mis-ventas', 'citas', 'uso-de-imagenes'] as $screen) {
            $this->get("/panel/{$screen}")->assertForbidden();
        }
    }

    public function test_the_artist_approves_or_corrects_only_their_images(): void
    {
        $mine = $this->artwork($this->manuel, 'Apus')->images->first();
        $other = $this->artwork($this->fredy, 'Niebla')->images->first();
        $this->assertNull($mine->artist_approval);

        $this->actingAs($this->manuel);
        Livewire::test(ListMyImages::class)
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$other])
            ->callAction(TestAction::make('requestFix')->table($mine), ['note' => 'Colores muy oscuros'])
            ->assertHasNoFormErrors();
        $this->assertSame([ArtworkImage::NEEDS_FIX, 'Colores muy oscuros'], [$mine->fresh()->artist_approval, $mine->fresh()->artist_note]);
        Notification::assertSentTo($this->admin, PanelNotice::class);

        Livewire::test(ListMyImages::class)->callAction(TestAction::make('approve')->table($mine));
        $this->assertSame(ArtworkImage::APPROVED, $mine->fresh()->artist_approval);

        // La que sube él mismo ya está aprobada, y nada de esto sale en la API pública.
        $own = $mine->artwork->images()->create(['path' => '/obras/b.jpg']);
        $this->assertSame(ArtworkImage::APPROVED, $own->artist_approval);
        $public = $this->getJson('/api/artists/manuel')->assertOk()->getContent();
        foreach (['artist_approval', 'artist_note', 'image_uses', '999888777'] as $private) {
            $this->assertStringNotContainsString($private, $public);
        }
        $this->assertStringNotContainsString('999888777', $this->getJson('/api/artists')->getContent());
    }

    public function test_the_artist_answers_availability_without_seeing_the_buyer(): void
    {
        $artwork = $this->artwork($this->manuel, 'Apus');
        $order = $this->order($artwork);
        $foreign = $this->order($this->artwork($this->fredy, 'Niebla'));
        Notification::assertSentTo($this->manuel, PanelNotice::class);

        $this->actingAs($this->manuel)->get('/panel/confirmar-disponibilidad')->assertOk()
            ->assertSee('Apus')->assertDontSee('Niebla')
            ->assertDontSee('Lucía Quispe')->assertDontSee('lucia@example.com')->assertDontSee('984 111 222');
        $this->get("/panel/pedidos/{$order->id}")->assertForbidden();

        Livewire::test(ListAvailability::class)
            ->assertCanNotSeeTableRecords([$foreign])
            ->callAction(TestAction::make('confirm')->table($order));
        $this->assertSame(Order::ANSWER_YES, $order->fresh()->artist_answer);
        $this->assertSame('disponible', $artwork->fresh()->availability);

        Livewire::test(ListAvailability::class)->callAction(TestAction::make('deny')->table($order));
        $this->assertSame(Order::ANSWER_NO, $order->fresh()->artist_answer);
        $this->assertSame('no_venta', $artwork->fresh()->availability); // deja de ofrecerse
        $this->assertSame(Order::STATUS_PENDIENTE, $order->fresh()->status); // no se cancela solo

        $this->actingAs($this->admin)->get("/panel/pedidos/{$order->id}")->assertOk()->assertSee('Ya no está disponible');
    }

    public function test_the_artist_sees_their_share_and_payment(): void
    {
        $sell = fn (User $artist, string $title, ?float $commission) => Sale::register($this->artwork($artist, $title), [
            'type' => Sale::TYPE_VENTA, 'date' => now()->toDateString(), 'party_name' => 'Lucía Quispe', 'party_email' => 'lucia@example.com',
            'final_price' => 1000, 'currency' => 'PEN', 'commission_percent' => $commission,
        ], $this->admin);
        $sale = $sell($this->manuel, 'Apus', 15);
        $open = $sell($this->manuel, 'Laguna', null);
        $foreign = $sell($this->fredy, 'Niebla', 15);
        $this->assertSame(850.0, $sale->artistShare());
        $this->assertNull($open->artistShare());

        $this->actingAs($this->manuel)->get('/panel/mis-ventas')->assertOk()
            ->assertSee('850')->assertSee('Por acordar')->assertSee('Pendiente')->assertDontSee('Lucía Quispe')->assertDontSee('lucia@example.com');
        Livewire::test(ListMySales::class)->assertCanSeeTableRecords([$sale, $open])->assertCanNotSeeTableRecords([$foreign]);

        $this->actingAs($this->admin);
        Livewire::test(ListSales::class)
            ->callAction(TestAction::make('payArtist')->table($open), ['commission_percent' => 20, 'artist_paid_at' => now()->toDateString()])
            ->assertHasNoFormErrors();
        $this->assertSame(800.0, $open->fresh()->artistShare());
        $this->assertNotNull($open->fresh()->artist_paid_at);
    }

    public function test_the_artist_asks_for_an_appointment_and_the_team_confirms_it(): void
    {
        $when = now('America/Lima')->addDays(3)->setTime(10, 0);
        $this->actingAs($this->manuel);
        Livewire::test(ManageAppointments::class)
            ->callAction('create', ['starts_at' => $when->format('Y-m-d H:i:s'), 'place' => 'San Blas', 'artist_id' => $this->fredy->artist->id])
            ->assertHasNoFormErrors();
        $appointment = Appointment::sole();
        $this->assertSame($this->manuel->artist->id, (int) $appointment->artist_id); // no puede pedir por otro
        $this->assertSame(Appointment::STATUS_SOLICITADA, $appointment->status);
        $this->assertSame($when->format('d/m/Y H:i'), $appointment->when()); // hora de Perú
        Notification::assertSentTo($this->admin, PanelNotice::class);
        Livewire::test(ManageAppointments::class)->assertActionHidden(TestAction::make('confirm')->table($appointment));

        $this->actingAs($this->fredy);
        Livewire::test(ManageAppointments::class)->assertCanNotSeeTableRecords([$appointment]);

        $this->actingAs($this->admin);
        Livewire::test(ManageAppointments::class)->callAction(TestAction::make('confirm')->table($appointment));
        $this->assertSame(Appointment::STATUS_CONFIRMADA, $appointment->fresh()->status);
        Notification::assertSentTo($this->manuel, PanelNotice::class);
    }

    public function test_the_artist_decides_each_image_use(): void
    {
        $this->actingAs($this->manuel);
        Livewire::test(UsosDeImagen::class)->fillForm(['web' => true, 'redes' => true])->call('save')->assertHasNoFormErrors();
        $this->assertSame(['web', 'redes'], $this->manuel->artist->fresh()->image_uses);
        Notification::assertNothingSentTo($this->admin);

        Livewire::actingAs($this->manuel->fresh())->test(UsosDeImagen::class)->fillForm(['redes' => false])->call('save');
        $this->assertSame(['web'], $this->manuel->artist->fresh()->image_uses);
        Notification::assertSentTo($this->admin, PanelNotice::class, fn (PanelNotice $n) => str_contains($n->text, 'Redes sociales'));
        $this->actingAs($this->admin)->get("/panel/artistas/{$this->manuel->artist->id}/edit")->assertOk()->assertSee('Catálogo web');
    }

    public function test_an_access_link_lets_the_artist_create_their_password(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(ListUsers::class)
            ->mountAction(TestAction::make('accessLink')->table($this->manuel))
            ->assertSchemaStateSet(fn (array $state) => $this->assertStringContainsString('/restablecer?token=', $state['link']) ?? []);

        parse_str(parse_url($this->manuel->passwordLink(), PHP_URL_QUERY), $query);
        $this->postJson('/api/reset-password', [...$query, 'password' => 'clave-propia-1', 'password_confirmation' => 'clave-propia-1'])->assertOk();
        $this->assertTrue(Hash::check('clave-propia-1', $this->manuel->fresh()->password));

        // Quien gestiona usuarios sin ser admin no puede sacar el enlace de un admin.
        Role::create(['name' => 'recepcion', 'label' => 'Recepción', 'permissions' => [Permisos::USUARIOS]]);
        $this->actingAs(User::factory()->create(['role' => 'recepcion']));
        Livewire::test(ListUsers::class)
            ->assertActionHidden(TestAction::make('accessLink')->table($this->admin))
            ->assertActionVisible(TestAction::make('accessLink')->table($this->manuel));
    }
}
