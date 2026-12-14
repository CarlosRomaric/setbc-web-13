<?php

namespace App\Http\Livewire\Chargement;

use App\Models\Certification;
use App\Models\Chargement;
use App\Models\Speculation;
use App\Models\Storage;
use App\Models\Year;
use App\Services\Chargement\ConstitutionDepuisAchats as Constitution;
use App\Services\Chargement\ConstitutionImpossible;
use App\Services\Chargement\NouveauChargement;
use App\Services\Chargement\SacsChargeables;
use App\Services\Chargement\SacsIndisponibles;
use App\Services\Sealed\SealedUsage;
use App\Support\ChargementDepuisAchatsAccess;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * ============================================================================
 *  L'ÉCRAN « CONSTITUER DEPUIS LES ACHATS »
 * ============================================================================
 *
 * Le gestionnaire de chargement choisit, dans les achats déjà enregistrés, les
 * sacs à charger — un achat entier, ou quelques sacs d'un achat — sans que le
 * magasinier ne les scanne. Second mode de constitution, à côté du scan, qui
 * reste inchangé.
 *
 * Ce composant ne décide RIEN de ce qui est chargeable : il affiche ce que
 * SacsChargeables calcule, et remet la sélection à ConstitutionDepuisAchats, qui
 * revérifie tout à la validation. Un sac affiché disponible il y a une heure
 * peut donc être refusé à la validation — et l'écran dit lequel, et pourquoi.
 *
 * ----------------------------------------------------------------------------
 *  LE BROUILLON VIT EN SESSION
 * ----------------------------------------------------------------------------
 *
 * La sélection en cours (« sacs temporairement sélectionnés ») est rangée en
 * session, par utilisateur et par chargement, et non dans une propriété
 * publique : elle survit à un rechargement de la page, et ses centaines de sacs
 * ne font pas l'aller-retour avec le navigateur à chaque clic.
 *
 * ⚠️ UN BROUILLON NE RÉSERVE RIEN. Tant qu'il n'est pas validé, ses sacs restent
 * disponibles pour le scan et pour les autres gestionnaires. Réserver aurait
 * immobilisé du stock dans des brouillons abandonnés.
 */
class ConstituerDepuisAchats extends Component
{
    use LivewireAlert, WithPagination;

    public const PAR_PAGE = 15;

    /**
     * Nombre maximal de sacs dans un brouillon. Un camion en porte quelques
     * centaines ; au-delà, « tout sélectionner » est presque sûrement une
     * erreur de filtre, et la validation serait refusée de toute façon.
     */
    public const PLAFOND_SELECTION = 2000;

    private const FILTRES = [
        'campagne', 'delegue', 'dateDebut', 'dateFin', 'reference', 'producteur', 'magasin',
    ];

    private const ENTETE = ['speculation', 'certification', 'storage_id', 'quantity'];

    protected $paginationTheme = 'tailwind';

    /** Le chargement « En attente » à compléter, ou null pour un nouveau. */
    public $chargementId = null;

    // En-tête d'un NOUVEAU chargement — les champs de « Nouveau chargement ».
    public $speculation = '';
    public $certification = '';
    public $storage_id = '';
    public $quantity = '';

    // Filtres. « campagne » vide = campagne du chargement.
    public $campagne = '';
    public $delegue = '';
    public $dateDebut = '';
    public $dateFin = '';
    public $reference = '';
    public $producteur = '';
    public $magasin = '';

    /** L'achat dont le détail est ouvert. */
    public $achatOuvert = null;

    /** Les codes cochés dans le détail, pas encore ajoutés. */
    public $coches = [];

    /** Les achats cochés dans la liste, toutes pages confondues, pas encore ajoutés. */
    public $achatsCoches = [];

    /** Case d'en-tête : tous les achats filtrés sont cochés. */
    public $tousCoches = false;

    /** Les sacs refusés à la dernière validation : code => motif. */
    public $refuses = [];

