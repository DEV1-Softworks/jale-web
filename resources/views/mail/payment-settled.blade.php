<x-mail::message>
@if ($notice === 'paid')
# Te pagaron {{ $amount }}

**{{ $clientName }}** pagó el {{ mb_strtolower($kind) }} de "{{ $title }}" con CoDi. El dinero llegó directo a tu cuenta.

@if ($fullyPaid)
La cotización quedó pagada por completo.
@endif
@elseif ($notice === 'extra')
# Llegó un pago que no se esperaba

Recibiste {{ $amount }} por el {{ mb_strtolower($kind) }} de "{{ $title }}", pero esa parte ya estaba pagada o la cotización estaba cerrada. Es posible que **{{ $clientName }}** haya pagado dos veces: revísalo y, si es así, devuélvele el dinero.
@else
# Un pago llegó con otro monto

@if ($paid)
El {{ mb_strtolower($kind) }} de "{{ $title }}" era de {{ $amount }}, pero Pey reporta un pago de {{ $paid }}.
@else
El {{ mb_strtolower($kind) }} de "{{ $title }}" era de {{ $amount }}, pero no pudimos comprobar el monto que reporta Pey.
@endif

La cotización no avanzó: revísalo con **{{ $clientName }}**.
@endif

<x-mail::button :url="$url">
Ver la cotización
</x-mail::button>

Jale nunca recibe el dinero: confirma siempre el depósito en tu cuenta.
</x-mail::message>
