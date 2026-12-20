<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Estilo de la obra («Retrato andino realista»): se edita en el panel y se lee en la ficha. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('artworks', fn (Blueprint $table) => $table->string('style')->nullable()->after('support'));
    }

    public function down(): void
    {
        Schema::table('artworks', fn (Blueprint $table) => $table->dropColumn('style'));
    }
};