    public function mount($chargement = null)
    {
        $this->autoriser();

        if ($chargement) {
            $modele = Chargement::with('storages')->findOrFail($chargement);
            $motif = app(Constitution::class)->motifNonCompletable(auth()->user(), $modele);

            abort_if($motif !== null, 403, (string) $motif);

            $this->chargementId = $modele->id;
            $this->speculation = $modele->speculation_id;
            $this->certification = $modele->certification_id;
            $this->storage_id = optional($modele->storages->first())->id;
            $this->quantity = $modele->quantity;

            return;
        }

        // Un nouveau chargement en cours de constitution : on reprend son en-tête.
        foreach ($this->brouillon()['entete'] as $champ => $valeur) {
            if (in_array($champ, self::ENTETE, true)) {
                $this->{$champ} = $valeur;
            }
        }
    }

    public function updated($propriete)
    {
        if (in_array($propriete, self::FILTRES, true)) {
            $this->resetPage();
            $this->fermerAchat();
            $this->decocherAchats();
        }

        if ($this->chargementId || ! in_array($propriete, self::ENTETE, true)) {
            return;
        }

        if ($propriete === 'speculation') {
            // Changer de produit change tout ce qui est chargeable.
            $this->certification = '';
            $this->campagne = '';
            $this->delegue = '';
        }

        if (in_array($propriete, ['speculation', 'certification'], true)) {
            // Seuls les achats de la certification du chargement sont proposés :
            // changer de produit ou de certification change toute la liste.
            $this->resetPage();
            $this->fermerAchat();
            $this->decocherAchats();
        }

        $this->enregistrer($this->sacs());
    }

    /** Case d'en-tête de la liste des achats. */
    public function updatedTousCoches($valeur)
    {
        $valeur ? $this->cocherTousLesAchats() : $this->decocherAchats();
    }

    /** Décocher une ligne à la main : la liste n'est plus « tout cochée ». */
    public function updatedAchatsCoches()
    {
        $this->tousCoches = false;
    }

    // ------------------------------------------------------------------------
    // SÉLECTIONNER
    // ------------------------------------------------------------------------

    /** « Tout l'achat » : ses sacs encore disponibles, et eux seuls. */
    public function ajouterAchat($purchaseId)
    {
        $this->autoriser();

        if ($service = $this->sacsChargeables(false)) {
            $this->ajouter($service->sacsDisponiblesDeLAchat((string) $purchaseId));
            $this->achatsCoches = array_values(array_diff((array) $this->achatsCoches, [(string) $purchaseId]));
        }
    }

    /**
     * Coche tous les achats filtrés, toutes pages confondues — sauf ceux dont
     * tous les sacs disponibles sont déjà dans la sélection.
     */
    public function cocherTousLesAchats()
    {
        $this->autoriser();

        if (! $service = $this->sacsChargeables(true)) {
            $this->decocherAchats();

            return;
        }

        $achats = $service->achatsFiltres();

        if (array_sum($achats) > self::PLAFOND_SELECTION) {
            $this->decocherAchats();
            $this->alerte('error', 'Plus de ' . self::PLAFOND_SELECTION . ' sacs correspondent aux filtres : affinez-les avant de tout cocher.');

            return;
        }

        $dejaPris = collect($this->sacs())->countBy(function ($fiche) {
            return (string) $fiche['achat'];
        })->all();

        $this->achatsCoches = array_values(array_map('strval', array_keys(array_filter($achats, function ($sacs, $id) use ($dejaPris) {
            return $sacs > ($dejaPris[(string) $id] ?? 0);
        }, ARRAY_FILTER_USE_BOTH))));
        $this->tousCoches = ! empty($this->achatsCoches);

        if (empty($this->achatsCoches)) {
            $this->alerte('info', 'Tous les achats filtrés sont déjà dans la sélection.');
        }
    }

    public function decocherAchats()
    {
        $this->achatsCoches = [];
        $this->tousCoches = false;
    }

