<?php

return [

    // IVA aplicado al subtotal del hospedaje (Ecuador: 15 %).
    'tax_rate' => (float) env('RESERVATIONS_TAX_RATE', 0.15),

    // Estadía máxima permitida por reserva.
    'max_nights' => 30,

    // Minutos que una reserva puede quedar "pendiente" sin pago antes de liberarse.
    'pending_ttl_minutes' => (int) env('RESERVATIONS_PENDING_TTL', 30),

];
