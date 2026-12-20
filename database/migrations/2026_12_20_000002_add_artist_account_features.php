<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cuenta del artista: visto bueno de las imágenes, confirmar la disponibilidad de una obra
 * pedida, sus ventas con lo que le corresponde, citas de digitalización y los usos de imagen
 * que autoriza. Los permisos nuevos se agregan al rol «artista».
 */
return new class extends Migration
{
    private const PERMISSIONS = ['ventas.propias', 'citas.propias'];

    public function up(): void
    {
        Schema::table('artwork_images', function (Blueprint $table) {
            $table->string('artist_approval', 20)->nullable(); // vacío: el artista no respondió
            $table->text('artist_note')->nullable();
            $table->timestamp('artist_answered_at')->nullable();
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->string('artist_answer', 20)->nullable();
            $table->timestamp('artist_answered_at')->nullable();
        });
        Schema::table('sales', function (Blueprint $table) {
            $table->decimal('commission_percent', 5, 2)->nullable();
            $table->date('artist_paid_at')->nullable();
        });
        Schema::table('artists', function (Blueprint $table) {
            $table->json('image_uses')->nullable(); // lo que no está en la lista no está autorizado
            $table->timestamp('image_uses_at')->nullable();
        });
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artist_id')->constrained()->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->string('place', 160);
            $table->text('note')->nullable();
            $table->string('status', 20)->default('solicitada')->index();
            $table->timestamps();
        });

        $this->editArtistRole(fn (array $p) => array_values(array_unique([...$p, ...self::PERMISSIONS])));
    }

    public function down(): void
    {
        $this->editArtistRole(fn (array $p) => array_values(array_diff($p, self::PERMISSIONS)));
        Schema::dropIfExists('appointments');
        Schema::table('artists', fn (Blueprint $table) => $table->dropColumn(['image_uses', 'image_uses_at']));
        Schema::table('sales', fn (Blueprint $table) => $table->dropColumn(['commission_percent', 'artist_paid_at']));
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['artist_answer', 'artist_answered_at']));
        Schema::table('artwork_images', fn (Blueprint $table) => $table->dropColumn(['artist_approval', 'artist_note', 'artist_answered_at']));
    }

    private function editArtistRole(callable $edit): void
    {
        if ($role = DB::table('roles')->where('name', 'artista')->first()) {
            DB::table('roles')->where('id', $role->id)
                ->update(['permissions' => json_encode($edit(json_decode($role->permissions, true) ?: []))]);
        }
    }
};
