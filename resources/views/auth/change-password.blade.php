<!DOCTYPE html>
<html lang="es" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cambiar contraseña temporal - {{ config('app.name', 'Binance Ops Admin') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="{{ asset('css/admin.css') }}" rel="stylesheet">
</head>
<body class="d-flex align-items-center justify-content-center min-vh-100 p-3" style="background: radial-gradient(circle at top right, rgba(252,213,53,0.08), transparent 45%), #0b0e11;">
    <div class="w-100" style="max-width: 460px;">
        <div class="bn-card p-4 p-md-5 shadow-lg">
            <div class="text-center mb-4">
                <div class="brand-mark mx-auto mb-3" style="width:48px;height:48px;font-size:1.2rem;">
                    <i class="bi bi-key-fill"></i>
                </div>
                <h1 class="h4 fw-bold text-white mb-1">Actualiza tu contraseña</h1>
                <p class="text-secondary small mb-0">
                    Por seguridad, cambia la contraseña temporal asignada en tu primer inicio de sesión ({{ auth()->user()->email }}).
                </p>
            </div>

            @if (session('info'))
                <div class="alert alert-warning border-0 small">
                    <i class="bi bi-info-circle-fill me-1"></i>{{ session('info') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="alert alert-danger border-0 small" style="background: rgba(246,70,93,0.14); color: #f6465d;">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i>{{ $errors->first() }}
                </div>
            @endif

            <form method="POST" action="{{ route('password.change.update') }}" novalidate>
                @csrf
                <div class="mb-3">
                    <label for="current_password" class="form-label">Contraseña temporal actual</label>
                    <input type="password" id="current_password" name="current_password" class="form-control" required autofocus autocomplete="current-password">
                </div>

                <div class="mb-3">
                    <label for="password" class="form-label">Nueva contraseña (mín. 8 caracteres)</label>
                    <input type="password" id="password" name="password" class="form-control" required autocomplete="new-password">
                </div>

                <div class="mb-4">
                    <label for="password_confirmation" class="form-label">Confirmar nueva contraseña</label>
                    <input type="password" id="password_confirmation" name="password_confirmation" class="form-control" required autocomplete="new-password">
                </div>

                <button type="submit" class="btn btn-binance w-100 py-2">
                    <i class="bi bi-shield-check me-1"></i> Guardar nueva contraseña
                </button>
            </form>

            <form method="POST" action="{{ route('logout') }}" class="text-center mt-3">
                @csrf
                <button type="submit" class="btn btn-link btn-sm text-secondary text-decoration-none">Cerrar sesión</button>
            </form>
        </div>
    </div>
</body>
</html>
