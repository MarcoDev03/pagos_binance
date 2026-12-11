<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveBinanceConnectionRequest;
use App\Models\BinanceConnection;
use App\Models\SystemLog;
use App\Services\Binance\BinanceApiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BinanceConnectionController extends Controller
{
    public function __construct(
        private readonly BinanceApiService $apiService,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $primary = BinanceConnection::resolveForUser($user, true);
        $connections = BinanceConnection::query()
            ->visibleTo($user)
            ->orderBy('id')
            ->get();

        return view('admin.binance.configuration', [
            'connections' => $connections,
            'connection' => $primary,
            'availableModules' => config('binance.modules'),
        ]);
    }

    public function update(SaveBinanceConnectionRequest $request, BinanceConnection $connection): RedirectResponse
    {
        $this->authorizeOwnership($request, $connection);
        $validated = $request->validated();

        if ($connection->user_id === null && $request->user()) {
            $connection->user_id = $request->user()->id;
        }

        $connection->name = $validated['name'];
        $connection->environment = $validated['environment'];
        $connection->enabled_modules = $validated['enabled_modules'] ?? [];
        $connection->enabled = $request->boolean('enabled');

        if ($request->boolean('clear_api_credentials')) {
            $connection->api_key = null;
            $connection->api_secret_encrypted = null;
            $connection->connection_status = BinanceConnection::STATUS_UNCONFIGURED;
        } else {
            if (! empty($validated['api_key'])) {
                $connection->api_key = trim($validated['api_key']);
            }
            if (! empty($validated['api_secret'])) {
                $connection->api_secret_encrypted = trim($validated['api_secret']);
            }
        }

        if ($request->boolean('clear_pay_credentials')) {
            $connection->pay_api_key = null;
            $connection->pay_api_secret_encrypted = null;
        } else {
            if (! empty($validated['pay_api_key'])) {
                $connection->pay_api_key = trim($validated['pay_api_key']);
            }
            if (! empty($validated['pay_api_secret'])) {
                $connection->pay_api_secret_encrypted = trim($validated['pay_api_secret']);
            }
        }

        if (! $connection->enabled) {
            $connection->connection_status = BinanceConnection::STATUS_DISABLED;
        } elseif (! $connection->hasCredentials()) {
            $connection->connection_status = BinanceConnection::STATUS_UNCONFIGURED;
        } elseif ($connection->connection_status === BinanceConnection::STATUS_UNCONFIGURED || $connection->connection_status === BinanceConnection::STATUS_DISABLED) {
            $connection->connection_status = 'pending_test';
        }

        $connection->save();

        SystemLog::record(
            'update_connection',
            'binance',
            "Actualizada configuración de conexión Binance #{$connection->id} ({$connection->name}, entorno: {$connection->environment}).",
            $request
        );

        return redirect()
            ->route('admin.binance.configuration')
            ->with('success', 'Configuración de Binance guardada y credenciales cifradas correctamente.');
    }

    public function testConnection(Request $request, BinanceConnection $connection): RedirectResponse
    {
        $this->authorizeOwnership($request, $connection);

        $result = $this->apiService->testConnection($connection);

        SystemLog::record(
            'test_connection',
            'binance',
            "Prueba de conexión #{$connection->id} ({$connection->environment}): ".($result['ok'] ? 'OK' : 'ERROR - '.$result['message']),
            $request
        );

        if (! $result['ok']) {
            return redirect()
                ->route('admin.binance.configuration')
                ->with('error', $result['message'])
                ->with('test_result', $result);
        }

        return redirect()
            ->route('admin.binance.configuration')
            ->with('success', $result['message'])
            ->with('test_result', $result);
    }

    public function disconnect(Request $request, BinanceConnection $connection): RedirectResponse
    {
        $this->authorizeOwnership($request, $connection);

        $connection->forceFill([
            'api_key' => null,
            'api_secret_encrypted' => null,
            'pay_api_key' => null,
            'pay_api_secret_encrypted' => null,
            'enabled' => false,
            'connection_status' => BinanceConnection::STATUS_UNCONFIGURED,
            'last_error' => null,
            'last_connection_at' => null,
        ])->save();

        SystemLog::record(
            'disconnect_connection',
            'binance',
            "Conexión Binance #{$connection->id} ({$connection->name}) desconectada y credenciales eliminadas.",
            $request
        );

        return redirect()
            ->route('admin.binance.configuration')
            ->with('info', 'Cuenta Binance desconectada y credenciales cifradas eliminadas de forma segura.');
    }

    private function authorizeOwnership(Request $request, BinanceConnection $connection): void
    {
        if (! $connection->isOwnedBy($request->user())) {
            abort(403, 'No tienes autorización para consultar o modificar la conexión Binance de otro administrador.');
        }
    }
}
