<?php

namespace App\Services\Farmer;

use App\Models\Farmer;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * ============================================================================
 *  PRODUCTEURS REFUSÉS À LA SYNCHRO, CRÉÉS À LEUR PREMIER ACHAT
 * ============================================================================
 *
 * La limite de pré-enregistrement (config('cooperatives.prefarmer_limit'))
 * empêche farmers-synchronisation de CRÉER un nouveau producteur. Elle ne doit
 * pas empêcher de lui ACHETER : le délégué a pesé, le producteur est payé en
 * espèces sur place, et le terminal envoie l'achat quoi qu'il arrive.
 *
 * Avant, l'achat d'un producteur refusé partait en 400 « Ce producteur
 * n'existe pas », puis en 429 à chaque renvoi (clé hash: de
 * PreventSameRequestSync) : achat perdu. 330 refus en 30 h le 16/11/2026.
 *
 * D'où deux temps :
 *
 *   1. la synchro, quand elle refuse un producteur pour la limite, garde sa
 *      fiche ici (retenir) — telle qu'elle l'aurait insérée ;
 *   2. l'achat, s'il ne trouve pas le producteur, la crée ici
 *      (creerPourAchat), SANS repasser par la limite, puis continue.
 *
 * La fiche n'est créée que pour un délégué de la MÊME coopérative que celle
 * qui l'a synchronisée : un identifiant deviné ne fait rien créer ailleurs.
 *
 * Stocké dans le cache (Redis en prod), pour la durée d'une campagne. Cache
 * indisponible ou entrée expirée : l'achat est refusé comme avant, rien de pire.
 */
class PreEnregistrementsEnAttente
{
    /** Une campagne : un producteur refusé en octobre peut vendre jusqu'en mars. */
    public const DUREE_JOURS = 200;

    private const PREFIXE = 'farmer:pre-enregistrement-refuse:';

    /** Garde la fiche d'un producteur refusé pour la limite (ligne prête à insérer). */
    public function retenir(array $fiche): void
    {
        if (empty($fiche['id'])) {
            return;
        }

        try {
            Cache::put(self::PREFIXE . $fiche['id'], $fiche, now()->addDays(self::DUREE_JOURS));
        } catch (Throwable $e) {
            // Le cache ne doit pas faire échouer la synchro.
            Log::warning('Pré-enregistrement refusé non retenu', ['farmer_id' => $fiche['id'], 'error' => $e->getMessage()]);
        }
    }

    /**
     * Crée le producteur retenu pour cet achat, ou null s'il n'y en a pas
     * (jamais refusé, entrée expirée, autre coopérative).
     */
    public function creerPourAchat(?string $farmerId, User $delegue): ?Farmer
    {
        $farmerId = trim((string) $farmerId);

        if ($farmerId === '') {
            return null;
        }

        try {
            $fiche = Cache::get(self::PREFIXE . $farmerId);
        } catch (Throwable $e) {
            Log::warning('Pré-enregistrement refusé illisible', ['farmer_id' => $farmerId, 'error' => $e->getMessage()]);

            return null;
        }

        if (! is_array($fiche)) {
            return null;
        }

        if ((string) ($fiche['agribusiness_id'] ?? '') !== (string) $delegue->agribusiness_id) {
            Log::warning('Pré-enregistrement refusé : achat par une autre coopérative, non créé', [
                'farmer_id' => $farmerId,
                'agribusiness_fiche' => $fiche['agribusiness_id'] ?? null,
                'agribusiness_delegue' => $delegue->agribusiness_id,
                'user_id' => $delegue->id,
            ]);

            return null;
        }

        $fiche['kyc'] = Farmer::KYC_PRE_ENREGISTRE;
        $fiche['created_at'] = now();
        $fiche['updated_at'] = now();

        try {
            Farmer::insert($fiche);
        } catch (QueryException $e) {
            // Deux achats du même producteur en même temps : le second trouve la
            // fiche créée par le premier. Toute autre erreur remonte.
            if (! Farmer::where('id', $farmerId)->exists()) {
                throw $e;
            }
        }

        try {
            Cache::forget(self::PREFIXE . $farmerId);
        } catch (Throwable $e) {
            // Sans conséquence : la prochaine fois, le producteur existe.
        }

        Log::info('Producteur refusé à la synchro (limite) créé à son achat', [
            'farmer_id' => $farmerId,
            'agribusiness_id' => $delegue->agribusiness_id,
            'user_id' => $delegue->id,
        ]);

        return Farmer::find($farmerId);
    }
}
