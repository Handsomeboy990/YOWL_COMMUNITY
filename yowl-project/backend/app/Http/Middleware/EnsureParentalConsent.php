<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un membre mineur sans accord parental lit, mais ne publie pas.
 *
 * Code du numérique, article 446. Le contrôle vit côté serveur : un bouton
 * masqué dans l'interface n'empêche pas d'appeler la route.
 */
class EnsureParentalConsent
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->awaitsParentalConsent()) {
            return response()->json([
                'success' => false,
                'code' => 'accord_parental_requis',
                'message' => "Ton compte attend l'accord d'un parent. Tu pourras publier dès qu'il aura accepté.",
            ], 403);
        }

        return $next($request);
    }
}
