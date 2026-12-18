<?php

namespace App\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Como en el antiguo «Mi cuenta»: quien solo ve sus propias solicitudes (el comprador)
 * confirma su correo antes de usar el panel. El equipo y los artistas no lo necesitan.
 * (La opción de Filament se decide al registrar las rutas, sin saber quién entra; por eso
 * la comprobación va en este middleware, con el usuario de la sesión.)
 */
class EnsureBuyerEmailIsVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Las propias rutas de confirmación quedan libres (si no, nunca podría confirmarlo).
        if ($request->routeIs('filament.*.auth.email-verification.*')) {
            return $next($request);
        }

        if ($user && ! $user->hasVerifiedEmail() && $user->requiresEmailVerification()) {
            return redirect()->guest(Filament::getEmailVerificationPromptUrl());
        }

        return $next($request);
    }
}
