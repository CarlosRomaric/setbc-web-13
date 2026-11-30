<?php

namespace App\Services\Chargement;

use App\Models\Certification;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ============================================================================
 *  LES SACS QU'UNE COOPÉRATIVE PEUT ENCORE CHARGER
 * ============================================================================
 *
 * Répond à une seule question, pour l'écran « Constituer depuis les achats » ET
 * pour la validation : **quels sacs achetés peuvent encore partir dans un
 * chargement ?** Les deux lisent cette classe : un sac affiché disponible et un
 * sac accepté à la validation obéissent donc à la même règle.
 *
 * ----------------------------------------------------------------------------
 *  LA RÈGLE — CELLE DU SCAN, SANS RIEN Y AJOUTER
 * ----------------------------------------------------------------------------
 *
 * Reprise de PurchaseController::findByCode, qui décide aujourd'hui si un sac
 * scanné par le magasinier entre dans un chargement :
 *
 *   1. le code figure dans un achat (purchase_items.code non vide) ;
 *   2. l'achat a été saisi par un compte de la coopérative du gestionnaire
 *      (« Ce scellé n'appartient pas à votre périmètre d'achat ») ;
 *   3. la campagne de l'achat est du produit du chargement (« Le scellé
 *      n'appartient pas à la spéculation du chargement ») ;
 *   4. aucune ligne de chargement ne porte déjà ce scellé, QUEL QUE SOIT le
 *      statut du chargement (« Scellé déjà utilisé »).
 *
 * ⚠️ LA DISPONIBILITÉ SE LIT AU SAC, JAMAIS À L'ACHAT. Un achat reste
 * proposé tant qu'il lui reste un sac libre ; aucun statut n'est posé sur
 * l'achat. Son statut financier (purchases.status) n'entre pas en compte.
 *
 * ⚠️ LE LIEN SAC → CHARGEMENT PASSE PAR LE CODE DU SCELLÉ. chargement_items
 * porte un sealed_id, purchase_items un code : on rejoint par sealeds.code. La
 * table des scellés contient des codes en double (pas d'index unique) ; un sac
 * est donc indisponible dès qu'UNE de ses lignes de scellé est chargée.
 *
 * ⚠️ PAS DE CONTRÔLE DE MAGASIN NI DE RÉCEPTION DANS LA RÈGLE. Le scan ne les
 * exige pas, et le stock est tenu à la coopérative (achats − chargements, voir
 * StatsService::actualStockTons), pas au magasin. La réception
 * (verified_purchases) est proposée comme FILTRE, pas comme condition.
 *
 * ----------------------------------------------------------------------------
 *  SQL SERVER EN PRODUCTION
 * ----------------------------------------------------------------------------
 *
 * - Aucune sous-requête dans un agrégat (SQL Server le refuse) : la
 *   disponibilité est une clause WHERE NOT EXISTS, les agrégats portent sur
 *   les lignes déjà filtrées.
 * - purchases.certifications est un texte long : ni GROUP BY, ni « = », ni
 *   DISTINCT dessus sans conversion (voir certificationsDisponibles()).
 * - Les listes de codes partent par paquets de TAILLE_PAQUET : SQL Server
 *   refuse plus de 2100 paramètres par requête.
 */
class SacsChargeables
{
    /** Valeur du filtre de campagne : toutes les campagnes du produit. */
    public const TOUTES_CAMPAGNES = 'tout';

    /** Valeur du filtre magasin : achats qu'aucun magasin n'a réceptionnés. */
    public const NON_RECEPTIONNE = 'non_receptionne';

    /** Taille des paquets de codes (plafond SQL Server : 2100 paramètres). */
    public const TAILLE_PAQUET = 1000;

    /** Les états d'un sac, tels que l'écran les affiche. */
    public const DISPONIBLE = 'disponible';
    public const EN_COURS = 'en_cours';
    public const CHARGE = 'charge';

    private string $cooperativeId;

    private string $speculationId;

    /** null = toutes les campagnes du produit. */
    private ?string $campagneId;

    /** delegue, certification, date_debut, date_fin, reference, producteur, magasin. */
    private array $filtres;

    /** La certification du chargement : seuls ses achats sont proposés. null = toutes. */
    private ?Certification $certification = null;

    public function __construct(string $cooperativeId, string $speculationId, ?string $campagneId = null, array $filtres = [])
    {
        $this->cooperativeId = $cooperativeId;
        $this->speculationId = $speculationId;
        $this->campagneId = $campagneId ?: null;
        $this->filtres = $this->nettoyer($filtres);
    }

    /**
     * Ne propose que les achats de la certification du chargement : liste,
     * totaux, « tout sélectionner » et ajout au brouillon.
     *
     * ⚠️ PAS LA VALIDATION. etatDesCodes() lit le périmètre sans cette
     * restriction : un sac d'une autre certification y est refusé avec son
     * motif propre (ConstitutionDepuisAchats), pas comme « hors périmètre ».
     */
    public function pourLaCertification(?Certification $certification): self
    {
        $this->certification = $certification;

        return $this;
    }

    // ------------------------------------------------------------------------
    // LA LISTE DES ACHATS
    // ------------------------------------------------------------------------

    /**
     * Une page d'achats ayant au moins un sac disponible, filtres appliqués,
     * du plus récent au plus ancien.
     *
     * Chaque ligne : id, reference, date, certification, delegue_id, delegue,
     * producteur, sacs_total, sacs_disponibles, sacs_indisponibles,
     * poids_disponible (kg).
     */
    public function achats(int $parPage, int $page = 1): LengthAwarePaginator
    {
        $paginateur = $this->filtree()
            ->select(
                'p.id',
                'p.created_at',
                DB::raw('COUNT(DISTINCT pi.code) as sacs_disponibles'),
                DB::raw('SUM(pi.weight) as poids_disponible')
            )
            ->groupBy('p.id', 'p.created_at')
            ->orderByDesc('p.created_at')
            ->orderBy('p.id')
            ->paginate($parPage, ['*'], 'page', $page);

        $ids = collect($paginateur->items())->pluck('id')->all();

        // Les informations d'affichage, en deux requêtes pour toute la page :
        // la liste ne peut pas les grouper (certifications est un texte long).
        $achats = DB::table('purchases as p')
            ->leftJoin('users as u', 'u.id', '=', 'p.user_id')
            ->leftJoin('farmers as f', 'f.id', '=', 'p.farmer_id')
            ->whereIn('p.id', $ids)
            ->get([
                'p.id', 'p.reference', 'p.certifications', 'p.user_id',
                'u.firstname as delegue_prenom', 'u.lastname as delegue_nom',
                'f.identifier as producteur_identifiant', 'f.firstname as producteur_prenom', 'f.lastname as producteur_nom',
            ])
            ->keyBy('id');

        $totaux = DB::table('purchase_items')
            ->whereIn('purchase_id', $ids)
            ->whereNotNull('code')
            ->where('code', '<>', '')
            ->groupBy('purchase_id')
            ->select('purchase_id', DB::raw('COUNT(DISTINCT code) as total'))
            ->pluck('total', 'purchase_id');

        $paginateur->getCollection()->transform(function ($ligne) use ($achats, $totaux) {
            $achat = $achats->get($ligne->id);
            $disponibles = (int) $ligne->sacs_disponibles;
            $total = max($disponibles, (int) ($totaux[$ligne->id] ?? 0));

            return [
                'id' => $ligne->id,
                'reference' => optional($achat)->reference,
                'date' => $ligne->created_at ? Carbon::parse($ligne->created_at)->format('d/m/Y H:i') : '',
                'certification' => optional($achat)->certifications,
                'delegue_id' => optional($achat)->user_id,
                'delegue' => $achat ? trim($achat->delegue_prenom . ' ' . $achat->delegue_nom) : '',
                'producteur' => $achat
                    ? trim($achat->producteur_identifiant . ' — ' . $achat->producteur_prenom . ' ' . $achat->producteur_nom, ' —')
                    : '',
                'sacs_total' => $total,
                'sacs_disponibles' => $disponibles,
                'sacs_indisponibles' => $total - $disponibles,
                'poids_disponible' => round((float) $ligne->poids_disponible, 2),
            ];
        });

        return $paginateur;
    }

    /**
     * Ce que les filtres couvrent : nombre d'achats, de sacs disponibles et
     * poids théorique disponible (kg).
     */
    public function totaux(): array
    {
        $totaux = $this->filtree()
            ->selectRaw('COUNT(DISTINCT p.id) as achats, COUNT(DISTINCT pi.code) as sacs, SUM(pi.weight) as poids')
            ->first();

        return [
            'achats' => (int) optional($totaux)->achats,
            'sacs' => (int) optional($totaux)->sacs,
            'poids' => round((float) optional($totaux)->poids, 2),
        ];
    }

    // ------------------------------------------------------------------------
    // LES SACS À SÉLECTIONNER
    // ------------------------------------------------------------------------

    /**
     * Les sacs disponibles de TOUS les achats filtrés (« Sélectionner tous les
     * résultats filtrés »), ou null s'il y en a plus que $plafond.
     *
     * @return array<string, array>|null code => fiche (voir fiches())
     */
    public function sacsFiltres(int $plafond): ?array
    {
        if ($this->totaux()['sacs'] > $plafond) {
            return null;
        }

        return $this->fiches($this->filtree());
    }

    /**
     * Les achats filtrés et leurs sacs disponibles (« cocher tous les achats
     * filtrés ») : purchase_id => nombre de sacs disponibles.
     *
     * @return array<string, int>
     */
    public function achatsFiltres(): array
    {
        return $this->filtree()
            ->select('p.id', DB::raw('COUNT(DISTINCT pi.code) as sacs'))
            ->groupBy('p.id')
            ->pluck('sacs', 'id')
            ->mapWithKeys(function ($sacs, $id) {
                return [(string) $id => (int) $sacs];
            })
            ->all();
    }

    /**
     * Les sacs disponibles de PLUSIEURS achats (« Ajouter les achats cochés »).
     * Comme pour un seul achat, les filtres de la liste ne s'appliquent pas ;
     * le périmètre et la disponibilité, toujours.
     *
     * @return array<string, array> code => fiche
     */
    public function sacsDisponiblesDesAchats(array $purchaseIds): array
    {
        $fiches = [];

        foreach (array_chunk(array_values(array_unique(array_map('strval', $purchaseIds))), self::TAILLE_PAQUET) as $paquet) {
            $fiches += $this->fiches($this->disponibles()->whereIn('pi.purchase_id', $paquet));
        }

        return $fiches;
    }

    /**
     * Les sacs disponibles d'UN achat — tous (« Sélectionner l'achat complet »)
     * ou seulement ceux de $codes (sélection partielle).
     *
     * Les filtres de la liste ne s'appliquent pas : ils portent sur l'achat,
     * qui a déjà été choisi. Le périmètre et la disponibilité, eux, toujours.
     *
     * @return array<string, array> code => fiche
     */
    public function sacsDisponiblesDeLAchat(string $purchaseId, ?array $codes = null): array
    {
        $requete = $this->disponibles()->where('pi.purchase_id', $purchaseId);

        if ($codes !== null) {
            $codes = array_values(array_unique(array_map('strval', $codes)));

            if (empty($codes)) {
                return [];
            }

            $requete->whereIn('pi.code', array_slice($codes, 0, self::TAILLE_PAQUET));
        }

        return $this->fiches($requete);
    }

    /**
     * Le détail d'un achat : chacun de ses sacs, disponible ou non.
     *
     * Renvoie null si l'achat n'est pas dans le périmètre (autre coopérative,
     * autre produit) — l'écran ne doit alors rien en montrer.
     *
     * @return array|null liste de [code, poids, etat, chargement]
     */
    public function detailAchat(string $purchaseId): ?array
    {
        if (! $this->perimetre()->where('pi.purchase_id', $purchaseId)->exists()) {
            return null;
        }

        $sacs = [];

        foreach (DB::table('purchase_items')
            ->where('purchase_id', $purchaseId)
            ->whereNotNull('code')
            ->where('code', '<>', '')
            ->orderBy('code')
            ->get(['code', 'weight']) as $ligne) {
            $code = (string) $ligne->code;
            $sacs[$code] = ($sacs[$code] ?? 0) + (float) $ligne->weight;
        }

        $chargements = $this->chargementsDesCodes(array_keys($sacs));

        $detail = [];
        foreach ($sacs as $code => $poids) {
            $chargement = $chargements[$code] ?? null;

            $detail[] = [
                // (string) : PHP range en clé ENTIÈRE un code tout en chiffres
                // sans zéro initial (« 10242500001234 »).
                'code' => (string) $code,
                'poids' => round($poids, 2),
                'etat' => $chargement === null
                    ? self::DISPONIBLE
                    : ($chargement['statut'] === ConstitutionDepuisAchats::STATUT_VALIDE ? self::CHARGE : self::EN_COURS),
                'chargement' => $chargement['reference'] ?? null,
            ];
        }

        return $detail;
    }

    /**
     * L'état de chaque code, pour la VALIDATION : est-il dans le périmètre, dans
     * quel chargement se trouve-t-il déjà, et de quel(s) achat(s) vient-il ?
     *
     * « achats » : référence => certification de l'achat, relues en base. Un
     * demi-sac en a deux.
     *
     * @return array<string, array{perimetre: bool, charge: bool, chargement: ?string, poids: float, achats: array<string, ?string>}>
     */
    public function etatDesCodes(array $codes): array
    {
        $etat = [];

        foreach (array_chunk(array_values(array_unique(array_map('strval', $codes))), self::TAILLE_PAQUET) as $paquet) {
            $dansLePerimetre = array_flip(array_map('strval', $this->perimetre()
                ->whereIn('pi.code', $paquet)
                ->distinct()
                ->pluck('pi.code')
                ->all()));

            $chargements = $this->chargementsDesCodes($paquet);
            $poids = $this->poidsParCode($paquet);
            $achats = $this->achatsDesCodes($paquet);

            foreach ($paquet as $code) {
                $etat[$code] = [
                    'perimetre' => isset($dansLePerimetre[$code]),
                    'charge' => isset($chargements[$code]),
                    'chargement' => $chargements[$code]['reference'] ?? null,
                    'poids' => $poids[$code] ?? 0.0,
                    'achats' => $achats[$code] ?? [],
                ];
            }
        }

        return $etat;
    }

    // ------------------------------------------------------------------------
    // LES OPTIONS DES FILTRES
    // ------------------------------------------------------------------------

    /** Les délégués qui ont encore des sacs à charger sur la campagne filtrée. */
    public function deleguesDisponibles(): Collection
    {
        return User::query()
            ->whereIn('id', $this->disponiblesDeLaCampagne()->select('p.user_id')->distinct())
            ->orderBy('lastname')
            ->orderBy('firstname')
            ->get(['id', 'firstname', 'lastname']);
    }

    /**
     * Les certifications portées par les achats qui ont encore des sacs à
     * charger, telles que le mobile les a écrites (texte libre).
     *
     * ⚠️ SQL Server refuse DISTINCT sur une colonne texte long : on la convertit.
     */
    public function certificationsDisponibles(): array
    {
        $colonne = DB::connection()->getDriverName() === 'sqlsrv'
            ? DB::raw('CAST(p.certifications AS NVARCHAR(255)) as certification')
            : DB::raw('p.certifications as certification');

        return $this->disponiblesDeLaCampagne()
            ->whereNotNull('p.certifications')
            ->select($colonne)
            ->distinct()
            ->pluck('certification')
            ->map(function ($valeur) {
                return trim((string) $valeur);
            })
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * La certification d'un achat correspond-elle à celle du chargement ?
     *
     * L'achat porte un texte libre écrit par le mobile, le chargement une ligne
     * de la table certifications (nom + code). Aucune clé ne les relie, mais le
     * mobile écrit le NOM de la certification en majuscules (« RAINFOREST »,
     * « CACAO TRAÇABLE », relevé en production le 30/11/2026) : la comparaison
     * par nom, sans casse, est fiable. Le code (« BIO 301 ») rattrape les
     * anciennes saisies.
     *
     * Sert à l'écran (avertissement) ET à la validation, qui REFUSE un
     * chargement dont un achat ne correspond pas (recette TC04). Un achat sans
     * certification ne correspond à rien. Le scan, lui, ne compare pas.
     */
    public static function certificationCorrespond(?string $valeurAchat, ?string $nom, ?string $code): bool
    {
        $normaliser = function ($valeur) {
            return preg_replace('/\s+/', ' ', mb_strtoupper(trim((string) $valeur)));
        };

        $achat = $normaliser($valeurAchat);

        if ($achat === '') {
            return false;
        }

        if ($achat === $normaliser($nom)) {
            return true;
        }

        $code = $normaliser($code);

        return $code !== '' && in_array($code, explode(' ', $achat), true);
    }

    // ------------------------------------------------------------------------
    // LES REQUÊTES DE BASE
    // ------------------------------------------------------------------------

    /**
     * Les lignes de sacs des achats de la coopérative, pour ce produit.
     * Règles 1 à 3 de l'en-tête.
     */
    private function perimetre(): Builder
    {
        return DB::table('purchase_items as pi')
            ->join('purchases as p', 'p.id', '=', 'pi.purchase_id')
            ->join('users as u', 'u.id', '=', 'p.user_id')
            ->join('years as y', 'y.id', '=', 'p.year_id')
            ->where('u.agribusiness_id', $this->cooperativeId)
            ->where('y.speculation_id', $this->speculationId)
            ->whereNotNull('pi.code')
            ->where('pi.code', '<>', '');
    }

    /** Le périmètre, moins les sacs déjà présents dans un chargement (règle 4). */
    private function disponibles(): Builder
    {
        $requete = $this->perimetre()->whereNotExists(function ($charge) {
            $charge->select(DB::raw(1))
                ->from('chargement_items as ci')
                ->join('sealeds as s', 's.id', '=', 'ci.sealed_id')
                ->whereColumn('s.code', 'pi.code');
        });

        $this->restreindreALaCertification($requete);

        return $requete;
    }

    /**
     * certificationCorrespond(), traduite en SQL : le nom de la certification,
     * ou son code comme mot isolé (« BIO 301 » pour le code 301).
     *
     * - Sans casse : par la collation (French_CI_AS en production, *_ci sous
     *   MySQL), pas par UPPER(), que SQL Server refuse sur un texte long.
     * - Espaces de bord ignorés : SQL Server tient compte des espaces finaux
     *   dans un LIKE.
     * - LIKE et non « = » : SQL Server refuse l'égalité sur un texte long.
     *   Jokers échappés : un nom ne doit pas devenir un motif.
     */
    private function restreindreALaCertification(Builder $requete): void
    {
        if ($this->certification === null) {
            return;
        }

        $colonne = DB::connection()->getDriverName() === 'sqlsrv'
            ? 'LTRIM(RTRIM(p.certifications))'
            : 'TRIM(p.certifications)';
        $semblable = "{$colonne} LIKE ? ESCAPE '!'";

        $nom = $this->echapperLike(trim((string) $this->certification->name));
        $code = $this->echapperLike(trim((string) $this->certification->code));

        $requete->where(function ($sous) use ($semblable, $nom, $code) {
            $sous->whereRaw($semblable, [$nom]);

            if ($code !== '') {
                $sous->orWhereRaw($semblable, [$code])
                    ->orWhereRaw($semblable, [$code . ' %'])
                    ->orWhereRaw($semblable, ['% ' . $code])
                    ->orWhereRaw($semblable, ['% ' . $code . ' %']);
            }
        });
    }

    /** Échappe les jokers de LIKE (« [ » est un joker sous SQL Server). */
    private function echapperLike(string $valeur): string
    {
        return str_replace(['!', '%', '_', '['], ['!!', '!%', '!_', '!['], $valeur);
    }

    private function disponiblesDeLaCampagne(): Builder
    {
        $requete = $this->disponibles();

        if ($this->campagneId !== null) {
            $requete->where('p.year_id', $this->campagneId);
        }

        return $requete;
    }

    /** Les sacs disponibles, filtres de l'écran appliqués. Tous se combinent (ET). */
    private function filtree(): Builder
    {
        $requete = $this->disponiblesDeLaCampagne();
        $filtres = $this->filtres;

        if (isset($filtres['delegue'])) {
            $requete->where('p.user_id', $filtres['delegue']);
        }

        if (isset($filtres['certification'])) {
            // LIKE sans joker plutôt que « = » : SQL Server refuse l'égalité
            // sur une colonne texte long.
            $requete->where('p.certifications', 'like', $filtres['certification']);
        }

        if (isset($filtres['date_debut'])) {
            $requete->whereDate('p.created_at', '>=', $filtres['date_debut']);
        }

        if (isset($filtres['date_fin'])) {
            $requete->whereDate('p.created_at', '<=', $filtres['date_fin']);
        }

        if (isset($filtres['reference'])) {
            $terme = '%' . $filtres['reference'] . '%';
            $requete->where(function ($sous) use ($terme) {
                $sous->where('p.reference', 'like', $terme)
                    ->orWhere('p.setbc_reference', 'like', $terme);
            });
        }

        if (isset($filtres['producteur'])) {
            $terme = '%' . $filtres['producteur'] . '%';
            $requete->whereExists(function ($producteur) use ($terme) {
                $producteur->select(DB::raw(1))
                    ->from('farmers as f')
                    ->whereColumn('f.id', 'p.farmer_id')
                    ->where(function ($sous) use ($terme) {
                        $sous->where('f.identifier', 'like', $terme)
                            ->orWhere('f.lastname', 'like', $terme)
                            ->orWhere('f.firstname', 'like', $terme);
                    });
            });
        }

        if (isset($filtres['magasin'])) {
            $magasin = $filtres['magasin'];
            $reception = function ($vp) use ($magasin) {
                $vp->select(DB::raw(1))
                    ->from('verified_purchases as vp')
                    ->whereColumn('vp.purchase_id', 'p.id');

                if ($magasin !== self::NON_RECEPTIONNE) {
                    $vp->where('vp.storage_id', $magasin);
                }
            };

            $magasin === self::NON_RECEPTIONNE
                ? $requete->whereNotExists($reception)
                : $requete->whereExists($reception);
        }

        return $requete;
    }

    // ------------------------------------------------------------------------
    // LES OUTILS
    // ------------------------------------------------------------------------

    /**
     * Une fiche par code, prête à entrer dans le brouillon du chargement :
     * code, achat, reference, delegue, delegue_nom, certification, poids.
     *
     * ⚠️ LE POIDS EST CELUI DU SAC, PAS DE LA LIGNE D'ACHAT. Un même code peut
     * figurer dans deux achats (demi-sacs) : son poids est la somme de ses
     * lignes, comme le renvoie ChargementController::refresh au magasinier.
     */
    private function fiches(Builder $requete): array
    {
        $lignes = $requete
            ->select(
                'pi.code',
                'pi.purchase_id',
                'p.reference',
                'p.user_id',
                'p.certifications',
                'u.firstname',
                'u.lastname'
            )
            ->orderBy('pi.code')
            ->get();

        $codes = array_values(array_unique(array_map('strval', $lignes->pluck('code')->all())));

        $poids = [];
        foreach (array_chunk($codes, self::TAILLE_PAQUET) as $paquet) {
            $poids += $this->poidsParCode($paquet);
        }

        $fiches = [];
        foreach ($lignes as $ligne) {
            $code = (string) $ligne->code;

            if (isset($fiches[$code])) {
                continue;
            }

            $fiches[$code] = [
                'code' => $code,
                'achat' => $ligne->purchase_id,
                'reference' => $ligne->reference,
                'delegue' => $ligne->user_id,
                'delegue_nom' => trim($ligne->firstname . ' ' . $ligne->lastname),
                'certification' => $ligne->certifications,
                'poids' => $poids[$code] ?? 0.0,
            ];
        }

        return $fiches;
    }

    /** Poids total (kg) de chaque code, toutes lignes d'achat confondues. */
    private function poidsParCode(array $codes): array
    {
        if (empty($codes)) {
            return [];
        }

        return DB::table('purchase_items')
            ->whereIn('code', $codes)
            ->groupBy('code')
            ->select('code', DB::raw('SUM(weight) as poids'))
            ->get()
            ->mapWithKeys(function ($ligne) {
                return [(string) $ligne->code => round((float) $ligne->poids, 2)];
            })
            ->all();
    }

    /**
     * Les achats du périmètre qui portent chacun de ces codes, avec leur
     * certification (texte libre du mobile).
     *
     * ⚠️ Pas de DISTINCT : purchases.certifications est un texte long, que
     * SQL Server refuse de dédoublonner sans conversion. On dédoublonne en PHP.
     *
     * @return array<string, array<string, ?string>> code => [référence => certification]
     */
    private function achatsDesCodes(array $codes): array
    {
        if (empty($codes)) {
            return [];
        }

        $achats = [];

        foreach ($this->perimetre()->whereIn('pi.code', $codes)->get(['pi.code', 'p.reference', 'p.certifications']) as $ligne) {
            $achats[(string) $ligne->code][(string) $ligne->reference] = $ligne->certifications !== null
                ? trim((string) $ligne->certifications)
                : null;
        }

        return $achats;
    }

    /**
     * Le chargement qui porte déjà chacun de ces codes, s'il y en a un.
     *
     * LEFT JOIN sur chargements : une ligne de chargement orpheline (chargement
     * supprimé sans cascade) bloque quand même le sac, comme au scan.
     *
     * @return array<string, array{reference: ?string, statut: ?string}>
     */
    private function chargementsDesCodes(array $codes): array
    {
        $chargements = [];

        foreach (array_chunk($codes, self::TAILLE_PAQUET) as $paquet) {
            $lignes = DB::table('chargement_items as ci')
                ->join('sealeds as s', 's.id', '=', 'ci.sealed_id')
                ->leftJoin('chargements as c', 'c.id', '=', 'ci.chargement_id')
                ->whereIn('s.code', $paquet)
                ->get(['s.code', 'c.reference', 'c.status']);

            foreach ($lignes as $ligne) {
                $chargements[(string) $ligne->code] = [
                    'reference' => $ligne->reference,
                    'statut' => $ligne->status,
                ];
            }
        }

        return $chargements;
    }

    /** Retire les filtres vides ; ignore une date mal formée plutôt que d'échouer en SQL. */
    private function nettoyer(array $filtres): array
    {
        $propres = [];

        foreach ($filtres as $cle => $valeur) {
            $valeur = is_string($valeur) ? trim($valeur) : $valeur;

            if ($valeur === null || $valeur === '') {
                continue;
            }

            if (in_array($cle, ['date_debut', 'date_fin'], true) && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $valeur)) {
                continue;
            }

            $propres[$cle] = (string) $valeur;
        }

        return $propres;
    }
}
