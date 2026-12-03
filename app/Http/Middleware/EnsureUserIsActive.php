<?php

namespace App\Http\Middleware;

use App\Models\SystemLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->is_active) {
            SystemLog::record(
                'blocked_inactive_user',
                'auth',
                "Intento de acceso con usuario desactivado: {$user->email}",
                $request,
                $user->id
            );

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()
                ->route('login')
                ->withErrors(['email' => 'Tu cuenta administrativa ha sido desactivada. Contacta al administrador.']);
        }

        return $next($request);
    }
}
