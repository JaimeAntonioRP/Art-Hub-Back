<?php

namespace Tests\Feature;

use App\Filament\Resources\PurchaseOptions\Pages\ManagePurchaseOptions;
use App\Models\Artist;
use App\Models\Artwork;
use App\Models\PurchaseOption;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/** «Elegir marco»: acabados a la venta, vista previa sin precios y reglas del panel. */
class FrameTest extends TestCase
{
    use RefreshDatabase;

    private const ALL = ['tubo', 'bastidor', 'flotante', 'filete', 'nogal', 'dorado', 'textil'];

    private function artwork(array $attrs = []): Artwork
    {
        $artist = Artist::firstOrCreate(['slug' => 'rosa'], ['name' => 'Rosa Huamán', 'status' => Artist::STATUS_APROBADO]);

        return Artwork::create([
            'artist_id' => $artist->id, 'title' => 'Montaña', 'status' => Artwork::STATUS_PUBLICADO, 'price' => 280,
            'currency' => 'PEN', 'show_price' => true, 'availability' => 'disponible', 'support' => 'Lienzo', ...$attrs,
        ]);
    }

    private function frame(string $style): PurchaseOption
    {
        return PurchaseOption::where('frame_style', $style)->sole();
    }

    public function test_only_finishes_with_a_price_are_sold(): void
    {
        $artwork = $this->artwork();
        $data = $this->getJson("/api/artworks/{$artwork->id}")->assertOk()->assertJsonPath('frame_preview', null)->json();
        $this->assertSame(['tubo', 'bastidor'], array_column($data['purchase']['options'], 'frame_style'));

        $this->frame('nogal')->update(['is_active' => true, 'price_pen' => 120, 'price_usd' => 33, 'image' => 'marcos/nogal.jpg']);
        $nogal = collect($this->getJson("/api/artworks/{$artwork->id}")->json('purchase.options'))->firstWhere('frame_style', 'nogal');
        $this->assertEquals(120, $nogal['price']);
        $this->assertStringEndsWith('marcos/nogal.jpg', $nogal['image_url']);
    }

    public function test_artworks_that_cannot_be_bought_preview_every_frame_without_prices(): void
    {
        foreach ([['is_sample' => true], ['availability' => 'reservada'], ['show_price' => false]] as $attrs) {
            $data = $this->getJson('/api/artworks/'.$this->artwork($attrs)->id)->assertOk()->assertJsonPath('purchase', null)->json();
            $this->assertSame(self::ALL, array_column($data['frame_preview'], 'frame_style'));
            $this->assertArrayNotHasKey('price', $data['frame_preview'][0]);
        }
    }

    public function test_orders_reject_unsold_frames_and_frames_abroad(): void
    {
        Notification::fake();
        $artwork = $this->artwork();
        $order = fn (string $style, string $country) => $this->postJson("/api/artworks/{$artwork->id}/orders", [
            'name' => 'Lucía', 'email' => 'lucia@example.com', 'country' => $country,
            'option_id' => $this->frame($style)->id, 'consent' => true,
        ]);

        $order('dorado', 'PE')->assertJsonValidationErrors('option_id');
        $this->frame('dorado')->update(['is_active' => true, 'price_pen' => 170, 'price_usd' => 46]);
        $order('dorado', 'US')->assertJsonValidationErrors('option_id');
        $order('dorado', 'PE')->assertCreated()->assertJsonPath('presentation.name', 'Dorado cusqueño')->assertJsonPath('total', 450);
    }

    public function test_the_panel_does_not_sell_a_frame_without_price(): void
    {
        Filament::setCurrentPanel('panel');
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));
        $nogal = $this->frame('nogal');
        $page = Livewire::test(ManagePurchaseOptions::class);

        $page->call('updateTableColumnState', 'is_active', (string) $nogal->id, true);
        $this->assertFalse($nogal->fresh()->is_active);

        $page->callTableAction('edit', $nogal, ['is_active' => true, 'price_pen' => 120, 'price_usd' => 0])
            ->assertHasTableActionErrors(['is_active']);
        $this->assertFalse($nogal->fresh()->is_active);

        Livewire::test(ManagePurchaseOptions::class)
            ->callTableAction('edit', $nogal, ['is_active' => true, 'price_pen' => 120, 'price_usd' => 33])
            ->assertHasNoTableActionErrors();
        $this->assertTrue($nogal->fresh()->is_active);
    }

    public function test_migration_can_be_reverted_and_applied_again(): void
    {
        $migration = require database_path('migrations/2026_12_19_000002_add_frames_to_purchase_options.php');
        $migration->down();
        $this->assertSame(['Enrollada en tubo', 'Con bastidor', 'Enmarcada', 'Con passepartout'], PurchaseOption::active()->pluck('name')->all());

        $migration->up();
        $this->assertSame(self::ALL, PurchaseOption::whereNotNull('frame_style')->orderBy('sort')->pluck('frame_style')->all());
        $this->assertFalse(PurchaseOption::firstWhere('name', 'Enmarcada')->is_active);
    }
}
