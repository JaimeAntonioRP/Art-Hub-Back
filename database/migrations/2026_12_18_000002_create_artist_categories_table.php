<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Categorías de artista (por ejemplo, emergente o consagrado). Se editan en el panel;
 * el sitio muestra la categoría en las fichas y permite filtrar el catálogo por ella.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('artist_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('slug', 80)->unique();
            $table->string('description', 255)->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::table('artists', function (Blueprint $table) {
            $table->foreignId('artist_category_id')->nullable()->after('user_id')
                ->constrained('artist_categories')->nullOnDelete();
        });

        $now = now();
        DB::table('artist_categories')->insert([
            ['name' => 'Emergente', 'slug' => 'emergente', 'description' => 'Artistas que empiezan a construir su trayectoria.', 'sort' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Consagrado', 'slug' => 'consagrado', 'description' => 'Artistas reconocidos, con exposiciones y premios.', 'sort' => 2, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::table('artists', fn (Blueprint $table) => $table->dropConstrainedForeignId('artist_category_id'));
        Schema::dropIfExists('artist_categories');
    }
};
