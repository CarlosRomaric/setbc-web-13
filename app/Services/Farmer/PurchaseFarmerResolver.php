<?php

namespace App\Services\Farmer;

use App\Models\Farmer;
use Illuminate\Support\Facades\Log;

/**
 * ============================================================================
 *  À QUELLE FICHE RATTACHER UN ACHAT ?
 * ============================================================================
 *
 * Un même producteur peut exister DEUX fois dans farmers :
 *
 *   - une fiche PRÉ-ENREGISTRÉE (kyc = '-2'), créée par le délégué depuis le
 *     mobile, rattachée à la coopérative mais sans carte ;
 *   - une fiche CARTE (kyc = '0' ou '1'), réinjectée par PUSH à l'attribution
 *     de la carte, avec le vrai matricule — sans contrôle d'existence.
 *
 * Le seul lien entre les deux est le numéro de téléphone (2685 paires en prod
 * au 14/10/2026). Un achat rattaché à la fiche pré-enregistrée part vers un
 * matricule sans carte : le paiement push échoue et l'achat n'apparaît pas
 * sous la carte du producteur.
 *
 * Règle : si la fiche retenue est pré-enregistrée et qu'une fiche carte porte
 * le même numéro, l'achat va TOUJOURS à la fiche carte. Les deux fiches restent
 * distinctes : rien n'est fusionné ni créé (lien : Farmer::cardFarmer()).
 *
 * ⚠️ kyc est du TEXTE en prod (valeurs '(NULL)' comprises) : on compare en
 * chaîne, jamais en entier, sinon SQL Server lève une erreur 22018.
 */
class PurchaseFarmerResolver
{
    public static function resolve(?Farmer $farmer): ?Farmer
    {
        if (is_null($farmer) || ! $farmer->isPreRegistered() || trim((string) $farmer->phone) === '') {
            return $farmer;
        }

        // Ordre déterminé : farmers.phone n'est pas unique en prod, un first()
        // sans ORDER BY tomberait sur une fiche au hasard.
        $carte = $farmer->cardFarmer()
            ->orderBy('kyc', 'desc')
            ->orderBy('updated_at', 'desc')
            ->orderBy('id')
            ->first();

        if (is_null($carte)) {
            return $farmer;
        }

        Log::info('Achat redirigé de la fiche pré-enregistrée vers la fiche carte', [
            'phone' => $farmer->phone,
            'pre_enregistre_id' => $farmer->id,
            'carte_id' => $carte->id,
            'carte_matricule' => $carte->identifier,
        ]);

        return $carte;
    }
}
