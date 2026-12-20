<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «Elegir marco»: las opciones de compra ganan un estilo de marco (para la vista previa de la
 * ficha), una imagen de muestra y la marca de «se puede probar». Los marcos nuevos nacen fuera
 * de venta: el equipo los activa en el panel cuando les pone precio.
 */
return new class extends Migration
{
    private const FRAMES = [
        ['Flotante', 'flotante', 'Marco delgado separado de la obra por una pequeña sombra: parece flotar. Elegante y contemporáneo.'],
        ['Filete blanco con café', 'filete', 'Marco de madera café con un filete blanco interior. Clásico y versátil para el hogar.'],
        ['Nogal', 'nogal', 'Marco de madera en tono nogal. Cálido y natural.'],
        ['Dorado cusqueño', 'dorado', 'Marco tallado con pan de oro, inspirado en la tradición de la Escuela Cusqueña. Para piezas de colección.'],
        ['Textil andino', 'textil', 'Marco con detalle de tejido andino. Identidad local, ideal como regalo.'],
    ];

    public function up(): void
    {
        Schema::table('purchase_options', function (Blueprint $table) {
            $table->string('frame_style', 20)->nullable()->after('description');
            $table->string('image', 2048)->nullable()->after('frame_style');
            $table->boolean('show_in_preview')->default(false)->after('is_active');
        });

        $options = fn () => DB::table('purchase_options');
        $options()->where('name', 'Enrollada en tubo')->update([
            'description' => 'Lienzo sin bastidor, protegido en un tubo rígido. La opción más económica y la ideal para envío internacional: la enmarcas en tu destino.',
            'frame_style' => 'tubo', 'show_in_preview' => true, 'sort' => 1, 'updated_at' => now(),
        ]);
        $options()->where('name', 'Con bastidor')->update([
            'name' => 'Bastidor profundo',
            'description' => 'Lienzo tensado en un bastidor grueso, sin marco, con los bordes pintados. Moderno y listo para colgar.',
            'frame_style' => 'bastidor', 'show_in_preview' => true, 'sort' => 2, 'updated_at' => now(),
        ]);
        // «Enmarcada» se reemplaza por los marcos de abajo. No se borra: se puede reactivar en el panel.
        $options()->where('name', 'Enmarcada')->update(['is_active' => false, 'sort' => 9, 'updated_at' => now()]);
        $options()->where('name', 'Con passepartout')->update(['sort' => 8]);

        foreach (self::FRAMES as $i => [$name, $style, $description]) {
            $options()->insert([
                'name' => $name, 'description' => $description, 'frame_style' => $style,
                'price_pen' => 0, 'price_usd' => 0, 'ships_international' => false, 'is_default' => false,
                'is_active' => false, 'show_in_preview' => true, 'sort' => $i + 3,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        $options = fn () => DB::table('purchase_options');
        $options()->whereIn('frame_style', array_column(self::FRAMES, 1))->delete();
        $options()->where('name', 'Enrollada en tubo')->update(['description' => 'Sin marco, protegida en un tubo. Llega lista para enmarcar.']);
        $options()->where('name', 'Bastidor profundo')->update(['name' => 'Con bastidor', 'description' => 'Tensada en un bastidor de madera, lista para colgar.']);
        $options()->where('name', 'Enmarcada')->update(['is_active' => true, 'sort' => 3]);
        $options()->where('name', 'Con passepartout')->update(['sort' => 4]);

        Schema::table('purchase_options', fn (Blueprint $table) => $table->dropColumn(['frame_style', 'image', 'show_in_preview']));
    }
};
