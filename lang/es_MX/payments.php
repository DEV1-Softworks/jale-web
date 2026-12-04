<?php

declare(strict_types=1);

return [

    'kind' => [
        'deposit' => 'Anticipo',
        'balance' => 'Saldo',
    ],

    'method' => [
        'push' => 'Notificación al celular',
        'qr' => 'Código QR',
        'link' => 'Enlace de pago',
    ],

    'status' => [
        'pending' => 'Pendiente',
        'paid' => 'Pagado',
        'expired' => 'Vencido',
        'failed' => 'No se pudo crear',
        'amount_mismatch' => 'Monto distinto',
    ],

    // What a person reads about a charge right now.
    'phase' => [
        'sending' => 'Enviando',
        'waiting' => 'Esperando el pago',
        'lapsed' => 'Venció',
        'unknown' => 'Sin confirmar',
        'paid' => 'Pagado',
        'expired' => 'Vencido',
        'failed' => 'No se pudo crear',
        'amount_mismatch' => 'Monto distinto',
    ],

    // What the client reads when a charge could not be created.
    'failure' => [
        'key_rejected' => 'No se pudo crear el cobro: la cuenta de cobro necesita atención. Avísale a quien te envió la cotización.',
        'refused' => 'No se pudo crear el cobro. Revisa que tu celular tenga CoDi activo en la app de tu banco, o prueba con otra forma de pago.',
    ],

];