    /** Ajoute au brouillon les sacs disponibles des achats cochés dans la liste. */
    public function ajouterAchatsCoches()
    {
        $this->autoriser();

        if (empty($this->achatsCoches) || ! $service = $this->sacsChargeables(false)) {
            return;
        }

        // Cochés gardés si l'ajout est refusé (plafond) : on peut en décocher.
        if ($this->ajouter($service->sacsDisponiblesDesAchats((array) $this->achatsCoches))) {
            $this->decocherAchats();
        }
    }

    /** « Sélectionner tous les résultats filtrés ». */
    public function selectionnerTousLesResultats()
    {
        $this->autoriser();

        if (! $service = $this->sacsChargeables(true)) {
            return;
        }

        $fiches = $service->sacsFiltres(self::PLAFOND_SELECTION);

        if ($fiches === null) {
            $this->alerte('error', 'Plus de ' . self::PLAFOND_SELECTION . ' sacs correspondent aux filtres : affinez-les avant de tout sélectionner.');

            return;
        }

        $this->ajouter($fiches);
    }

    public function ouvrirAchat($purchaseId)
    {
        $this->achatOuvert = $this->achatOuvert === (string) $purchaseId ? null : (string) $purchaseId;
        $this->coches = [];
    }

    public function fermerAchat()
    {
        $this->achatOuvert = null;
        $this->coches = [];
    }

    /** Coche tous les sacs disponibles, non encore sélectionnés, de l'achat ouvert. */
    public function cocherTout()
    {
        $service = $this->sacsChargeables(false);
        $detail = ($service && $this->achatOuvert) ? $service->detailAchat($this->achatOuvert) : null;
        $selection = $this->sacs();
        $nonRecreables = $this->nonRecreables($detail);

        $this->coches = collect($detail ?: [])
            ->filter(function ($sac) use ($selection, $nonRecreables) {
                return $sac['etat'] === SacsChargeables::DISPONIBLE
                    && ! isset($selection[$sac['code']])
                    && ! isset($nonRecreables[$sac['code']]);
            })
            ->pluck('code')
            ->values()
            ->all();
    }

    /** Ajoute au brouillon les seuls sacs cochés de l'achat ouvert. */
    public function ajouterCoches()
    {
        $this->autoriser();

        if (! $this->achatOuvert || empty($this->coches) || ! $service = $this->sacsChargeables(false)) {
            return;
        }

        $this->ajouter($service->sacsDisponiblesDeLAchat($this->achatOuvert, (array) $this->coches));
        $this->coches = [];
    }

    // ------------------------------------------------------------------------
    // RETIRER
    // ------------------------------------------------------------------------

    public function retirerSac($code)
    {
        $sacs = $this->sacs();
        unset($sacs[(string) $code]);
        $this->enregistrer($sacs);
    }

    public function retirerAchat($purchaseId)
    {
        $this->retirerSi(function ($fiche) use ($purchaseId) {
            return (string) $fiche['achat'] === (string) $purchaseId;
        });
    }

    public function retirerDelegue($userId)
    {
        $this->retirerSi(function ($fiche) use ($userId) {
            return (string) $fiche['delegue'] === (string) $userId;
        });
    }

    public function viderSelection()
    {
        $this->enregistrer([]);
        $this->refuses = [];
    }

    /** Nouveau chargement : prendre le poids sélectionné comme quantité à charger. */
    public function utiliserLePoidsSelectionne()
    {
        if ($this->chargementId) {
            return;
        }

        // Kilos entiers (QuantiteACharger) : arrondi au kilo, 1 kg au moins.
        // L'écart d'arrondi (0,5 kg au plus) reste dans la tolérance de ±10 %
        // dès 5 kg ; en dessous (ex. 3,4 kg), aucun entier ne passe : le
        // chargement de quelques kilos se fait alors par le scan.
        $this->quantity = max(1, (int) round(array_sum(array_column($this->sacs(), 'poids'))));
        $this->enregistrer($this->sacs());
    }

    // ------------------------------------------------------------------------
    // VALIDER
    // ------------------------------------------------------------------------

