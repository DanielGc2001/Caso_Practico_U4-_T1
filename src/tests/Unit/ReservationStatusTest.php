<?php

namespace Tests\Unit;

use App\Enums\ReservationStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ReservationStatusTest extends TestCase
{
    /** @return array<string, array{ReservationStatus, ReservationStatus, bool}> */
    public static function transitions(): array
    {
        return [
            'pendiente → confirmada' => [ReservationStatus::Pendiente, ReservationStatus::Confirmada, true],
            'pendiente → cancelada' => [ReservationStatus::Pendiente, ReservationStatus::Cancelada, true],
            'pendiente → en_curso' => [ReservationStatus::Pendiente, ReservationStatus::EnCurso, false],
            'confirmada → en_curso' => [ReservationStatus::Confirmada, ReservationStatus::EnCurso, true],
            'confirmada → cancelada' => [ReservationStatus::Confirmada, ReservationStatus::Cancelada, true],
            'confirmada → pendiente' => [ReservationStatus::Confirmada, ReservationStatus::Pendiente, false],
            'en_curso → finalizada' => [ReservationStatus::EnCurso, ReservationStatus::Finalizada, true],
            'en_curso → cancelada' => [ReservationStatus::EnCurso, ReservationStatus::Cancelada, false],
            'finalizada → en_curso' => [ReservationStatus::Finalizada, ReservationStatus::EnCurso, false],
            'cancelada → confirmada' => [ReservationStatus::Cancelada, ReservationStatus::Confirmada, false],
        ];
    }

    #[DataProvider('transitions')]
    public function test_state_machine(ReservationStatus $from, ReservationStatus $to, bool $allowed): void
    {
        $this->assertSame($allowed, $from->canTransitionTo($to));
    }

    public function test_final_states(): void
    {
        $this->assertTrue(ReservationStatus::Finalizada->isFinal());
        $this->assertTrue(ReservationStatus::Cancelada->isFinal());
        $this->assertFalse(ReservationStatus::EnCurso->isFinal());
    }
}
