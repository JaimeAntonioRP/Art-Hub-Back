<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Compra con opciones (sin pago en línea): el comprador elige cómo recibe la obra
 * (enrollada, con bastidor, enmarcada…), sus extras y el país; se guarda un pedido y
 * el equipo coordina el pago. Las opciones se editan en el panel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_options', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('description', 255)->nullable();
            $table->decimal('price_pen', 10, 2)->default(0); // adicional sobre el precio de la obra
            $table->decimal('price_usd', 10, 2)->default(0);
            $table->boolean('ships_international')->default(false); // false: solo envíos dentro del Perú
            $table->json('supports')->nullable();  // solo para estos soportes (vacío: todos)
            $table->json('extras')->nullable();    // [{name, choices: [{name, price_pen, price_usd}]}]
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->nullable()->unique();
            $table->string('token', 64)->unique(); // enlace privado de la página del pedido
            $table->foreignId('artwork_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('buyer_name', 120);
            $table->string('buyer_email');
            $table->string('buyer_phone', 40)->nullable();
            $table->string('country', 2);
            $table->string('city', 120)->nullable();
            $table->text('message')->nullable();
            $table->json('presentation'); // copia de la opción elegida: {id, name, price}
            $table->json('extras')->nullable(); // [{group, choice, price}]
            $table->string('currency', 3);
            $table->decimal('base_price', 12, 2);
            $table->decimal('options_price', 12, 2)->default(0);
            $table->decimal('total', 12, 2); // sin el envío, que se cotiza aparte
            $table->string('status', 20)->default('pendiente_pago')->index();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->text('admin_notes')->nullable();
            $table->timestamps();
        });

        $now = now();
        $row = fn (array $o) => [
            'description' => null, 'supports' => null, 'extras' => null, 'is_default' => false,
            'is_active' => true, 'created_at' => $now, 'updated_at' => $now, ...$o,
        ];
        DB::table('purchase_options')->insert([
            $row(['name' => 'Enrollada en tubo', 'description' => 'Sin marco, protegida en un tubo. Llega lista para enmarcar.', 'price_pen' => 0, 'price_usd' => 0, 'ships_international' => true, 'is_default' => true, 'sort' => 1]),
            $row(['name' => 'Con bastidor', 'description' => 'Tensada en un bastidor de madera, lista para colgar.', 'price_pen' => 45, 'price_usd' => 12, 'ships_international' => false, 'sort' => 2]),
            $row(['name' => 'Enmarcada', 'description' => 'Con marco de madera hecho a medida.', 'price_pen' => 110, 'price_usd' => 30, 'ships_international' => false, 'sort' => 3,
                'extras' => json_encode([
                    ['name' => 'Madera', 'choices' => [['name' => 'Pino', 'price_pen' => 0, 'price_usd' => 0], ['name' => 'Cedro', 'price_pen' => 40, 'price_usd' => 11]]],
                    ['name' => 'Acabado', 'choices' => [['name' => 'Natural', 'price_pen' => 0, 'price_usd' => 0], ['name' => 'Nogal oscuro', 'price_pen' => 0, 'price_usd' => 0], ['name' => 'Pan de oro', 'price_pen' => 60, 'price_usd' => 16]]],
                    ['name' => 'Protección', 'choices' => [['name' => 'Sin vidrio', 'price_pen' => 0, 'price_usd' => 0], ['name' => 'Acrílico', 'price_pen' => 35, 'price_usd' => 10]]],
                ], JSON_UNESCAPED_UNICODE)]),
            $row(['name' => 'Con passepartout', 'description' => 'Paspartú y marco, para obras en papel.', 'price_pen' => 60, 'price_usd' => 16, 'ships_international' => false, 'supports' => json_encode(['papel']), 'sort' => 4]),
        ]);

        // El comprador ve también sus pedidos en el panel.
        $buyer = DB::table('roles')->where('name', 'comprador')->first();
        if ($buyer) {
            $permissions = array_values(array_unique([...json_decode($buyer->permissions, true) ?: [], 'pedidos.propios']));
            DB::table('roles')->where('id', $buyer->id)->update(['permissions' => json_encode($permissions)]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
        Schema::dropIfExists('purchase_options');
    }
};
