<?php

namespace App\Services\Ccc;

use App\Models\CccAgrementState;
use Illuminate\Support\Facades\Log;

/**
 * ============================================================================
 *  REPÉRER LES AGRÉMENTS QUI VIENNENT DE PASSER À « APPROUVÉ »
 * ============================================================================
 *
 * Le cœur de la détection. À chaque passage :
 *
 *      1. on relit TOUS les agréments de la campagne chez le Conseil ;
 *      2. on les compare, un par un, à ce qu'on avait vu la fois d'avant ;
 *      3. ceux qui viennent de basculer à « approuvé » deviennent candidats.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI RELIRE TOUT, À CHAQUE FOIS
 * ----------------------------------------------------------------------------
 *
 * Parce que SYDORE ne sait pas dire ce qui a changé : aucune colonne de dernière
 * modification, et une `date_agrement` qui se remplit SUR PLACE, sans rien
 * laisser derrière elle.
 *
 * Un filigrane sur `DATE_demande` ne sauverait rien : il verrait les demandes
 * arriver, jamais les décisions tomber — le Conseil instruit une demande des
 * semaines après son dépôt, sans toucher à sa date.
 *
 * La comparaison à l'état précédent est donc la seule méthode juste. Elle a une
 * qualité que n'a aucun filigrane temporel : elle est INSENSIBLE AUX PASSAGES
 * MANQUÉS. Serveur arrêté trois jours, VPN coupé, planificateur en panne — au
 * retour, la comparaison retrouve exactement les mêmes basculements. Rien ne se
 * perd, tout est simplement différé.
 *
 * ----------------------------------------------------------------------------
 *  CE QUI FAIT FOI : `date_agrement`, ET RIEN D'AUTRE
 * ----------------------------------------------------------------------------
 *
 * ⚠️ Surtout pas `validation_agrement`, qui vaut 1 dès le dépôt de la demande.
 * Le raisonnement complet, chiffres de production à l'appui, est dans
 * CccAgrementState::estUnAgrementAccorde() — à lire avant de toucher à ce
 * fichier.
 *
 * ----------------------------------------------------------------------------
 *  LA RÈGLE QUI ÉVITE DE RESSUSCITER LES MORTS
 * ----------------------------------------------------------------------------
 *
 * ⚠️ Une ligne dont `traite_le` est renseigné a REÇU UNE DÉCISION DÉFINITIVE :
 * sa demande a été créée, ou un humain l'a rejetée, ou elle a échoué trop
 * souvent, ou elle est définitivement inéligible. Cette méthode n'y touche plus
 * jamais, quoi que raconte le Conseil ensuite.
 *
 * Sans ce garde, rejeter une demande au back-office ne servirait à rien : le
 * rejet supprime la ligne `agribusiness_signs`, l'agrément resterait approuvé
 * chez le Conseil, et le passage suivant recréerait fidèlement la demande qu'un
 * humain venait d'écarter.
 */
class CccAgrementMirrorSync
{
    /** @var CccReader */
    private $reader;

    public function __construct(CccReader $reader)
    {
        $this->reader = $reader;
    }