    public function valider()
    {
        $this->autoriser();

        $constitution = app(Constitution::class);
        $codes = array_map('strval', array_keys($this->sacs()));

        try {
            $chargement = $this->chargementId
                ? $constitution->completer(auth()->user(), Chargement::findOrFail($this->chargementId), $codes)
                : $constitution->creer(auth()->user(), [
                    'speculation_id' => $this->speculation,
                    'certification_id' => $this->certification,
                    'storage_id' => $this->storage_id,
                    'quantity' => $this->quantity,
                ], $codes);
        } catch (SacsIndisponibles $e) {
            // Les sacs en cause quittent le brouillon ; les autres y restent.
            $this->refuses = $e->motifs();
            $sacs = $this->sacs();
            foreach (array_keys($e->motifs()) as $code) {
                unset($sacs[(string) $code]);
            }
            $this->enregistrer($sacs);
            $this->alerte('error', $e->getMessage(), 8000);

            return;
        } catch (ConstitutionImpossible $e) {
            $this->alerte('error', $e->getMessage(), 8000);

            return;
        }

        session()->forget($this->cleBrouillon());

        return $this->flash('success', "Chargement {$chargement->reference} validé.", [
            'position' => 'top-end',
            'timer' => 4000,
            'toast' => true,
            'text' => $chargement->chargementItems()->count() . ' sac(s), ' . number_format($chargement->load_quantity, 2, ',', ' ') . ' kg',
            'width' => '350',
        ], route('backend.chargements.index'));
    }

    // ------------------------------------------------------------------------
    // L'AFFICHAGE
    // ------------------------------------------------------------------------

    public function render()
    {
        $service = $this->sacsChargeables(true);
        $speculation = $this->speculationDuChargement();
        $selection = $this->sacs();
        $chargement = $this->chargementId
            ? Chargement::with(['storages', 'certification', 'speculation', 'year'])->find($this->chargementId)
            : null;
        $detail = ($service && $this->achatOuvert) ? $service->detailAchat($this->achatOuvert) : null;

        return view('livewire.chargement.constituer-depuis-achats', [
            'chargement' => $chargement,
            'speculations' => Speculation::all(),
            'certifications' => $speculation ? Certification::where('speculation_id', $speculation)->get() : collect(),
            'magasins' => Storage::where('agribusiness_id', auth()->user()->agribusiness_id)->orderBy('name')->get(['id', 'name']),
            'campagneDuChargement' => $this->campagneDuChargement(),
            'achats' => $service ? $service->achats(self::PAR_PAGE, (int) $this->page) : null,
            'totaux' => $service ? $service->totaux() : null,
            'delegues' => $service ? $service->deleguesDisponibles() : collect(),
            'certificationDuChargement' => optional($this->certificationDuChargement())->name,
            'detail' => $detail,
            'nonRecreables' => $this->nonRecreables($detail),
            'selection' => $selection,
            // Chaque scellé sélectionné et son poids, groupés par achat.
            'scellesSelectionnes' => collect($selection)->sortBy(function ($fiche) {
                return $fiche['reference'] . '|' . $fiche['code'];
            })->values()->all(),
            'selectionParAchat' => collect($selection)->countBy(function ($fiche) {
                return $fiche['achat'];
            })->all(),
            'resume' => $this->resume($selection, $chargement),
        ]);
    }

