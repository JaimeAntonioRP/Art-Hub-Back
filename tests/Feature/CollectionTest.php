<?php

namespace Tests\Feature;

use App\Filament\Resources\ArtistCategories\Pages\ManageArtistCategories;
use App\Models\Artist;
use App\Models\ArtistCategory;
use App\Models\Artwork;
use App\Models\Page;
use App\Models\User;
use Database\Seeders\SiteContentSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class CollectionTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_19_000001_turn_artist_categories_into_collections.php';

    public function test_the_four_collections_are_public_and_only_autodidactas_is_available(): void
    {
        $artist = Artist::create(['name' => 'Rosa', 'slug' => 'rosa', 'status' => 'aprobado',
            'artist_category_id' => ArtistCategory::where('slug', 'autodidactas')->value('id')]);
        Artwork::create(['artist_id' => $artist->id, 'title' => 'Publicada', 'status' => 'publicado']);
        Artwork::create(['artist_id' => $artist->id, 'title' => 'Borrador']);

        $collections = $this->getJson('/api/collections')->assertOk()->assertJsonCount(4)->json();

        $this->assertSame(['grandes-maestros', 'en-ascenso', 'nuevos-talentos', 'autodidactas'], array_column($collections, 'slug'));
        $this->assertSame(['proximamente', 'proximamente', 'proximamente', 'disponible'], array_column($collections, 'status'));
        $this->assertSame([0, 0, 0, 1], array_column($collections, 'total_obras'));
        $this->assertSame('noche', $collections[0]['theme']);
        $this->assertNull($collections[0]['image_url']);
    }

    public function test_home_page_block_brings_the_collections(): void
    {
        $this->seed(SiteContentSeeder::class);

        $this->getJson('/api/pages/inicio')->assertOk()
            ->assertJsonPath('blocks.1.type', 'collections')
            ->assertJsonCount(4, 'blocks.1.data.collections');
    }

    public function test_migration_keeps_assigned_artists_and_edited_home_blocks(): void
    {
        $migration = require database_path(self::MIGRATION);
        $migration->down();

        $old = DB::table('artist_categories')->where('slug', 'consagrado')->value('id');
        $artist = Artist::create(['name' => 'Rosa', 'slug' => 'rosa', 'artist_category_id' => $old]);
        Page::create(['slug' => 'inicio', 'title' => 'Inicio', 'blocks' => [
            ['type' => 'hero', 'data' => ['title' => 'Portada editada']],
            ['type' => 'cta', 'data' => ['title' => 'Fin']],
        ]]);

        $migration->up();

        $this->assertSame('grandes-maestros', $artist->fresh()->category->slug);
        $this->assertSame(4, ArtistCategory::count());
        $blocks = Page::firstWhere('slug', 'inicio')->blocks;
        $this->assertSame(['hero', 'collections', 'cta'], array_column($blocks, 'type'));
        $this->assertSame('Portada editada', $blocks[0]['data']['title']);
    }

    public function test_admin_edits_a_collection_from_the_panel(): void
    {
        Filament::setCurrentPanel('panel');
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));
        $collection = ArtistCategory::firstWhere('slug', 'en-ascenso');

        Livewire::test(ManageArtistCategories::class)
            ->callTableAction('edit', $collection, ['status' => 'disponible', 'price_label' => 'De 600 a 3,000 USD'])
            ->assertHasNoTableActionErrors();

        $this->assertSame('disponible', $collection->fresh()->status);
        $this->assertSame('De 600 a 3,000 USD', $collection->fresh()->price_label);
    }
}
