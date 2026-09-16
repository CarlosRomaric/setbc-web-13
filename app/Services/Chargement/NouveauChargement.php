<?php

namespace App\Services\Chargement;

use App\Models\Chargement;
use App\Models\Departement;
use App\Models\User;
use App\Models\Year;
use RuntimeException;

/**
 * ============================================================================
 *  CE QUE REÇOIT TOUT NOUVEAU CHARGEMENT : SA CAMPAGNE ET SA RÉFÉRENCE
 * ============================================================================
 *
 * Extrait TEL QUEL de la fenêtre « Nouveau chargement » (CreateChargement), pour
 * que la constitution depuis les achats fabrique des chargements rigoureusement
 * identiques : même format de référence, même campagne. Deux copies de ce calcul
 * finiraient par diverger, et la référence est lue par SYDORE.
 *
 * ⚠️ NE PAS « CORRIGER » LE CALCUL DE LA RÉFÉRENCE EN PASSANT. Le compteur part
 * du nombre total de chargements et avance tant que la référence existe : ce
 * n'est pas élégant, mais c'est le format que les partenaires connaissent.
 */
class NouveauChargement
{
    /**
     * La campagne en cours du produit (years.state = 1), ou null s'il n'y en a
     * pas. C'est celle que CreateChargement attribue au chargement.
     */
    public function campagneEnCours($speculationId): ?Year
    {
        return Year::where([
            ['speculation_id', $speculationId],
            ['state', 1],
        ])->first();
    }

    /**
     * CHRG-<département CCC>-<compteur sur 8 chiffres>-<jour>-<clé>.
     *
     * Le département est celui de la COOPÉRATIVE de l'auteur, lu par son nom.
     */
    public function reference(User $auteur): string
    {
        $departement = Departement::where('name', optional($auteur->agribusiness)->departement)->first();

        if (! $departement) {
            throw new RuntimeException(
                'Le département de la coopérative est introuvable : la référence du chargement ne peut pas être calculée.'
            );
        }

        $departement_code = sprintf('%02d', $departement->code_ccc);
        $current_day = date('d');
        $current_year = date('y');
        $ss = substr(($current_year + $departement_code) * 5, -2);

        $count = Chargement::count();
        do {
            $count_data = sprintf('%08d', $count);
            $reference = "CHRG-$departement_code-$count_data-$current_day-$ss";
            $count++;
        } while (Chargement::where('reference', $reference)->exists());

        return $reference;
    }
}
