<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cuentas de Atlantia donde el cliente paga por transferencia o deposito.
 * Se administran desde el panel en lugar del archivo del servidor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cuentas_bancarias', function (Blueprint $table): void {
            $table->id();
            $table->string('banco', 120);
            $table->string('tipo', 20)->default('monetaria');
            $table->string('numero', 40);
            $table->string('titular', 120);
            $table->boolean('activa')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cuentas_bancarias');
    }
};
