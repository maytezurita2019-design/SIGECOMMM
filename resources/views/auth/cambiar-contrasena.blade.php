<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cambiar contraseña - SIGECOM</title>
    <link href="{{ asset('vendor/adminlte/dist/css/adminlte.min.css') }}" rel="stylesheet">
</head>
<body class="bg-light">
    <main class="container py-5" style="max-width: 460px">
        <div class="card shadow-sm">
            <div class="card-body">
                <h1 class="h4 mb-4">Cambiar contraseña</h1>
                <form action="{{ route('password.cambio.actualizar') }}" method="POST">
                    @csrf
                    @method('PUT')

                    <div class="mb-3">
                        <label for="current_password" class="form-label">Contraseña actual</label>
                        <input id="current_password" name="current_password" type="password" class="form-control"
                               autocomplete="current-password" required>
                        @error('current_password')
                            <div class="text-danger">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="mb-3">
                        <label for="password" class="form-label">Contraseña nueva</label>
                        <input id="password" name="password" type="password" class="form-control"
                               autocomplete="new-password" minlength="8" required>
                        @error('password')
                            <div class="text-danger">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="mb-3">
                        <label for="password_confirmation" class="form-label">Confirmar contraseña nueva</label>
                        <input id="password_confirmation" name="password_confirmation" type="password" class="form-control"
                               autocomplete="new-password" minlength="8" required>
                    </div>
                    <button type="submit" class="btn btn-primary">Cambiar contraseña</button>
                </form>
                <div class="mt-3"><x-navigation.back-link :href="$volver" label="Volver a Mi perfil" /></div>
            </div>
        </div>
    </main>
</body>
</html>
