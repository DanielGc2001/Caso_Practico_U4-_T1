<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tipos de habitación de cada hotel (Simple, Doble, Suite...): definen la
 * capacidad máxima de huéspedes y la tarifa por noche.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('room_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('capacity');
            $table->decimal('nightly_rate', 10, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            // El código es único dentro de cada hotel, no en toda la plataforma.
            $table->unique(['tenant_id', 'code']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE room_types ADD CONSTRAINT room_types_capacity_check CHECK (capacity BETWEEN 1 AND 20)');
            DB::statement('ALTER TABLE room_types ADD CONSTRAINT room_types_rate_check CHECK (nightly_rate >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('room_types');
    }
};
