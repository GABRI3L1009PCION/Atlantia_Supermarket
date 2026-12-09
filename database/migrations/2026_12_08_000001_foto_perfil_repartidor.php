<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Foto de perfil del repartidor: la ve él en su panel y sirve para que lo reconozcan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courier_profiles', function (Blueprint $table): void {
            $table->string('photo_path')->nullable()->after('vehicle_type');
        });
    }

    public function down(): void
    {
        Schema::table('courier_profiles', function (Blueprint $table): void {
            $table->dropColumn('photo_path');
        });
    }
};
