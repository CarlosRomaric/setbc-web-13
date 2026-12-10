<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Réserve l'API des tickets de support (application Support Call center) aux
 * agents désignés dans config('support_tickets.agent_user_ids') et aux
 * développeurs. Les agents sont des comptes ordinaires (DELEGUE, MAGASINIER) :
 * sans cette liste, n'importe quel délégué connecté lirait tous les tickets,
 * avec les numéros des appelants (pentest, lot 3).
 */
class EnsureSupportAgent
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if ($user === null) {
            abort(401);
        }

        $agents = array_map('strtolower', config('support_tickets.agent_user_ids', []));

        if (! $user->isDeveloper() && ! in_array(strtolower(trim((string) $user->id)), $agents, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Accès réservé aux agents du support.',
            ], 403);
        }

        return $next($request);
    }
}
