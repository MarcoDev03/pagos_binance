<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateSettingsRequest;
use App\Models\Setting;
use App\Models\SystemLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function index(): View
    {
        $settings = Setting::query()->pluck('value', 'key');
        $spotSymbols = $settings['spot_symbols'] ?? json_encode(config('binance.default_spot_symbols'));
        $decodedSymbols = json_decode((string) $spotSymbols, true);

        return view('admin.settings.index', [
            'settings' => $settings,
            'spotSymbolsText' => is_array($decodedSymbols) ? implode(', ', $decodedSymbols) : (string) $spotSymbols,
        ]);
    }

    public function update(UpdateSettingsRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $symbolsArray = array_values(array_unique(array_filter(array_map(
            static fn ($s) => strtoupper(trim($s)),
            explode(',', $data['spot_symbols'])
        ))));

        Setting::setValue('system_name', $data['system_name'], 'Nombre visible en el encabezado del panel administrativo');
        Setting::setValue('auto_sync_enabled', $request->boolean('auto_sync_enabled') ? '1' : '0', 'Habilita o deshabilita la sincronización programada mediante Laravel Scheduler');
        Setting::setValue('sync_interval_minutes', (string) $data['sync_interval_minutes'], 'Intervalo referencial de sincronización automática en minutos');
        Setting::setValue('sync_lookback_days', (string) $data['sync_lookback_days'], 'Ventana predeterminada en días para consultas históricas');
        Setting::setValue('spot_symbols', json_encode($symbolsArray), 'Pares Spot consultados en /api/v3/allOrders y /api/v3/myTrades');

        SystemLog::record('update_settings', 'settings', 'Configuración general del sistema actualizada.', $request);

        return redirect()->route('admin.settings.index')->with('success', 'Configuración general guardada correctamente.');
    }
}
