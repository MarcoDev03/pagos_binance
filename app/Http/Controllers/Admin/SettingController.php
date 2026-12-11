<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateBinancePaySettingRequest;
use App\Http\Requests\Admin\UpdateSettingsRequest;
use App\Models\BinanceConnection;
use App\Models\PaymentSetting;
use App\Models\Setting;
use App\Models\SystemLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SettingController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $settings = Setting::query()->pluck('value', 'key');
        $spotSymbols = $settings['spot_symbols'] ?? json_encode(config('binance.default_spot_symbols'));
        $decodedSymbols = json_decode((string) $spotSymbols, true);

        return view('admin.settings.index', [
            'settings' => $settings,
            'spotSymbolsText' => is_array($decodedSymbols) ? implode(', ', $decodedSymbols) : (string) $spotSymbols,
            'paymentSetting' => PaymentSetting::forUser($user),
            'activeConnection' => BinanceConnection::resolveForUser($user, false),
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
        $user = $request->user();
        $paymentSetting = PaymentSetting::forUser($user) ?? new PaymentSetting([
            'user_id' => $user->id,
            'is_active' => true,
        ]);

        if ($request->hasFile('qr_image')) {
            if ($paymentSetting->qr_image_path && Storage::disk('public')->exists($paymentSetting->qr_image_path)) {
                Storage::disk('public')->delete($paymentSetting->qr_image_path);
            }
            $paymentSetting->qr_image_path = $request->file('qr_image')->store("payment-qr/admin-{$user->id}", 'public');
        }

        $paymentSetting->user_id = $user->id;
        $paymentSetting->binance_pay_id = isset($data['binance_pay_id']) && $data['binance_pay_id'] !== ''
            ? trim((string) $data['binance_pay_id'])
            : null;
        $paymentSetting->instructions = $data['instructions'] ?? null;
        if ($request->boolean('has_active_toggle')) {
            $paymentSetting->is_active = $request->boolean('is_active');
        } elseif (! $paymentSetting->exists) {
            $paymentSetting->is_active = true;
        }
        $paymentSetting->updated_by = $user->id;
        $paymentSetting->save();

        SystemLog::record(
            'update_binance_pay_settings',
            'settings',
            "Actualizada configuración individual de Binance para {$user->email} (UID: " . ($paymentSetting->binance_pay_id ?: 'sin definir') . ').',
            $request
        );

        return redirect()
            ->route($this->paymentRedirectRoute($request))
            ->with('success', 'Configuración individual de Binance guardada correctamente.');
    }

    public function paymentSettings(Request $request): View
    {
        $user = $request->user();
        $paymentSetting = PaymentSetting::forUser($user);
        $activeConnection = BinanceConnection::resolveForUser($user, false);

        return view('admin.payment-settings.index', [
            'paymentSetting' => $paymentSetting,
            'activeConnection' => $activeConnection,
        ]);
    }

    public function showMyQrImage(Request $request): StreamedResponse
    {
        $paymentSetting = PaymentSetting::forUser($request->user());

        if (! $paymentSetting || ! $paymentSetting->hasQrImage()) {
            abort(404);
        }

        return Storage::disk('public')->response($paymentSetting->qr_image_path);
    }

    public function deleteBinancePayQr(Request $request): RedirectResponse
    {
        $paymentSetting = PaymentSetting::forUser($request->user());

        if ($paymentSetting && $paymentSetting->qr_image_path) {
            if (Storage::disk('public')->exists($paymentSetting->qr_image_path)) {
                Storage::disk('public')->delete($paymentSetting->qr_image_path);
            }
            $paymentSetting->update([
                'qr_image_path' => null,
                'updated_by' => $request->user()->id,
            ]);

            SystemLog::record('delete_binance_pay_qr', 'settings', "Eliminada la imagen QR individual de Binance para {$request->user()->email}.", $request);
        }

        return redirect()
            ->route($this->paymentRedirectRoute($request))
            ->with('info', 'Imagen QR de Binance eliminada.');
    }

    private function paymentRedirectRoute(Request $request): string
    {
        return $request->input('_redirect_to') === 'payment_settings'
            ? 'admin.payment-settings.index'
            : 'admin.settings.index';
    }
}
