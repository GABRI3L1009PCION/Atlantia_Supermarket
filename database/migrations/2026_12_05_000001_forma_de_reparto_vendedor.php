<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Forma de reparto de cada tienda: ella misma (gratis o cobrando su envio) o repartidor de Atlantia.
 * Cada pedido guarda quien lo reparte, y la venta en efectivo cobrada por la tienda queda marcada
 * para descontarle la comision de sus siguientes pagos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendors', function (Blueprint $table): void {
            $table->string('modo_entrega', 20)->nullable()->after('status');
        });

        Schema::table('pedidos', function (Blueprint $table): void {
            $table->string('reparto_por', 20)->default('atlantia')->after('tipo_entrega')->index();
        });

        Schema::table('payment_splits', function (Blueprint $table): void {
            $table->boolean('cobrado_por_vendedor')->default(false)->after('monto_neto_vendedor');
        });
    }

    public function down(): void
    {
        Schema::table('payment_splits', function (Blueprint $table): void {
            $table->dropColumn('cobrado_por_vendedor');
        });

        Schema::table('pedidos', function (Blueprint $table): void {
            $table->dropIndex(['reparto_por']);
            $table->dropColumn('reparto_por');
        });

        Schema::table('vendors', function (Blueprint $table): void {
            $table->dropColumn('modo_entrega');
        });
    }
};
