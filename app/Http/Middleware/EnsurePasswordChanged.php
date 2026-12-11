<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (
            $user
            && $user->must_change_password
            && ! $request->routeIs('password.change.*', 'logout')
        ) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Debes cambiar tu contraseña temporal antes de continuar.',
                    'redirect_url' => route('password.change.form'),
                ], 423);
            }

            return redirect()
                ->route('password.change.form')
                ->with('info', 'Por seguridad, cambia tu contraseña temporal antes de continuar en el panel.');
        }

        return $next($request);
    }
}