    /**
     * Le résumé du brouillon : délégués, achats, sacs, poids, écart à la cible,
     * avertissements.
     */
    private function resume(array $selection, ?Chargement $chargement): array
    {
        $poids = round(array_sum(array_column($selection, 'poids')), 2);
        $cible = (float) ($chargement ? $chargement->quantity : $this->quantity);

        $achats = [];
        $delegues = [];
        foreach ($selection as $fiche) {
            $achat = $achats[$fiche['achat']] ?? ['reference' => $fiche['reference'], 'sacs' => 0, 'poids' => 0.0];
            $achat['sacs']++;
            $achat['poids'] += $fiche['poids'];
            $achats[$fiche['achat']] = $achat;

            $delegue = $delegues[$fiche['delegue']] ?? ['nom' => $fiche['delegue_nom'], 'sacs' => 0, 'poids' => 0.0];
            $delegue['sacs']++;
            $delegue['poids'] += $fiche['poids'];
            $delegues[$fiche['delegue']] = $delegue;
        }

        $avertissements = [];
        $tolerance = (int) round(Constitution::TOLERANCE_POIDS * 100);

        if ($cible <= 0) {
            $avertissements[] = 'Renseignez la quantité à charger : elle sert de cible et de contrôle de tolérance.';
        } elseif ($poids > 0) {
            [$plancher, $plafond] = Constitution::bornesDePoids($cible);

            if ($poids > $plafond) {
                $avertissements[] = "Le poids sélectionné dépasse de plus de {$tolerance} % la quantité demandée : la validation sera refusée.";
            } elseif ($poids < $plancher) {
                $avertissements[] = "Le poids sélectionné est inférieur de plus de {$tolerance} % à la quantité demandée : la validation sera refusée.";
            }
        }

        $certification = Certification::find($chargement ? $chargement->certification_id : $this->certification);
        if ($certification && ! empty($selection)) {
            $differentes = collect($selection)
                ->unique('achat')
                ->reject(function ($fiche) use ($certification) {
                    return SacsChargeables::certificationCorrespond($fiche['certification'], $certification->name, $certification->code);
                })
                ->count();

            if ($differentes > 0) {
                $avertissements[] = "{$differentes} achat(s) sélectionné(s) portent une certification différente de celle du chargement ({$certification->name}) : la validation sera refusée. Choisissez la certification qui correspond aux achats, ou retirez-les.";
            }
        }

        return [
            'sacs' => count($selection),
            'poids' => $poids,
            'cible' => $cible,
            'ecart' => round($cible - $poids, 2),
            'achats' => $achats,
            'delegues' => $delegues,
            'avertissements' => $avertissements,
        ];
    }

    // ------------------------------------------------------------------------
    // LES OUTILS
    // ------------------------------------------------------------------------

    /**
     * 🔐 À CHAQUE ACTION, pas seulement au montage : une requête Livewire
     * n'emprunte pas la route de la page, donc pas son contrôle d'accès.
     */
    private function autoriser(): void
    {
        abort_unless(ChargementDepuisAchatsAccess::autorise(auth()->user()), 403);
    }

    /**
     * Le produit du chargement. Pour un chargement existant, relu en BASE :
     * une propriété publique peut être réécrite par le navigateur.
     */
    private function speculationDuChargement(): ?string
    {
        if ($this->chargementId) {
            $speculation = Chargement::whereKey($this->chargementId)->value('speculation_id');

            return $speculation ? (string) $speculation : null;
        }

        return $this->speculation ? (string) $this->speculation : null;
    }

    private function campagneDuChargement(): ?Year
    {
        if ($this->chargementId) {
            return Year::find(Chargement::whereKey($this->chargementId)->value('year_id'));
        }

        $speculation = $this->speculationDuChargement();

        return $speculation ? app(NouveauChargement::class)->campagneEnCours($speculation) : null;
    }

    /**
     * La certification du chargement. Pour un chargement existant, relue en
     * BASE, comme son produit.
     */
    private function certificationDuChargement(): ?Certification
    {
        $id = $this->chargementId
            ? Chargement::whereKey($this->chargementId)->value('certification_id')
            : $this->certification;

        return $id ? Certification::find($id) : null;
    }

    /**
     * null tant que le produit ET la certification ne sont pas choisis :
     * seuls les achats de la certification du chargement sont proposés.
     */
    private function sacsChargeables(bool $avecFiltres): ?SacsChargeables
    {
        $speculation = $this->speculationDuChargement();
        $certification = $this->certificationDuChargement();

        if (! $speculation || ! $certification) {
            return null;
        }

        if ($this->campagne === SacsChargeables::TOUTES_CAMPAGNES) {
            $campagne = null;
        } else {
            $campagne = optional($this->campagneDuChargement())->id;

            // Pas de campagne en cours : on ne montre rien plutôt que tout.
            if (! $campagne) {
                $campagne = '00000000-0000-0000-0000-000000000000';
            }
        }

        return (new SacsChargeables(
            (string) auth()->user()->agribusiness_id,
            $speculation,
            $campagne ? (string) $campagne : null,
            $avecFiltres ? [
                'delegue' => $this->delegue,
                'date_debut' => $this->dateDebut,
                'date_fin' => $this->dateFin,
                'reference' => $this->reference,
                'producteur' => $this->producteur,
                'magasin' => $this->magasin,
            ] : []
        ))->pourLaCertification($certification);
    }

