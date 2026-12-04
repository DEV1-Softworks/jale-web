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
    ],

];
