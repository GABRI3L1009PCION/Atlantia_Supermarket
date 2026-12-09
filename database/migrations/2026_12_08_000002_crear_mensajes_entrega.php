<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chat interno entre el cliente y el repartidor de una entrega.
 * Sirve para pedidos de Atlantia Store (delivery_route_id) y de tiendas online (external_delivery_order_id).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mensajes_entrega', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('delivery_route_id')->nullable()->constrained('delivery_routes')->cascadeOnDelete();
            $table->foreignId('external_delivery_order_id')->nullable()->constrained('external_delivery_orders')->cascadeOnDelete();
            $table->foreignId('autor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('rol', 20);
            $table->string('texto', 500);
            $table->timestamp('leido_at')->nullable();
            $table->timestamps();

            $table->index(['delivery_route_id', 'id']);
            $table->index(['external_delivery_order_id', 'id']);
        });

        /* Enlace secreto para que el cliente de una tienda online vea su envío y chatee sin cuenta. */
        Schema::table('external_delivery_orders', function (Blueprint $table): void {
            $table->string('enlace_cliente', 64)->nullable()->unique()->after('confirmation_code');
        });
    }

    public function down(): void
    {
        Schema::table('external_delivery_orders', function (Blueprint $table): void {
            $table->dropUnique(['enlace_cliente']);
            $table->dropColumn('enlace_cliente');
        });

        Schema::dropIfExists('mensajes_entrega');
    }
};
