<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateBinancePaySettingRequest;
use App\Http\Requests\Admin\UpdateSettingsRequest;
use App\Models\PaymentSetting;
use App\Models\Setting;
use App\Models\SystemLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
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
            'paymentSetting' => PaymentSetting::current(),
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

    public function updateBinancePay(UpdateBinancePaySettingRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $paymentSetting = PaymentSetting::current() ?? new PaymentSetting(['is_active' => true]);

        if ($request->hasFile('qr_image')) {
            if ($paymentSetting->qr_image_path && Storage::disk('public')->exists($paymentSetting->qr_image_path)) {
                Storage::disk('public')->delete($paymentSetting->qr_image_path);
            }
            $paymentSetting->qr_image_path = $request->file('qr_image')->store('payment-qr', 'public');
        }

        $paymentSetting->binance_pay_id = isset($data['binance_pay_id']) && $data['binance_pay_id'] !== ''
            ? trim((string) $data['binance_pay_id'])
            : null;
        $paymentSetting->instructions = $data['instructions'] ?? null;
        $paymentSetting->updated_by = $request->user()->id;
        $paymentSetting->save();

        SystemLog::record(
            'update_binance_pay_settings',
            'settings',
            'Actualizada configuración de pagos Binance Pay (ID: '.($paymentSetting->binance_pay_id ?: 'sin definir').').',
            $request
        );

        return redirect()->route('admin.settings.index')->with('success', 'Configuración de pagos Binance Pay guardada correctamente.');
    }

    public function deleteBinancePayQr(Request $request): RedirectResponse
    {
        $paymentSetting = PaymentSetting::current();

        if ($paymentSetting && $paymentSetting->qr_image_path) {
            if (Storage::disk('public')->exists($paymentSetting->qr_image_path)) {
                Storage::disk('public')->delete($paymentSetting->qr_image_path);
            }
            $paymentSetting->update([
                'qr_image_path' => null,
                'updated_by' => $request->user()->id,
            ]);

            SystemLog::record('delete_binance_pay_qr', 'settings', 'Eliminada la imagen QR de pagos Binance Pay.', $request);
        }

        return redirect()->route('admin.settings.index')->with('info', 'Imagen QR de Binance Pay eliminada.');
    }
}
