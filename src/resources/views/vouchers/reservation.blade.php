<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Comprobante {{ $reservation->code }}</title>
    <style>
        body { font-family: Arial, Helvetica, sans-serif; color: #222; margin: 40px; }
        h1 { margin: 0 0 4px; font-size: 22px; }
        table { width: 100%; border-collapse: collapse; margin-top: 24px; }
        th, td { padding: 8px; border-bottom: 1px solid #ddd; text-align: left; }
        td.num, th.num { text-align: right; }
        .totals td { border: none; }
        .muted { color: #666; font-size: 13px; }
    </style>
</head>
<body>
    <h1>{{ $tenant->name }}</h1>
    <div class="muted">Comprobante de reserva <strong>{{ $reservation->code }}</strong> · confirmada el {{ $reservation->confirmed_at?->format('d/m/Y H:i') }}</div>
    <p>Huésped: {{ $reservation->user->name }} &lt;{{ $reservation->user->email }}&gt;<br>
       Llegada: <strong>{{ $reservation->check_in->format('d/m/Y') }}</strong> ·
       Salida: <strong>{{ $reservation->check_out->format('d/m/Y') }}</strong> ·
       {{ $reservation->nights }} noches · {{ $reservation->guests }} huéspedes<br>
       Referencia de pago: {{ $reservation->payment_reference }}</p>

    <table>
        <thead>
            <tr><th>Habitación</th><th>Tipo</th><th class="num">Noches</th><th class="num">Tarifa/noche</th><th class="num">Total</th></tr>
        </thead>
        <tbody>
            @foreach ($reservation->stays as $stay)
                <tr>
                    <td>{{ $stay->room->number }}</td>
                    <td>{{ $stay->roomType->name }}</td>
                    <td class="num">{{ $stay->nights }}</td>
                    <td class="num">${{ $stay->nightly_rate }}</td>
                    <td class="num">${{ $stay->line_total }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot class="totals">
            <tr><td colspan="4" class="num">Subtotal</td><td class="num">${{ $reservation->subtotal }}</td></tr>
            <tr><td colspan="4" class="num">IVA</td><td class="num">${{ $reservation->tax }}</td></tr>
            <tr><td colspan="4" class="num"><strong>Total</strong></td><td class="num"><strong>${{ $reservation->total }}</strong></td></tr>
        </tfoot>
    </table>
</body>
</html>