    /**
     * Rafraîchit la table miroir et rend le compte de ce qui s'est passé.
     *
     * @param bool $amorcage Amorçage : on enregistre l'existant SANS jamais le
     *                       rendre candidat. À faire une seule fois par
     *                       environnement, avant d'activer la planification.
     *
     * @return array{lues:int, nouvelles:int, transitions:int, candidats:int}
     */
    public function rafraichir(int $campagne, bool $amorcage = false): array
    {
        $agrements = $this->reader->agrementsCampagne($campagne);

        $compte = ['lues' => count($agrements), 'nouvelles' => 0, 'transitions' => 0, 'candidats' => 0];

        $maintenant = now();

        foreach ($agrements as $agrement) {
            $id = trim((string) ($agrement['Agrement_id'] ?? ''));

            if ($id === '') {
                continue;
            }

            $ligne = CccAgrementState::find($id);

            // La décision du Conseil, telle qu'elle se lit AUJOURD'HUI.
            $agree = CccAgrementState::estUnAgrementAccorde($agrement['date_agrement'] ?? null);

            $valeurs = [
                'code_op' => trim((string) ($agrement['CODE_OP'] ?? '')),
                'cam_code' => (int) ($agrement['CAM_CODE'] ?? $campagne),
                'camp_encours' => $this->entierOuNull($agrement['camp_encours'] ?? null),
                // Recopiés pour la traçabilité et le diagnostic UNIQUEMENT :
                // aucune décision ne s'appuie dessus, voir le docblock de classe.
                'validation_agrement' => $this->entierOuNull($agrement['validation_agrement'] ?? null),
                'control_agrem' => $this->entierOuNull($agrement['control_agrem'] ?? null),
                'date_demande' => $this->dateOuNull($agrement['DATE_demande'] ?? null),
                'date_agrement' => $this->dateOuNull($agrement['date_agrement'] ?? null),
                'deleg_id' => $this->entierOuNull($agrement['DELEG_ID'] ?? null),
                'code_depart' => $this->texteOuNull($agrement['CODE_DEPART'] ?? null),
                'nbre_product' => $this->entierOuNull($agrement['nbre_product'] ?? null),
                'derniere_vue_le' => $maintenant,
            ];

            // ---------------- Ligne inconnue ----------------
            if ($ligne === null) {
                $compte['nouvelles']++;

                // À l'amorçage, on photographie l'existant sans rien déclencher.
                // C'est ce qui évite de créer d'un coup une demande pour chacune
                // des ~1 500 coopératives déjà agréées cette campagne.
                //
                // ⚠️ MAIS SEULEMENT CELLES QUI SONT DÉJÀ AGRÉÉES. Neutraliser
                // aussi les demandes en attente de décision reviendrait à
                // neutraliser LA CAMPAGNE ENTIÈRE : `traite_le` fait sortir une
                // ligne du circuit pour toujours (voir la branche « ligne déjà
                // connue » plus bas, qui s'arrête net dès qu'il est renseigné).
                // Le Conseil accorde ses agréments au fil des semaines ; une
                // ligne encore sans date_agrement porte une décision À VENIR,
                // et c'est exactement celle qu'on veut voir tomber.
                //
                // L'échec serait silencieux : l'import continuerait de tourner
                // chaque heure en rapportant sereinement zéro candidat.
                if ($amorcage) {
                    if ($agree) {
                        $valeurs['etat'] = CccAgrementState::ETAT_AMORCE;
                        $valeurs['motif'] = 'anterieur';
                        $valeurs['traite_le'] = $maintenant;
                    } else {
                        $valeurs['etat'] = CccAgrementState::ETAT_IGNORE;
                        $valeurs['motif'] = 'pas_encore_agree';
                    }
                } elseif ($agree) {
                    $valeurs['etat'] = CccAgrementState::ETAT_CANDIDAT;
                    $valeurs['approuve_vu_le'] = $maintenant;
                    $compte['transitions']++;
                } else {
                    $valeurs['etat'] = CccAgrementState::ETAT_IGNORE;
                    $valeurs['motif'] = 'pas_encore_agree';
                }

                $valeurs['premiere_vue_le'] = $maintenant;
                $valeurs['agrement_id'] = $id;

                CccAgrementState::create($valeurs);

                continue;
            }

            // ---------------- Ligne déjà connue ----------------
            // La décision du Conseil telle qu'on l'avait mémorisée au passage
            // précédent. Toute la détection tient dans l'écart entre les deux.
            $ancienAgree = $ligne->estAgree();

            // Décision déjà prise : on met à jour les valeurs pour la traçabilité,
            // mais on ne redéclenche RIEN.
            if ($ligne->traite_le !== null) {
                if ($ligne->etat === CccAgrementState::ETAT_CREEE && $ancienAgree && !$agree) {
                    // Le Conseil a retiré un agrément pour lequel une coopérative
                    // existe peut-être déjà chez nous. On ne sait pas la fermer
                    // automatiquement — ce serait une autre fonctionnalité — mais
                    // le silence serait pire.
                    Log::warning('CCC : agrément retiré après création de la demande', [
                        'agrement_id' => $id,
                        'code_op' => $valeurs['code_op'],
                        'ancienne_date_agrement' => optional($ligne->date_agrement)->format('Y-m-d H:i:s'),
                        'nouvelle_date_agrement' => $valeurs['date_agrement'],
                    ]);
                }

                $ligne->fill($valeurs)->save();

                continue;
            }

            if ($agree) {
                if (!$ancienAgree) {
                    // LE basculement qu'on guette.
                    $valeurs['approuve_vu_le'] = $maintenant;
                    $compte['transitions']++;
                }

                // Déjà agréé au passage précédent mais pas encore traité : la
                // ligne reste candidate. C'est ce qui fait de cette table une
                // file de travail durable — un blocage temporaire (partage de
                // documents coupé, département pas encore calibré) se rattrape
                // tout seul au passage suivant.
                $valeurs['etat'] = CccAgrementState::ETAT_CANDIDAT;
            } else {
                // Le Conseil n'a pas encore accordé l'agrément, ou l'a retiré.
                $valeurs['etat'] = CccAgrementState::ETAT_IGNORE;
                $valeurs['motif'] = 'pas_encore_agree';
            }

            $ligne->fill($valeurs)->save();
        }

        $compte['candidats'] = CccAgrementState::enAttente($campagne)->count();

        return $compte;
    }

    private function entierOuNull($valeur): ?int
    {
        return ($valeur === null || $valeur === '') ? null : (int) $valeur;
    }

    private function texteOuNull($valeur): ?string
    {
        $valeur = trim((string) $valeur);

        return $valeur === '' ? null : $valeur;
    }

    /**
     * Les dates arrivent du pilote SQL Server sous des formes variées (objet
     * DateTime, chaîne, ou vide). On accepte tout ce qui est lisible, et on rend
     * null pour le reste plutôt que de laisser une exception faire tomber un lot
     * entier pour une date mal formée.
     */
    private function dateOuNull($valeur): ?string
    {
        if ($valeur === null || $valeur === '') {
            return null;
        }

        if ($valeur instanceof \DateTimeInterface) {
            return $valeur->format('Y-m-d H:i:s');
        }

        try {
            return (new \DateTime((string) $valeur))->format('Y-m-d H:i:s');
        } catch (\Exception $e) {
            return null;
        }
    }
}
