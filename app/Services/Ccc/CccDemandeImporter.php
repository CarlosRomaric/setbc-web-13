<?php

namespace App\Services\Ccc;

use App\Models\Agribusiness;
use App\Models\AgribusinessSign;
use App\Models\CccAgrementState;
use App\Services\Signup\CooperativeSignupService;
use App\Services\Signup\DemandeCooperativeExistanteException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ============================================================================
 *  TRANSFORMER LES AGRÉMENTS APPROUVÉS EN DEMANDES DE CRÉATION
 * ============================================================================
 *
 * Prend la file des candidats laissée par CccAgrementMirrorSync, et pour chacun :
 * va chercher l'opérateur et son gérant, récupère les pièces, fabrique la
 * demande, l'enregistre — ou l'écarte en disant pourquoi.
 *
 * ----------------------------------------------------------------------------
 *  ÉCARTÉ N'EST PAS PERDU
 * ----------------------------------------------------------------------------
 *
 * La distinction la plus importante de ce fichier est celle entre deux sortes
 * de refus :
 *
 *   - DÉFINITIF : il n'y a rien à faire, jamais. La coopérative existe déjà,
 *     le matricule est celui d'un traiteur, une demande est déjà en cours. La
 *     ligne reçoit `traite_le` et ne sera plus jamais reprise.
 *
 *   - TEMPORAIRE : l'information manque AUJOURD'HUI. Le département n'est pas
 *     encore calibré, le gérant n'est pas encore enregistré, le partage de
 *     documents est coupé. La ligne RESTE candidate, avec son motif, et le
 *     passage suivant la reprendra.
 *
 * C'est ce qui rend la mise en service progressive possible : on peut activer
 * l'import alors que la moitié des correspondances manquent encore, regarder le
 * décompte des motifs, corriger, et voir les coopératives concernées être
 * reprises toutes seules au passage d'après. Rien n'est à rejouer à la main.
 */
class CccDemandeImporter
{
    /**
     * Les motifs pour lesquels il n'y a rien à espérer d'un passage ultérieur.
     *
     * Tout le reste est temporaire, et la ligne reste dans la file.
     */
    private const MOTIFS_DEFINITIFS = [
        'deja_cooperative',
        'demande_deja_en_cours',
        'matricule_hors_format',
        'matricule_absent',
        'sur_liste_noire',
        'doublon_code_op',
    ];

    /** @var CccReader */
    private $reader;

    /** @var CccDemandeBuilder */
    private $builder;

    /** @var CccDocumentStore */
    private $documents;

    /** @var CooperativeSignupService */
    private $signups;

    public function __construct(
        CccReader $reader,
        CccDemandeBuilder $builder,
        CccDocumentStore $documents,
        CooperativeSignupService $signups
    ) {
        $this->reader = $reader;
        $this->builder = $builder;
        $this->documents = $documents;
        $this->signups = $signups;
    }

    /**
     * Traite la file des candidats de la campagne.
     *
     * @param int  $campagne
     * @param int  $limite    Nombre maximum de demandes créées sur ce passage.
     * @param bool $simulation « À blanc » : on va jusqu'au bout des contrôles et
     *                        des récupérations de documents — pour que le
     *                        rapport dise vrai — mais on n'écrit RIEN, ni en
     *                        base, ni sur le disque.
     * @param array<int, string> $matricules Restreindre à ces codes opérateurs.
     *
     * @return array{creees:array<int,string>, motifs:array<string,int>, echecs:array<string,string>}
     */
    public function importer(int $campagne, int $limite, bool $simulation = false, array $matricules = []): array
    {
        $candidats = $this->candidats($campagne, $matricules);

        $resultat = ['creees' => [], 'motifs' => [], 'echecs' => []];

        if ($candidats === []) {
            return $resultat;
        }

        $codesOp = array_values(array_unique(array_map(function (CccAgrementState $ligne) {
            return $ligne->code_op;
        }, $candidats)));

        $operateurs = $this->reader->operateurs($codesOp);
        $gerants = $this->reader->gerants($codesOp, $campagne);

        foreach ($candidats as $ligne) {
            if (count($resultat['creees']) >= $limite) {
                break;
            }

            try {
                $matricule = $this->traiterUnCandidat($ligne, $operateurs, $gerants, $simulation);

                $resultat['creees'][] = $matricule;
            } catch (CccIneligibleException $e) {
                $motif = $e->motif();

                $this->noterLeMotif($ligne, $motif, $simulation);

                // On compte par FAMILLE de motif : « document_absent:photo_dfe »
                // et « document_absent:photo_commercial_register » relèvent du
                // même problème et doivent s'additionner dans le rapport.
                $famille = strtok($motif, ':');
                $resultat['motifs'][$famille] = ($resultat['motifs'][$famille] ?? 0) + 1;
            } catch (\Throwable $e) {
                // Une vraie erreur, pas une inéligibilité. Elle ne doit jamais
                // faire tomber le reste du lot.
                $resultat['echecs'][$ligne->code_op] = $e->getMessage();

                Log::error('CCC : échec de reprise d\'un agrément', [
                    'agrement_id' => $ligne->agrement_id,
                    'code_op' => $ligne->code_op,
                    'erreur' => $e->getMessage(),
                ]);

                if (!$simulation) {
                    $this->noterLEchec($ligne, $e->getMessage());
                }
            }
        }

        return $resultat;
    }

