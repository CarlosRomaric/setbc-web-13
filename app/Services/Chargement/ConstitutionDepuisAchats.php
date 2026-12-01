<?php

namespace App\Services\Chargement;

use App\Services\Sealed\SealedFormatPolicy;
use App\Models\Certification;
use App\Models\Chargement;
use App\Models\ChargementItem;
use App\Models\Sealed;
use App\Models\Storage;
use App\Models\User;
use App\Services\Sealed\SealedUsage;
use App\Support\ChargementDepuisAchatsAccess;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * ============================================================================
 *  VALIDER UN CHARGEMENT CONSTITUÉ DEPUIS LES ACHATS (SANS SCAN)
 * ============================================================================
 *
 * Le gestionnaire de chargement (ADG) a choisi des sacs dans les achats déjà
 * enregistrés. Cette classe les charge : elle crée le chargement (ou complète un
 * chargement « En attente » encore vide), écrit une ligne chargement_items par
 * sac, et le termine.
 *
 * ⚠️ LE RÉSULTAT EST UN CHARGEMENT ORDINAIRE. Mêmes tables, mêmes colonnes,
 * mêmes valeurs que ce que produit le scan une fois terminé (StoreChargementJob) :
 * statut « Terminé », load_quantity = somme des poids, end_chargement renseigné,
 * une ligne par scellé avec son magasin et son poids. C'est ce qui le rend
 * visible, sans rien y changer, à la liste des chargements, aux statistiques de
 * stock et à l'API SYDORE (chargements-sidore / chargements-items-sidore) — donc
 * au connaissement.
 *
 * Seule trace du mode de constitution : les lignes portent le user_id du
 * gestionnaire, là où le scan écrit celui du magasinier.
 *
 * ----------------------------------------------------------------------------
 *  🔐 TOUT EST REVÉRIFIÉ ICI, SOUS VERROU, DANS UNE TRANSACTION
 * ----------------------------------------------------------------------------
 *
 * L'écran a pu être affiché il y a une heure. Entre-temps un magasinier a pu
 * scanner un sac, un autre gestionnaire l'a pu valider. Donc :
 *
 *   1. un verrou par coopérative sérialise les validations de ses gestionnaires ;
 *   2. dans la transaction, chaque sac est relu (SacsChargeables::etatDesCodes,
 *      la même règle que l'écran) : un seul sac indisponible et TOUT est refusé,
 *      avec la liste des sacs en cause (SacsIndisponibles) ;
 *   3. l'index unique chargement_items.sealed_id reste le dernier rempart contre
 *      un scan concurrent : sa violation est traduite en SacsIndisponibles, et la
 *      transaction annule tout.
 *
 * Jamais de chargement à moitié écrit, jamais de sac ignoré en silence.
 */
class ConstitutionDepuisAchats
{
    /** Le statut d'un chargement validé — celui que lit SYDORE. */
    public const STATUT_VALIDE = 'Terminé';

    /** Seul statut d'un chargement existant qu'on accepte de compléter. */
    public const STATUT_A_COMPLETER = 'En attente';

    /**
     * Écart toléré entre le poids chargé et la quantité demandée : ±10 %,
     * bornes comprises (90 % et 110 % passent, 89,99 % et 110,01 % non).
     *
     * ⚠️ PLUS STRICT QUE LE SCAN. Le scan (PurchaseController::findByCode) ne
     * refuse qu'au-delà de 110 % et accepte n'importe quel poids inférieur. La
     * recette du sans scan (TC02 / TC03, novembre 2026) exige les deux bornes.
     *
     * Les colonnes years.tolerance_min_chargement / tolerance_max_chargement
     * existent, mais valent 0 sur toutes les campagnes (relevé du 30/11/2026) :
     * on ne s'y fie pas.
     */
    public const TOLERANCE_POIDS = 0.10;

    /** Nombre d'achats cités dans le message de refus de certification. */
    private const ACHATS_CITES = 5;

    /** Sac dont le scellé manque en base et ne peut être recréé (code non conforme). */
    public const MOTIF_NON_CONFORME = 'scellé absent de la base, code non conforme (14 chiffres : DR existante + campagne connue + séquence) : non recréé';

    private SealedUsage $sealedUsage;

    private NouveauChargement $nouveauChargement;

    public function __construct(SealedUsage $sealedUsage, NouveauChargement $nouveauChargement)
    {
        $this->sealedUsage = $sealedUsage;
        $this->nouveauChargement = $nouveauChargement;
    }

    /**
     * Crée et valide un chargement à partir de sacs sélectionnés.
     *
     * @param array $entete speculation_id, certification_id, storage_id, quantity
     *                      — les champs de la fenêtre « Nouveau chargement ».
     * @param array $codes  codes des scellés sélectionnés.
     *
     * @throws AuthorizationException|ValidationException|ConstitutionImpossible|SacsIndisponibles
     */
    public function creer(User $gestionnaire, array $entete, array $codes): Chargement
    {
        $this->autoriser($gestionnaire);
        $entete = $this->validerEntete($gestionnaire, $entete);
        $codes = $this->exigerDesSacs($codes);

        $campagne = $this->nouveauChargement->campagneEnCours($entete['speculation_id']);
        if (! $campagne) {
            throw new ConstitutionImpossible('Aucune campagne en cours pour ce produit : le chargement ne peut pas être créé.');
        }

        return $this->sousVerrou($gestionnaire, function () use ($gestionnaire, $entete, $codes, $campagne) {
            return DB::transaction(function () use ($gestionnaire, $entete, $codes, $campagne) {
                $sacs = $this->verifierLesSacs(
                    $gestionnaire,
                    $entete['speculation_id'],
                    Certification::findOrFail($entete['certification_id']),
                    $codes
                );
                $poids = $this->verifierLaTolerance($sacs, (float) $entete['quantity']);

                $chargement = new Chargement();
                $chargement->reference = $this->reference($gestionnaire);
                $chargement->user_id = $gestionnaire->id;
                $chargement->year_id = $campagne->id;
                $chargement->speculation_id = $entete['speculation_id'];
                $chargement->certification_id = $entete['certification_id'];
                $chargement->quantity = (float) $entete['quantity'];
                $chargement->date = date('Y-m-d');
                $this->terminer($chargement, $poids);
                $chargement->storages()->attach([$entete['storage_id']]);

                $this->chargerLesSacs($chargement, $entete['storage_id'], $gestionnaire, $sacs);

                return $this->journaliser($chargement, $gestionnaire, 'créé', $sacs);
            });
        });
    }

    /**
     * Complète un chargement « En attente », encore vide, créé par ce
     * gestionnaire, puis le valide.
     *
     * @throws AuthorizationException|ConstitutionImpossible|SacsIndisponibles
     */
    public function completer(User $gestionnaire, Chargement $chargement, array $codes): Chargement
    {
        $this->autoriser($gestionnaire);
        $codes = $this->exigerDesSacs($codes);

        return $this->sousVerrou($gestionnaire, function () use ($gestionnaire, $chargement, $codes) {
            return DB::transaction(function () use ($gestionnaire, $chargement, $codes) {
                // Relu sous verrou de ligne : un magasinier a pu le démarrer.
                $verrouille = Chargement::query()->whereKey($chargement->id)->lockForUpdate()->first();

                if (! $verrouille) {
                    throw new ConstitutionImpossible('Ce chargement n\'existe plus.');
                }

                $motif = $this->motifNonCompletable($gestionnaire, $verrouille);
                if ($motif !== null) {
                    throw new ConstitutionImpossible($motif);
                }

                $storageId = $verrouille->storages()->value('storages.id');
                if (! $storageId) {
                    throw new ConstitutionImpossible('Ce chargement n\'a pas de magasin : modifiez-le avant de le compléter.');
                }

                $certification = $verrouille->certification_id ? Certification::find($verrouille->certification_id) : null;
                if (! $certification) {
                    throw new ConstitutionImpossible(
                        'Ce chargement n\'a pas de certification : modifiez-le pour choisir sa certification avant de le compléter.'
                    );
                }

                $sacs = $this->verifierLesSacs($gestionnaire, $verrouille->speculation_id, $certification, $codes);
                $poids = $this->verifierLaTolerance($sacs, (float) $verrouille->quantity);

                $this->terminer($verrouille, $poids);
                $this->chargerLesSacs($verrouille, $storageId, $gestionnaire, $sacs);

                return $this->journaliser($verrouille, $gestionnaire, 'complété', $sacs);
            });
        });
    }

    /**
     * Pourquoi ce chargement ne peut PAS être complété depuis les achats, ou
     * null s'il le peut.
     *
     * - seul son auteur y touche (règle des boutons Modifier / Supprimer) ;
     * - il doit être « En attente » : un chargement démarré au scan appartient
     *   au magasinier, un chargement terminé est figé ;
     * - il doit être vide : mêler des sacs scannés et des sacs sélectionnés
     *   fausserait le contrôle de fin de scan (StoreChargementJob).
     */
    public function motifNonCompletable(User $gestionnaire, Chargement $chargement): ?string
    {
        if ((string) $chargement->user_id !== (string) $gestionnaire->id) {
            return 'Seul le gestionnaire qui a créé ce chargement peut le compléter.';
        }

        if ($chargement->status !== self::STATUT_A_COMPLETER) {
            return "Ce chargement est « {$chargement->status} » : seul un chargement « "
                . self::STATUT_A_COMPLETER . ' » peut être complété depuis les achats.';
        }

        if ($chargement->chargementItems()->exists()) {
            return 'Ce chargement contient déjà des sacs scannés : terminez-le par le scan.';
        }

        return null;
    }

    // ------------------------------------------------------------------------
    // LES CONTRÔLES
    // ------------------------------------------------------------------------

    private function autoriser(User $gestionnaire): void
    {
        if (! $gestionnaire->can(ChargementDepuisAchatsAccess::PERMISSION)) {
            throw new AuthorizationException('Vous n\'êtes pas autorisé à constituer un chargement depuis les achats.');
        }

        if (empty($gestionnaire->agribusiness_id)) {
            throw new AuthorizationException('Votre compte n\'est rattaché à aucune coopérative.');
        }

        if (! ChargementDepuisAchatsAccess::coopOuverte($gestionnaire->agribusiness_id)) {
            throw new AuthorizationException('Le chargement depuis les achats n\'est pas ouvert à votre coopérative.');
        }
    }

    /** Les règles de la fenêtre « Nouveau chargement », plus les appartenances. */
    private function validerEntete(User $gestionnaire, array $entete): array
    {
        $donnees = Validator::make($entete, [
            'speculation_id' => 'required|exists:speculations,id',
            'certification_id' => 'required|exists:certifications,id',
            'storage_id' => 'required',
            'quantity' => 'required|numeric|min:0.1',
        ], [
            'speculation_id.required' => 'Veuillez sélectionner un produit.',
            'certification_id.required' => 'Veuillez sélectionner une certification.',
            'storage_id.required' => 'Veuillez sélectionner un magasin pour ce chargement.',
            'quantity.required' => 'Le champ quantité à charger est obligatoire.',
            'quantity.min' => 'La quantité à charger doit être positive.',
        ])->validate();

        if (! Certification::whereKey($donnees['certification_id'])->where('speculation_id', $donnees['speculation_id'])->exists()) {
            throw ValidationException::withMessages(['certification_id' => 'Cette certification n\'appartient pas au produit choisi.']);
        }

        // Le formulaire ne propose que les magasins de la coopérative ; le
        // serveur ne le suppose pas.
        if (! Storage::whereKey($donnees['storage_id'])->where('agribusiness_id', $gestionnaire->agribusiness_id)->exists()) {
            throw ValidationException::withMessages(['storage_id' => 'Ce magasin n\'appartient pas à votre coopérative.']);
        }

        return $donnees;
    }

    /** @return string[] codes distincts, en chaînes */
    private function exigerDesSacs(array $codes): array
    {
        $codes = array_values(array_unique(array_filter(array_map(function ($code) {
            return trim((string) $code);
        }, $codes), 'strlen')));

        if (empty($codes)) {
            throw new ConstitutionImpossible('Aucun sac sélectionné : un chargement vide ne peut pas être validé.');
        }

        return $codes;
    }

    /**
     * Relit chaque sac. Tous disponibles et tous de la certification du
     * chargement, ou rien.
     *
     * Un sac indisponible lève SacsIndisponibles : l'écran le retire du
     * brouillon. Une certification différente lève ConstitutionImpossible et
     * laisse le brouillon intact : le gestionnaire choisit alors la bonne
     * certification du chargement, ou retire lui-même les achats en cause.
     *
     * @return array<string, float> code => poids (kg), poids relu en base
     */
    private function verifierLesSacs(User $gestionnaire, $speculationId, Certification $certification, array $codes): array
    {
        app(SealedFormatPolicy::class)->assertCodes($codes, $gestionnaire->agribusiness);

        $etat = (new SacsChargeables((string) $gestionnaire->agribusiness_id, (string) $speculationId))->etatDesCodes($codes);
        $nonRecreables = array_flip($this->sealedUsage->absentsNonConformes($codes));

        $refus = [];
        $sacs = [];
        $autresCertifications = [];

        foreach ($codes as $code) {
            $sac = $etat[$code] ?? null;

            if (! $sac || ! $sac['perimetre']) {
                $refus[$code] = 'n\'appartient à aucun achat de votre coopérative pour ce produit';
            } elseif ($sac['charge']) {
                $refus[$code] = $sac['chargement']
                    ? "déjà dans le chargement {$sac['chargement']}"
                    : 'déjà utilisé dans un chargement';
            } elseif (isset($nonRecreables[$code])) {
                $refus[$code] = self::MOTIF_NON_CONFORME;
            } else {
                $sacs[$code] = $sac['poids'];

                foreach ($sac['achats'] as $reference => $certificationAchat) {
                    if (! SacsChargeables::certificationCorrespond($certificationAchat, $certification->name, $certification->code)) {
                        $autresCertifications[$reference] = $certificationAchat;
                    }
                }
            }
        }

        if (! empty($refus)) {
            throw new SacsIndisponibles($refus);
        }

        if (! empty($autresCertifications)) {
            throw new ConstitutionImpossible($this->motifCertification($certification, $autresCertifications));
        }

        return $sacs;
    }

    /** @param array<string, ?string> $achats référence => certification de l'achat */
    private function motifCertification(Certification $certification, array $achats): string
    {
        ksort($achats);

        $cites = [];
        foreach (array_slice($achats, 0, self::ACHATS_CITES, true) as $reference => $certificationAchat) {
            $cites[] = $reference . ' (' . (($certificationAchat ?? '') !== '' ? $certificationAchat : 'sans certification') . ')';
        }

        $reste = count($achats) - count($cites);

        return sprintf(
            '%d achat(s) n\'ont pas la certification du chargement (%s) : %s%s. '
                . 'Choisissez la certification du chargement qui correspond aux achats, ou retirez ces achats.',
            count($achats),
            $certification->name,
            implode(', ', $cites),
            $reste > 0 ? " et {$reste} autre(s)" : ''
        );
    }

    /** @return float le poids total (kg) */
    private function verifierLaTolerance(array $sacs, float $quantite): float
    {
        $poids = round(array_sum($sacs), 2);
        [$plancher, $plafond] = self::bornesDePoids($quantite);
        $tolerance = (int) round(self::TOLERANCE_POIDS * 100);

        if ($poids > $plafond) {
            throw new ConstitutionImpossible(sprintf(
                'Le poids sélectionné (%s kg) dépasse de plus de %d %% la quantité demandée (%s kg, au plus %s kg). '
                    . 'Retirez des sacs ou augmentez la quantité du chargement.',
                number_format($poids, 2, ',', ' '),
                $tolerance,
                number_format($quantite, 2, ',', ' '),
                number_format($plafond, 2, ',', ' ')
            ));
        }

        if ($poids < $plancher) {
            throw new ConstitutionImpossible(sprintf(
                'Le poids sélectionné (%s kg) est inférieur de plus de %d %% à la quantité demandée (%s kg, au moins %s kg). '
                    . 'Ajoutez des sacs ou diminuez la quantité du chargement.',
                number_format($poids, 2, ',', ' '),
                $tolerance,
                number_format($quantite, 2, ',', ' '),
                number_format($plancher, 2, ',', ' ')
            ));
        }

        return $poids;
    }

    /**
     * Le poids minimal et maximal accepté pour une quantité demandée (kg),
     * bornes comprises. Lu aussi par l'écran, pour avertir avant la validation.
     *
     * @return array{0: float, 1: float} [plancher, plafond]
     */
    public static function bornesDePoids(float $quantite): array
    {
        return [
            round($quantite * (1 - self::TOLERANCE_POIDS), 2),
            round($quantite * (1 + self::TOLERANCE_POIDS), 2),
        ];
    }

    // ------------------------------------------------------------------------
    // LES ÉCRITURES
    // ------------------------------------------------------------------------

    /** Ce que StoreChargementJob écrit en fin de scan. */
    private function terminer(Chargement $chargement, float $poids): void
    {
        $chargement->status = self::STATUT_VALIDE;
        $chargement->load_quantity = $poids;
        $chargement->end_chargement = $this->maintenantPourLaBase();
        $chargement->save();
    }

    /**
     * Une ligne chargement_items par sac, comme au scan.
     *
     * Le scellé manquant d'un sac acheté est recréé, comme au scan et comme à
     * l'achat, si son code est conforme (SealedUsage::findOrCreateForPurchasedCode).
     * Les non conformes ont déjà été refusés par verifierLesSacs ; il ne reste
     * ici que l'échec d'écriture, signalé pour tous les sacs en cause d'un coup.
     */
    private function chargerLesSacs(Chargement $chargement, string $storageId, User $gestionnaire, array $sacs): void
    {
        $scelles = $this->scelles(array_map('strval', array_keys($sacs)), $gestionnaire);

        $introuvables = array_diff_key($sacs, $scelles);
        if (! empty($introuvables)) {
            throw new SacsIndisponibles(array_fill_keys(
                array_map('strval', array_keys($introuvables)),
                'scellé absent de la base et création impossible (voir le journal)'
            ));
        }

        foreach ($sacs as $code => $poids) {
            $code = (string) $code;
            $scelle = $scelles[$code];

            try {
                ChargementItem::create([
                    'chargement_id' => $chargement->id,
                    'storage_id' => $storageId,
                    'user_id' => $gestionnaire->id,
                    'sealed_id' => $scelle->id,
                    'weight' => $poids,
                ]);
            } catch (QueryException $e) {
                if ($this->estUnDoublon($e)) {
                    throw new SacsIndisponibles([$code => 'chargé entre-temps dans un autre chargement']);
                }

                throw $e;
            }
        }
    }

    /** @return array<string, Sealed> code => scellé */
    private function scelles(array $codes, User $gestionnaire): array
    {
        $scelles = [];

        foreach (array_chunk($codes, SacsChargeables::TAILLE_PAQUET) as $paquet) {
            foreach (Sealed::whereIn('code', $paquet)->get(['id', 'code']) as $scelle) {
                $scelles[(string) $scelle->code] = $scelles[(string) $scelle->code] ?? $scelle;
            }
        }

        foreach ($codes as $code) {
            if (! isset($scelles[$code])) {
                $cree = $this->sealedUsage->findOrCreateForPurchasedCode($code, $gestionnaire->agribusiness);

                if ($cree) {
                    $scelles[$code] = $cree;
                }
            }
        }

        return $scelles;
    }

    /** Violation de l'index unique chargement_items.sealed_id (MySQL comme SQL Server). */
    private function estUnDoublon(QueryException $e): bool
    {
        return (string) $e->getCode() === '23000' && stripos($e->getMessage(), 'duplicate') !== false;
    }

    private function reference(User $gestionnaire): string
    {
        try {
            return $this->nouveauChargement->reference($gestionnaire);
        } catch (RuntimeException $e) {
            throw new ConstitutionImpossible($e->getMessage());
        }
    }

    /**
     * Un verrou par coopérative : deux gestionnaires de la même coopérative ne
     * valident pas en même temps. Sans magasin de verrous, on s'appuie sur la
     * transaction et l'index unique seuls (voir l'en-tête).
     */
    private function sousVerrou(User $gestionnaire, callable $travail)
    {
        if (! Cache::getStore() instanceof LockProvider) {
            return $travail();
        }

        try {
            return Cache::lock('chargements:depuis-achats:' . $gestionnaire->agribusiness_id, 120)->block(15, $travail);
        } catch (LockTimeoutException $e) {
            throw new ConstitutionImpossible(
                'Un autre chargement de votre coopérative est en cours de validation. Réessayez dans quelques secondes.'
            );
        }
    }

    /**
     * Même format que les dates de App\Models\Model : sur SQL Server, une date
     * « Y-m-d H:i:s » est lue selon la langue de la connexion.
     */
    private function maintenantPourLaBase(): string
    {
        return DB::connection()->getDriverName() === 'mysql'
            ? Carbon::now()->format('Y-m-d H:i:s')
            : Carbon::now()->format('Ymd H:i');
    }

    private function journaliser(Chargement $chargement, User $gestionnaire, string $action, array $sacs): Chargement
    {
        Log::info("Chargement {$chargement->reference} {$action} depuis les achats (sans scan)", [
            'chargement_id' => $chargement->id,
            'user_id' => $gestionnaire->id,
            'agribusiness_id' => $gestionnaire->agribusiness_id,
            'sacs' => count($sacs),
            'poids' => $chargement->load_quantity,
        ]);

        return $chargement->fresh();
    }
}
