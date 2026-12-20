<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Clave de firma de los tokens JWT (HS256)
    |--------------------------------------------------------------------------
    |
    | Si no se define JWT_SECRET se deriva de APP_KEY. En producción conviene
    | una clave propia y larga (php -r "echo bin2hex(random_bytes(32));").
    |
    */

'secret' => env('JWT_SECRET') ?: env('APP_KEY'),
    // Minutos de validez del token de acceso.
    'ttl' => (int) env('JWT_TTL', 60),

    // Emisor (claim "iss"); se valida al decodificar.
    'issuer' => env('JWT_ISSUER', env('APP_URL', 'http://localhost')),

];
