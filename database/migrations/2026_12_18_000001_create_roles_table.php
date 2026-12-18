<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Panel único con permisos por rol: cada rol guarda su lista de permisos y users.role
 * apunta a roles.name. Los tres roles del sistema se crean aquí (no en el seeder) para
 * que existan también en producción, con los mismos accesos que tenían sus paneles.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();   // valor de users.role
            $table->string('label', 100);
            $table->json('permissions');
            $table->timestamps();
        });

        $now = now();
        DB::table('roles')->insert([
            ['name' => 'admin', 'label' => 'Administrador', 'permissions' => '[]', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'artista', 'label' => 'Artista', 'permissions' => json_encode(['obras.propias', 'perfil_artista']), 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'comprador', 'label' => 'Comprador', 'permissions' => json_encode(['solicitudes.propias']), 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('roles');
    }
};
