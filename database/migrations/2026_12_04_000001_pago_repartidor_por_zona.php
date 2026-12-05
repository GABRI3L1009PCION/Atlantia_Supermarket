<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pago fijo al repartidor por zona: lo que recibe por cada entrega en ese lugar.
 * La diferencia con el costo de envio queda para Atlantia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_zones', function (Blueprint $table): void {
            $table->decimal('pago_repartidor', 8, 2)->nullable()->after('costo_base');
        });

        DB::table('delivery_zones')->where('municipio', 'Santo Tomas')->update(['pago_repartidor' => 20]);
        DB::table('delivery_zones')->where('municipio', 'Puerto Barrios')->update(['pago_repartidor' => 30]);
    }

    public function down(): void
    {
        Schema::table('delivery_zones', function (Blueprint $table): void {
            $table->dropColumn('pago_repartidor');
        });
    }
};
