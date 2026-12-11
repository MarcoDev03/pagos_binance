<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\SystemLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class PasswordChangeController extends Controller
{
    public function showForm(Request $request): View|RedirectResponse
    {
        if (! $request->user()->must_change_password) {
            return $request->user()->hasPermission('dashboard.view')
                ? redirect()->route('admin.dashboard')
                : redirect()->route('compras.index');
        }

        return view('auth.change-password');
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', Password::min(8)],
        ], [
            'current_password.required' => 'Ingresa tu contraseña temporal actual.',
            'current_password.current_password' => 'La contraseña actual no coincide.',
            'password.required' => 'Ingresa una nueva contraseña.',
            'password.confirmed' => 'La confirmación de contraseña no coincide.',
            'password.different' => 'La nueva contraseña debe ser diferente a la contraseña temporal.',
            'password.min' => 'La nueva contraseña debe tener al menos 8 caracteres.',
        ]);

        $user->update([
            'password' => Hash::make($validated['password']),
            'must_change_password' => false,
        ]);

        SystemLog::record(
            'change_initial_password',
            'auth',
            "El usuario {$user->email} actualizó su contraseña temporal tras su primer inicio de sesión.",
            $request
        );

        $targetRoute = $user->hasPermission('dashboard.view') ? 'admin.dashboard' : 'compras.index';

        return redirect()
            ->route($targetRoute)
            ->with('success', 'Contraseña actualizada correctamente. Ya puedes configurar tu conexión Binance independiente.');
    }
}
