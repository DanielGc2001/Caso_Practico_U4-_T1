<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cabecera transaccional de la reserva.
 * Máquina de estados: pendiente → confirmada → en_curso → finalizada | cancelada
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('code', 30)->nullable();
            $table->string('status', 20)->default('pendiente');
            $table->date('check_in');
            $table->date('check_out');
            $table->unsignedSmallInteger('nights');
            $table->unsignedSmallInteger('guests');
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('tax', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->text('notes')->nullable();
            $table->string('payment_reference', 64)->nullable();
            $table->string('idempotency_key', 80)->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamp('checked_out_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'code']);
            $table->unique(['tenant_id', 'idempotency_key']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'check_in']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_status_check CHECK (status IN ('pendiente','confirmada','en_curso','finalizada','cancelada'))");
            DB::statement('ALTER TABLE reservations ADD CONSTRAINT reservations_dates_check CHECK (check_out > check_in)');
            DB::statement('ALTER TABLE reservations ADD CONSTRAINT reservations_guests_check CHECK (guests > 0)');
            DB::statement('ALTER TABLE reservations ADD CONSTRAINT reservations_amounts_check CHECK (subtotal >= 0 AND tax >= 0 AND total >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reservations');
    }
};
