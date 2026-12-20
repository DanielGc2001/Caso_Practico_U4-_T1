<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla puente de la relación muchos a muchos reservas ↔ habitaciones,
 * con datos propios: tarifa congelada, noches y fechas de ocupación.
 *
 * Integridad delegada a PostgreSQL: la restricción EXCLUDE (con btree_gist)
 * impide que una misma habitación tenga dos ocupaciones activas cuyos
 * rangos de fechas se crucen. Aunque la aplicación fallara, la base de
 * datos rechaza la doble reserva.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');
        }

        Schema::create('reservation_rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reservation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_id')->constrained()->restrictOnDelete();
            $table->foreignId('room_type_id')->constrained()->restrictOnDelete();
            $table->date('check_in');
            $table->date('check_out');
            $table->decimal('nightly_rate', 10, 2);
            $table->unsignedSmallInteger('nights');
            $table->decimal('line_total', 12, 2);
            // false cuando la reserva se cancela: la habitación queda libre otra vez.
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['reservation_id', 'room_id']);
            $table->index(['room_id', 'check_in', 'check_out']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE reservation_rooms ADD CONSTRAINT reservation_rooms_dates_check CHECK (check_out > check_in)');
            DB::statement(<<<'SQL'
                ALTER TABLE reservation_rooms
                ADD CONSTRAINT reservation_rooms_no_overlap
                EXCLUDE USING gist (
                    room_id WITH =,
                    daterange(check_in, check_out, '[)') WITH &&
                ) WHERE (is_active)
            SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_rooms');
    }
};
