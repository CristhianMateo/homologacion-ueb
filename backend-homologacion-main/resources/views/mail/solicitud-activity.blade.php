<x-mail::message>
# Actualización de tu solicitud

Hola, {{ $nombre }}:

Hay una actualización en tu expediente de homologación o reconocimiento académico.

<x-mail::panel>
**Solicitud #{{ $solicitudId }}**

{{ $mensaje }}
</x-mail::panel>

<x-mail::button :url="$url">
Ver mi solicitud
</x-mail::button>

Ingresa con tu cuenta para consultar el detalle, los requisitos y el historial del proceso.

Universidad Estatal de Bolívar<br>
Sistema de Homologación y Reconocimiento Académico

<x-slot:subcopy>
Si el botón no abre la solicitud, copia y pega esta dirección en tu navegador: [{{ $url }}]({{ $url }})
</x-slot:subcopy>
</x-mail::message>