    /**
     * Traite un candidat, ou lève une CccIneligibleException.
     *
     * @param array<string, array<string, mixed>> $operateurs
     * @param array<string, array<int, array<string, mixed>>> $gerants
     */
    private function traiterUnCandidat(
        CccAgrementState $ligne,
        array $operateurs,
        array $gerants,
        bool $simulation
    ): string {
        $codeOp = $ligne->code_op;

        if (!isset($operateurs[$codeOp])) {
            throw new CccIneligibleException('operateur_introuvable');
        }

        // Le contrôle d'existence est refait ICI, à chaque candidat, et non une
        // fois pour toutes en début de lot : une demande a pu être déposée au
        // formulaire pendant que ce lot s'exécute.
        if (AgribusinessSign::where('matricule', $codeOp)->exists()) {
            throw new CccIneligibleException('demande_deja_en_cours');
        }

        if (Agribusiness::where('reference', $codeOp)->exists()) {
            throw new CccIneligibleException('deja_cooperative');
        }

        // Les fichiers ne sont pas transactionnels : on note ce qu'on écrit pour
        // pouvoir tout défaire si la suite échoue.
        $this->documents->oublierLesEcritures();

        try {
            $demande = $this->builder->construire(
                $this->agrementDeLaLigne($ligne),
                $operateurs[$codeOp],
                $gerants[$codeOp] ?? []
            );

            $this->verifierLesTelephones($demande->toArray());

            if ($simulation) {
                // À blanc : on a tout vérifié, tout récupéré, donc le rapport dit
                // vrai — mais on remet le disque dans l'état où on l'a trouvé.
                $this->documents->toutDefaire();

                return $codeOp;
            }

            $sign = DB::transaction(function () use ($demande) {
                // L'appel à Panelys et l'email sont faits HORS transaction, une
                // fois la ligne écrite : ce sont des appels réseau, et les tenir
                // à l'intérieur maintiendrait un verrou d'écriture le temps
                // qu'ils répondent.
                return $this->signups->enregistrerDemande($demande, false, false);
            });

            $this->signups->pousserEtNotifier($sign);

            $ligne->fill([
                'etat' => CccAgrementState::ETAT_CREEE,
                'motif' => null,
                'traite_le' => now(),
                'agribusiness_sign_id' => $sign->id,
            ])->save();

            return $codeOp;
        } catch (DemandeCooperativeExistanteException $e) {
            $this->documents->toutDefaire();

            throw new CccIneligibleException('demande_deja_en_cours');
        } catch (CccIneligibleException $e) {
            $this->documents->toutDefaire();

            throw $e;
        } catch (\Throwable $e) {
            $this->documents->toutDefaire();

            throw $e;
        }
    }

    /**
     * Refuse un numéro déjà employé ailleurs.
     *
     * checkCustomerExistsPush() regarde d'abord chez nous (demandes,
     * coopératives, délégués, utilisateurs) PUIS chez Panelys. C'est le même
     * contrôle que subit un humain au formulaire ; on le réutilise tel quel
     * plutôt que d'en écrire une seconde version qui finirait par diverger.
     *
     * ⚠️ En cas d'indisponibilité de Push, on ÉCARTE plutôt que de laisser
     * passer : créer un compte sur un numéro déjà attribué est bien plus grave
     * que de différer une reprise d'une heure.
     */
    private function verifierLesTelephones(array $colonnes): void
    {
        if (!config('ccc.verifier_push', true)) {
            return;
        }

        foreach (['phone_pca' => 'telephone_pca_deja_utilise', 'phone' => 'telephone_gerant_deja_utilise'] as $champ => $motif) {
            try {
                if (checkCustomerExistsPush($colonnes[$champ])) {
                    throw new CccIneligibleException($motif);
                }
            } catch (CccIneligibleException $e) {
                throw $e;
            } catch (\Throwable $e) {
                throw new CccIneligibleException('verification_push_indisponible');
            }
        }
    }

