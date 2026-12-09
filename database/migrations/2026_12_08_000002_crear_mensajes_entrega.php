<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chat interno entre el cliente y el repartidor de una entrega.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mensajes_entrega', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('delivery_route_id')->constrained('delivery_routes')->cascadeOnDelete();
            $table->foreignId('autor_id')->constrained('users')->cascadeOnDelete();
            $table->string('rol', 20);
            $table->string('texto', 500);
            $table->timestamp('leido_at')->nullable();
            $table->timestamps();

            $table->index(['delivery_route_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mensajes_entrega');
    }
};
