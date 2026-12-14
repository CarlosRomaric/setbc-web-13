<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * L'ID D'UN ACHAT, TEL QUE LE TERMINAL L'ENVOIE, DOIT ÊTRE UNIQUE.
 *
 * $request->get('id') lit d'abord l'adresse (query string), $request->input('id')
 * d'abord le corps. Une requête forgée « ?id=A » avec un corps « id=B » faisait
 * contrôler B par le filtre anti-doublon pendant que l'achat s'écrivait sous A.
 * Le terminal n'envoie jamais d'id dans l'adresse : deux valeurs différentes ne
 * peuvent venir que d'une requête fabriquée, on la refuse.
 */
class IdTerminal
{
    public static function estAmbigu(Request $request): bool
    {
        if (! $request->query->has('id')) {
            return false;
        }

        return (string) $request->query('id') !== (string) $request->input('id');
    }

    /** 400 : ni 200 ni 429, que le terminal prendrait pour un envoi réussi. */
    public static function refus(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => "Identifiant de l'achat ambigu.",
            'meta' => [],
        ], 400);
    }
}
