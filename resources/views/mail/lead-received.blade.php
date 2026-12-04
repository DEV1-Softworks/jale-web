<x-mail::message>
# Tienes una nueva solicitud

**{{ $name }}** ({{ $maskedPhone }}) te pidió una cotización desde tu página de Jale.

<x-mail::button :url="$url">
Ver la solicitud
</x-mail::button>

Por seguridad, este correo no incluye el teléfono completo ni el mensaje. Los ves al abrir la solicitud en Jale.
</x-mail::message>
