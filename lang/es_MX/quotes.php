<?php

declare(strict_types=1);

return [

    'status' => [
        'draft' => 'Borrador',
        'sent' => 'Enviada',
        'accepted' => 'Aceptada',
        'deposit_paid' => 'Anticipo pagado',
        'balance_requested' => 'Saldo solicitado',
        'paid' => 'Pagada',
        'cancelled' => 'Cancelada',
        'expired' => 'Vencida',
    ],

    'kind' => [
        'labor' => 'Mano de obra',
        'material' => 'Material',
    ],

    'event' => [
        'created' => 'Creaste la cotización',
        'updated' => 'Cambiaste la cotización',
        'sent' => 'La enviaste por WhatsApp',
        'viewed' => 'Tu cliente la abrió',
        'accepted' => 'Tu cliente la aceptó',
        'cancelled' => 'Cancelaste la cotización',
        'payment_requested' => 'Tu cliente pidió un cobro',
        'payment_failed' => 'Un cobro no se pudo crear',
        'payment_unconfirmed' => 'No se pudo confirmar si un cobro salió',
        'payment_paid' => 'Tu cliente pagó',
        'payment_amount_mismatch' => 'Llegó un pago con otro monto',
        'payment_unexpected' => 'Llegó un pago que no se esperaba',
        'payment_expired' => 'Un cobro venció sin pagarse',
        'balance_requested' => 'Pediste el saldo',
    ],

];
