<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Recuperar contraseña - SIGECOM</title>
    <link href="{{ asset('vendor/adminlte/dist/css/adminlte.min.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/bootstrap-icons/font/bootstrap-icons.min.css') }}" rel="stylesheet">
    <style>
        body {
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 24px;
            background: #f4f6f9;
        }

        .recuperacion-card {
            width: 100%;
            max-width: 430px;
            padding: 32px;
            background: #fff;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, .12);
        }

        .recuperacion-card h1 {
            font-size: 22px;
            font-weight: 700;
            text-align: center;
            margin-bottom: 24px;
        }

        .contacto-recuperacion {
            margin-bottom: 20px;
            padding: 16px 20px;
            background: #f7f8fa;
            border-radius: 12px;
            overflow-wrap: anywhere;
        }

        .contacto-recuperacion dd:last-child {
            margin-bottom: 0;
        }
    </style>
</head>
<body>
    <main class="recuperacion-card">
        <h1>Recuperar contraseña</h1>
        <p class="mb-3">¿Olvidaste tu contraseña? Para restablecer tu contraseña, comunícate con el Administrador de Sistemas.</p>

        <dl class="contacto-recuperacion">
            <dt>Responsable:</dt>
            <dd>{{ $responsable ?? '—' }}</dd>
            <dt>Teléfono:</dt>
            <dd>{{ $telefono ?? '—' }}</dd>
        </dl>

        <a href="{{ route('login') }}" class="btn btn-outline-secondary w-100">
            <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>
            Volver al inicio de sesión
        </a>
    </main>
</body>
</html>
