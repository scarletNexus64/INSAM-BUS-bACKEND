<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Restreint une route a un ou plusieurs roles metier. */
class AssurerRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! in_array($user->role->value, $roles, true)) {
            return response()->json([
                'message' => 'Vous n’avez pas les droits nécessaires pour cette action.',
            ], 403);
        }

        return $next($request);
    }
}
