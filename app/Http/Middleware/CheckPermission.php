<?php

namespace App\Http\Middleware;

use App\Models\SystemLog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        $allowed = explode('|', $permission);

        if (! $user->hasAnyPermission($allowed)) {
            SystemLog::record(
                'unauthorized_access',
                'security',
                "Acceso denegado a ruta [{$request->path()}] para permiso [{$permission}].",
                $request,
                $user->id
            );

            abort(403, 'No tienes permisos suficientes para acceder a este módulo o realizar esta acción.');
        }

        return $next($request);
    }
}