    /**
     * Reconstitue la ligne d'agrément à partir du miroir.
     *
     * On se sert de la copie plutôt que de relire SYDORE : elle date du
     * rafraîchissement qui vient d'avoir lieu, et cela évite un aller-retour de
     * plus sur un lien lent.
     *
     * @return array<string, mixed>
     */
    private function agrementDeLaLigne(CccAgrementState $ligne): array
    {
        return [
            'Agrement_id' => $ligne->agrement_id,
            'CODE_OP' => $ligne->code_op,
            'CAM_CODE' => $ligne->cam_code,
            'DELEG_ID' => $ligne->deleg_id,
            'CODE_DEPART' => $ligne->code_depart,
            'nbre_product' => $ligne->nbre_product,
        ];
    }

    /**
     * Les candidats de la campagne, un seul par coopérative.
     *
     * ⚠️ (CODE_OP, CAM_CODE) n'est PAS unique chez le Conseil : une coopérative
     * qui redépose sa demande produit une seconde ligne d'agrément. Sans ce
     * dédoublonnage, on tenterait de créer deux demandes pour la même
     * coopérative — la seconde se heurterait au contrôle d'unicité, mais après
     * avoir inutilement récupéré et écrit huit fichiers.
     *
     * On retient la plus récente : `camp_encours` le plus élevé, puis la date de
     * dépôt la plus tardive.
     *
     * @return array<int, CccAgrementState>
     */
    private function candidats(int $campagne, array $matricules): array
    {
        $requete = CccAgrementState::enAttente($campagne)
            ->orderByDesc('camp_encours')
            ->orderByDesc('date_demande');

        if ($matricules !== []) {
            $requete->whereIn('code_op', array_map('strtoupper', $matricules));
        }

        $parCoop = [];

        foreach ($requete->get() as $ligne) {
            if (isset($parCoop[$ligne->code_op])) {
                // Doublon : celui-ci est plus ancien, on le sort de la file pour
                // de bon afin qu'il ne soit pas réexaminé à chaque passage.
                $ligne->fill([
                    'etat' => CccAgrementState::ETAT_IGNORE,
                    'motif' => 'doublon_code_op',
                    'traite_le' => now(),
                ])->save();

                continue;
            }

            $parCoop[$ligne->code_op] = $ligne;
        }

        return array_values($parCoop);
    }

    /** Consigne un motif d'exclusion, et décide s'il ferme la porte ou non. */
    private function noterLeMotif(CccAgrementState $ligne, string $motif, bool $simulation): void
    {
        if ($simulation) {
            return;
        }

        $definitif = in_array(strtok($motif, ':'), self::MOTIFS_DEFINITIFS, true);

        $ligne->fill([
            'motif' => $motif,
            // Un refus temporaire laisse la ligne CANDIDATE : elle sera reprise
            // dès que l'information manquante sera disponible.
            'etat' => $definitif ? CccAgrementState::ETAT_IGNORE : CccAgrementState::ETAT_CANDIDAT,
            'traite_le' => $definitif ? now() : null,
        ])->save();
    }

    /**
     * Compte un échec, et retire la ligne de la file au bout de trop d'essais.
     *
     * Sans ce plafond, une ligne définitivement cassée consommerait la limite de
     * chaque passage, indéfiniment, en empêchant les demandes saines de passer.
     */
    private function noterLEchec(CccAgrementState $ligne, string $erreur): void
    {
        $tentatives = (int) $ligne->tentatives + 1;
        $maximum = (int) config('ccc.import.max_tentatives', 3);

        $ligne->fill([
            'tentatives' => $tentatives,
            'derniere_tentative_le' => now(),
            'motif' => substr('erreur: '.$erreur, 0, 100),
            'etat' => $tentatives >= $maximum ? CccAgrementState::ETAT_ECHEC : CccAgrementState::ETAT_CANDIDAT,
            'traite_le' => $tentatives >= $maximum ? now() : null,
        ])->save();

        if ($tentatives >= $maximum) {
            Log::critical('CCC : agrément abandonné après trop d\'échecs — intervention humaine requise', [
                'agrement_id' => $ligne->agrement_id,
                'code_op' => $ligne->code_op,
                'tentatives' => $tentatives,
                'derniere_erreur' => $erreur,
            ]);
        }
    }
}
