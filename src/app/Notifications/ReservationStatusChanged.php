<?php

namespace App\Notifications;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ReservationStatusChanged extends Notification
{
    use Queueable;

    public function __construct(public readonly Reservation $reservation)
    {
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $r = $this->reservation;

        $line = match ($r->status) {
            ReservationStatus::Pendiente => 'Recibimos tu reserva. Tienes '.config('reservations.pending_ttl_minutes').' minutos para pagarla antes de que se libere.',
            ReservationStatus::Confirmada => 'Tu reserva está confirmada. ¡Te esperamos!',
            ReservationStatus::EnCurso => 'Bienvenido. Tu check-in quedó registrado.',
            ReservationStatus::Finalizada => 'Gracias por tu visita. Tu check-out quedó registrado.',
            ReservationStatus::Cancelada => 'Tu reserva fue cancelada y las habitaciones quedaron liberadas.',
        };

        return (new MailMessage)
            ->subject("Reserva {$r->code}: {$r->status->label()}")
            ->greeting("Hola {$notifiable->name},")
            ->line($line)
            ->line("Estadía: {$r->check_in->format('d/m/Y')} al {$r->check_out->format('d/m/Y')} ({$r->nights} noches)")
            ->line('Total: $'.$r->total);
    }
}
