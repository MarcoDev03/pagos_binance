@extends('layouts.admin')

@section('title', 'Configuración Binance')
@section('page-title', 'CONFIGURACIÓN BINANCE')
@section('page-subtitle', 'Gestión segura de credenciales de solo lectura, módulos habilitados y prueba de autenticación real')

@section('content')
    @if (session('test_result'))
        @php $res = session('test_result'); @endphp
        <div class="bn-card mb-4 p-3" style="border-color: {{ $res['ok'] ? 'rgba(14,203,129,0.5)' : 'rgba(246,70,93,0.5)' }};">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <strong class="{{ $res['ok'] ? 'text-success' : 'text-danger' }}">
                    <i class="bi {{ $res['ok'] ? 'bi-shield-check' : 'bi-shield-x' }} me-1"></i>
                    Resultado de prueba de autenticación
                </strong>
                <x-admin.status-badge :status="$res['status'] ?? 'error'" />
            </div>
            <p class="small mb-2 text-white">{{ $res['message'] ?? '' }}</p>
            @if (! empty($res['ok']))
                <div class="row g-2 small text-secondary">
                    <div class="col-md-3">Entorno: <span class="text-white text-uppercase">{{ $res['environment'] }}</span></div>
                    <div class="col-md-3">Desfase reloj: <span class="text-white font-mono-num">{{ $res['server_time_offset_ms'] }} ms</span></div>
                    <div class="col-md-3">Tipo cuenta: <span class="text-white">{{ $res['account_type'] }}</span></div>
                    <div class="col-md-3">Activos devueltos: <span class="text-white font-mono-num">{{ $res['balances_count'] }}</span></div>
                </div>
                @if (! empty($res['warnings']))
                    <div class="mt-2 small text-warning">
                        @foreach ($res['warnings'] as $warn)
                            <div><i class="bi bi-exclamation-triangle me-1"></i>{{ $warn }}</div>
                        @endforeach
                    </div>
                @endif
            @endif
        </div>
    @endif

    <div class="row g-4">
        <div class="col-12 col-xl-8">
            @if ($connection)
                <div class="bn-card">
                    <div class="bn-card-header">
                        <div>
                            <h2 class="bn-card-title">{{ $connection->name }}</h2>
                            <div class="small text-secondary">
                                Última conexión exitosa:
                                <span class="text-white font-mono-num">
                                    {{ $connection->last_connection_at ? $connection->last_connection_at->format('Y-m-d H:i:s') : 'Nunca' }}
                                </span>
                            </div>
                        </div>
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <x-admin.status-badge :status="$connection->connection_status" />
                            @can('binance.test')
                                <form method="POST" action="{{ route('admin.binance.test', $connection) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-binance btn-sm">
                                        <i class="bi bi-plug-fill me-1"></i> Probar conexión
                                    </button>
                                </form>
                            @endcan
                            @if ($connection->hasCredentials() || $connection->hasPayMerchantCredentials() || $connection->enabled)
                                <form method="POST" action="{{ route('admin.binance.disconnect', $connection) }}" onsubmit="return confirm('¿Desconectar tu cuenta Binance y eliminar las credenciales cifradas guardadas?');">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-danger btn-sm">
                                        <i class="bi bi-power me-1"></i> Desconectar cuenta Binance
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>

                    <div class="bn-card-body">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="small text-secondary">
                                Propietario de la conexión: <strong class="text-white">{{ auth()->user()?->email }}</strong>
                            </span>
                            <span class="badge badge-soft-muted font-mono-num">Conexión #{{ $connection->id }}</span>
                        </div>
                        @if ($connection->last_error)
                            <div class="alert border-0 small mb-4" style="background: rgba(246,70,93,0.12); color: #f6465d;">
                                <strong>Último error registrado:</strong> {{ $connection->last_error }}
                            </div>
                        @endif

                        <form method="POST" action="{{ route('admin.binance.update', $connection) }}">
                            @csrf
                            @method('PUT')

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">Nombre de la conexión</label>
                                    <input type="text" name="name" value="{{ old('name', $connection->name) }}" class="form-control" required>
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label">Entorno permitido</label>
                                    <select name="environment" class="form-select" required>
                                        <option value="production" {{ old('environment', $connection->environment) === 'production' ? 'selected' : '' }}>Production (api.binance.com)</option>
                                        <option value="testnet" {{ old('environment', $connection->environment) === 'testnet' ? 'selected' : '' }}>Spot Testnet (testnet.binance.vision)</option>
                                    </select>
                                </div>

                                <div class="col-md-3 d-flex align-items-end">
                                    <div class="form-check form-switch mb-2">
                                        <input class="form-check-input" type="checkbox" name="enabled" id="connEnabled" value="1" {{ old('enabled', $connection->enabled) ? 'checked' : '' }}>
                                        <label class="form-check-label text-white" for="connEnabled">Conexión activa</label>
                                    </div>
                                </div>

                                <div class="col-12">
                                    <hr class="border-secondary my-1">
                                    <h3 class="h6 fw-semibold text-warning mb-1">Credenciales API Spot / Wallet / C2C (HMAC-SHA256)</h3>
                                    <p class="small text-secondary mb-2">
                                        Estado actual: <span class="font-mono-num text-white">{{ $connection->maskedApiKey() }}</span>.
                                        Deja los campos vacíos para conservar las credenciales cifradas existentes.
                                    </p>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">Nueva API Key</label>
                                    <input type="password" name="api_key" class="form-control" autocomplete="new-password" placeholder="Ingresa nueva API Key (opcional)">
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">Nuevo API Secret</label>
                                    <input type="password" name="api_secret" class="form-control" autocomplete="new-password" placeholder="Ingresa nuevo API Secret (opcional)">
                                </div>

                                <div class="col-12">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="clear_api_credentials" value="1" id="clearApi">
                                        <label class="form-check-label small text-secondary" for="clearApi">Eliminar credenciales Spot/Wallet almacenadas</label>
                                    </div>
                                </div>

                                <div class="col-12">
                                    <hr class="border-secondary my-1">
                                    <h3 class="h6 fw-semibold text-warning mb-1">Credenciales Binance Pay Merchant OpenAPI (HMAC-SHA512)</h3>
                                    <p class="small text-secondary mb-2">
                                        Certificate-SN actual: <span class="font-mono-num text-white">{{ $connection->maskedPayApiKey() }}</span>.
                                        Requerido únicamente para consultar órdenes Merchant mediante <code>/binancepay/openapi/v2/order/query</code>.
                                    </p>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">Binance Pay Certificate-SN (API Key)</label>
                                    <input type="password" name="pay_api_key" class="form-control" autocomplete="new-password" placeholder="Certificate-SN (opcional)">
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">Binance Pay Secret Key</label>
                                    <input type="password" name="pay_api_secret" class="form-control" autocomplete="new-password" placeholder="Pay Secret Key (opcional)">
                                </div>

                                <div class="col-12">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="clear_pay_credentials" value="1" id="clearPay">
                                        <label class="form-check-label small text-secondary" for="clearPay">Eliminar credenciales de Binance Pay Merchant</label>
                                    </div>
                                </div>

                                <div class="col-12">
                                    <hr class="border-secondary my-1">
                                    <label class="form-label d-block">Módulos habilitados para sincronización</label>
                                    <div class="row g-2">
                                        @php $selectedModules = old('enabled_modules', $connection->enabled_modules ?? []); @endphp
                                        @foreach ($availableModules as $modKey => $modLabel)
                                            <div class="col-6 col-md-3">
                                                <div class="form-check p-2 rounded border border-secondary">
                                                    <input class="form-check-input ms-0 me-2" type="checkbox" name="enabled_modules[]" value="{{ $modKey }}" id="mod_{{ $modKey }}"
                                                        {{ in_array($modKey, $selectedModules, true) ? 'checked' : '' }}>
                                                    <label class="form-check-label small text-white" for="mod_{{ $modKey }}">{{ $modLabel }}</label>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>

                                <div class="col-12 pt-2 d-flex justify-content-end gap-2">
                                    <button type="submit" class="btn btn-binance">
                                        <i class="bi bi-shield-lock me-1"></i> Guardar configuración cifrada
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            @endif
        </div>

        <div class="col-12 col-xl-4">
            <div class="bn-card mb-4">
                <div class="bn-card-header">
                    <h2 class="bn-card-title"><i class="bi bi-shield-fill-check text-success me-2"></i>Política de Seguridad</h2>
                </div>
                <div class="bn-card-body small text-secondary">
                    <ul class="ps-3 mb-0 d-grid gap-2">
                        <li><strong class="text-white">Solo lectura:</strong> Configura tu API Key en Binance habilitando únicamente permisos de lectura (<em>Enable Reading</em>).</li>
                        <li><strong class="text-white">Sin retiros ni trading:</strong> No habilites <em>Enable Withdrawals</em>, <em>Enable Spot & Margin Trading</em> ni transferencias.</li>
                        <li><strong class="text-white">Restricción por IP:</strong> Limita el acceso de tu API Key en Binance exclusivamente a la IP de este servidor.</li>
                        <li><strong class="text-white">Cifrado en reposo:</strong> Tanto <code>api_key</code> como los <code>secret</code> se cifran con Laravel <code>Crypt</code> (AES-256) antes de guardarse en MySQL y nunca se envían al frontend.</li>
                        <li><strong class="text-white">Entorno Testnet:</strong> Spot Testnet solo soporta endpoints <code>/api/v3/*</code>. Los endpoints <code>/sapi/v1/*</code> (C2C, Wallet, SAPI Pay) solo están disponibles en Production según documentación oficial de Binance.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
@endsection
