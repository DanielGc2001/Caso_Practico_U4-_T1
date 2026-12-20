<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Habitaciones físicas (inventario). Una habitación fuera de servicio
 * (is_active = false, p. ej. mantenimiento) no se ofrece para reservar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_type_id')->constrained()->restrictOnDelete();
            $table->string('number', 10);
            $table->smallInteger('floor')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'room_type_id', 'is_active']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE rooms ADD CONSTRAINT rooms_floor_check CHECK (floor >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rooms');
    }
};
