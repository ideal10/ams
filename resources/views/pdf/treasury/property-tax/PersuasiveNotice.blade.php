<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
</head>
<body>
    <p>Cobro Persuasivo #{{ $notice->consecutive }}</p>
    <p>Fecha de la notificación: {{ $notice->notice_date?->format('d/m/Y') }}</p>
</body>
</html>