    /**
     * Les sacs dont le scellé manque en base et ne serait pas recréé (code non
     * conforme) sont écartés dès l'ajout : la validation les refuserait.
     *
     * @return bool false si le plafond de sacs refuse l'ajout
     */
    private function ajouter(array $fiches): bool
    {
        $sacs = $this->sacs();
        $nouveaux = array_diff_key($fiches, $sacs);

        $ecartes = app(SealedUsage::class)->absentsNonConformes(array_keys($nouveaux));
        $nouveaux = array_diff_key($nouveaux, array_flip($ecartes));
        $avisEcartes = empty($ecartes) ? '' : count($ecartes) . ' sac(s) écarté(s) : scellé absent de la base, code non conforme.';

        if (empty($nouveaux)) {
            $this->alerte($ecartes ? 'error' : 'info', $avisEcartes ?: 'Aucun nouveau sac disponible à ajouter.', $ecartes ? 6000 : 3000);

            return true;
        }

        if (count($sacs) + count($nouveaux) > self::PLAFOND_SELECTION) {
            $this->alerte('error', 'Un chargement ne peut pas dépasser ' . self::PLAFOND_SELECTION . ' sacs sélectionnés.');

            return false;
        }

        $this->enregistrer($sacs + $nouveaux);
        $this->alerte(
            $ecartes ? 'warning' : 'success',
            trim(count($nouveaux) . ' sac(s) ajouté(s) au chargement. ' . $avisEcartes),
            $ecartes ? 6000 : 3000
        );

        return true;
    }

    /**
     * Les sacs du détail ouvert dont le scellé manque en base et ne serait pas
     * recréé : code => true.
     */
    private function nonRecreables(?array $detail): array
    {
        if (empty($detail)) {
            return [];
        }

        return array_flip(app(SealedUsage::class)->absentsNonConformes(array_column($detail, 'code')));
    }

    private function retirerSi(callable $condition): void
    {
        $this->enregistrer(array_filter($this->sacs(), function ($fiche) use ($condition) {
            return ! $condition($fiche);
        }));
    }

    private function cleBrouillon(): string
    {
        return 'chargement_depuis_achats.' . auth()->id() . '.' . ($this->chargementId ?: 'nouveau');
    }

    private function brouillon(): array
    {
        $brouillon = session()->get($this->cleBrouillon(), []);

        return [
            'entete' => $brouillon['entete'] ?? [],
            'speculation' => $brouillon['speculation'] ?? null,
            'sacs' => $brouillon['sacs'] ?? [],
        ];
    }

    /** Les sacs du brouillon — seulement s'ils sont du produit affiché. */
    private function sacs(): array
    {
        $brouillon = $this->brouillon();

        return (string) $brouillon['speculation'] === (string) $this->speculationDuChargement()
            ? $brouillon['sacs']
            : [];
    }

    private function enregistrer(array $sacs): void
    {
        $entete = [];
        foreach (self::ENTETE as $champ) {
            $entete[$champ] = $this->{$champ};
        }

        session()->put($this->cleBrouillon(), [
            'entete' => $entete,
            'speculation' => $this->speculationDuChargement(),
            'sacs' => $sacs,
        ]);
    }

    private function alerte(string $type, string $message, int $duree = 3000): void
    {
        $this->alert($type, $message, [
            'position' => 'top-end',
            'timer' => $duree,
            'toast' => true,
            'text' => '',
            'width' => '400',
        ]);
    }
}
