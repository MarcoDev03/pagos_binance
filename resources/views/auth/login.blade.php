<!DOCTYPE html>
<html lang="es" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Acceso Administrativo - {{ config('app.name', 'Binance Ops Admin') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="{{ asset('css/admin.css') }}" rel="stylesheet">
</head>
<body class="d-flex align-items-center justify-content-center min-vh-100 p-3" style="background: radial-gradient(circle at top right, rgba(252,213,53,0.08), transparent 45%), #0b0e11;">
    <div class="w-100" style="max-width: 420px;">
        <div class="bn-card p-4 p-md-5 shadow-lg">
            <div class="text-center mb-4">
                <div class="brand-mark mx-auto mb-3" style="width:48px;height:48px;font-size:1.2rem;">
                    <i class="bi bi-shield-lock-fill"></i>
                </div>
                <h1 class="h4 fw-bold text-white mb-1">{{ config('app.name', 'Binance Ops Admin') }}</h1>
                <p class="text-secondary small mb-0">Sistema Administrativo Privado — Acceso Restringido</p>
            </div>

            @if ($errors->any())
                <div class="alert alert-danger border-0 small" style="background: rgba(246,70,93,0.14); color: #f6465d;">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i>
                    {{ $errors->first() }}
                </div>
            @endif

            <form method="POST" action="{{ route('login.attempt') }}" novalidate>
                @csrf
                <div class="mb-3">
                    <label for="email" class="form-label">Correo electrónico</label>
                    <div class="input-group">
                        <span class="input-group-text bg-dark border-secondary text-secondary"><i class="bi bi-envelope"></i></span>
                        <input type="email" id="email" name="email" value="{{ old('email') }}" class="form-control" placeholder="admin@empresa.com" required autofocus>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="password" class="form-label">Contraseña</label>
                    <div class="input-group">
                        <span class="input-group-text bg-dark border-secondary text-secondary"><i class="bi bi-key"></i></span>
                        <input type="password" id="password" name="password" class="form-control" placeholder="••••••••" required>
                        <button class="btn btn-outline-secondary bg-dark border-secondary text-secondary" type="button" id="togglePasswordBtn" aria-label="Mostrar u ocultar contraseña" title="Mostrar u ocultar contraseña">
                            <i class="bi bi-eye" id="togglePasswordIcon"></i>
                        </button>
                    </div>
                </div>

                <div class="d-flex align-items-center justify-content-between mb-4">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="remember" id="remember" {{ old('remember') ? 'checked' : '' }}>
                        <label class="form-check-label small text-secondary" for="remember">Mantener sesión</label>
                    </div>
                    <span class="badge badge-soft-muted small"><i class="bi bi-lock me-1"></i>Solo lectura API</span>
                </div>

                <button type="submit" class="btn btn-binance w-100 py-2">
                    <i class="bi bi-box-arrow-in-right me-1"></i> Ingresar al Panel
                </button>
            </form>
        </div>

        <p class="text-center text-muted small mt-3 mb-0">
            Acceso exclusivo para personal autorizado. Toda actividad queda auditada.
        </p>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const passwordInput = document.getElementById('password');
            const toggleBtn = document.getElementById('togglePasswordBtn');
            const toggleIcon = document.getElementById('togglePasswordIcon');
            if (!passwordInput || !toggleBtn || !toggleIcon) return;

            toggleBtn.addEventListener('click', () => {
                const show = passwordInput.type === 'password';
                passwordInput.type = show ? 'text' : 'password';
                toggleIcon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
            });
        });
    </script>
</body>
</html>
