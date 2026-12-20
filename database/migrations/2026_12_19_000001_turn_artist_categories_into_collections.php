<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Colecciones de autor: las categorías de artista pasan a ser las colecciones del sitio, con
 * precio referencial, estado, estilo de sala e imagen. Las dos categorías de ejemplo se
 * renombran (no se borran) para que un artista ya asignado conserve la suya.
 * También agrega la sección a la portada, después de la imagen principal.
 */
return new class extends Migration
{
    private const COLLECTIONS = [
        ['from' => 'consagrado', 'name' => 'Grandes maestros', 'slug' => 'grandes-maestros', 'status' => 'proximamente', 'theme' => 'noche',
            'price_label' => 'Más de 3,000 USD',
            'description' => 'Artistas consagrados del Cusco, con trayectoria reconocida, exposiciones y obra en colecciones.'],
        ['from' => null, 'name' => 'En ascenso', 'slug' => 'en-ascenso', 'status' => 'proximamente', 'theme' => 'claro',
            'price_label' => 'De 500 a 3,000 USD',
            'description' => 'Artistas con camino recorrido, exposiciones y producción constante.'],
        ['from' => 'emergente', 'name' => 'Nuevos talentos', 'slug' => 'nuevos-talentos', 'status' => 'proximamente', 'theme' => 'claro',
            'price_label' => 'Menos de 500 USD',
            'description' => 'Artistas jóvenes o egresados que empiezan a mostrar su obra. Incluye grabados y formatos pequeños.'],
        ['from' => null, 'name' => 'Autodidactas', 'slug' => 'autodidactas', 'status' => 'disponible', 'theme' => 'claro',
            'price_label' => 'Según cada obra',
            'description' => 'Artistas que pintan y aprenden por sí solos, sin formación académica.'],
    ];

    public function up(): void
    {
        Schema::table('artist_categories', function (Blueprint $table) {
            $table->string('price_label', 120)->nullable()->after('description');
            $table->string('status', 20)->default('proximamente')->after('price_label');
            $table->string('theme', 20)->default('claro')->after('status');
            $table->string('image', 2048)->nullable()->after('theme');
        });

        foreach (self::COLLECTIONS as $i => $collection) {
            $from = $collection['from'];
            unset($collection['from']);
            $values = [...$collection, 'sort' => $i + 1, 'updated_at' => now()];

            $id = DB::table('artist_categories')->where('slug', $collection['slug'])->value('id')
                ?? ($from ? DB::table('artist_categories')->where('slug', $from)->value('id') : null);

            $id
                ? DB::table('artist_categories')->where('id', $id)->update($values)
                : DB::table('artist_categories')->insert([...$values, 'created_at' => now()]);
        }

        $this->editHome(function (array $blocks) {
            if (in_array('collections', array_column($blocks, 'type'), true)) {
                return $blocks;
            }
            $position = ($blocks[0]['type'] ?? null) === 'hero' ? 1 : 0;
            array_splice($blocks, $position, 0, [['type' => 'collections', 'data' => [
                'eyebrow' => 'Colecciones de autor',
                'title' => 'Elige por la trayectoria del artista',
                'intro' => 'Obra única de artistas del Cusco, con código ArtHub y registro de procedencia. El artista conserva cada obra hasta que se vende.',
            ]]]);

            return $blocks;
        });
    }

    public function down(): void
    {
        $this->editHome(fn (array $blocks) => array_values(array_filter($blocks, fn ($b) => $b['type'] !== 'collections')));

        // Vuelven los nombres de ejemplo; las colecciones nuevas quedan como categorías simples.
        DB::table('artist_categories')->where('slug', 'grandes-maestros')->update(['name' => 'Consagrado', 'slug' => 'consagrado']);
        DB::table('artist_categories')->where('slug', 'nuevos-talentos')->update(['name' => 'Emergente', 'slug' => 'emergente']);

        Schema::table('artist_categories', fn (Blueprint $table) => $table->dropColumn(['price_label', 'status', 'theme', 'image']));
    }

    private function editHome(callable $edit): void
    {
        $home = DB::table('pages')->where('slug', 'inicio')->first();
        if ($home) {
            $blocks = $edit(json_decode($home->blocks ?? '[]', true) ?: []);
            DB::table('pages')->where('id', $home->id)->update(['blocks' => json_encode($blocks)]);
        }
    }
};
