<x-mail::message>
# Restablecimiento de Contraseña

Estimado(a) {{ $user->name }},

Recibimos una solicitud para restablecer la contraseña de tu cuenta en **{{ config('app.name') }}**.

<x-mail::button :url="$resetUrl">
Restablecer Contraseña
</x-mail::button>

Este enlace de recuperación expirará en **{{ $expireMinutes }} minutos**.

Si no solicitaste el restablecimiento de tu contraseña, puedes ignorar este correo de forma segura y tu contraseña actual seguirá sin cambios.

Gracias,<br>
{{ config('app.name') }}

<x-mail::subcopy>
Si tienes problemas al hacer clic en el botón "Restablecer Contraseña", copia y pega la siguiente URL en tu navegador web: [{{ $resetUrl }}]({{ $resetUrl }})
</x-mail::subcopy>
</x-mail::message>
