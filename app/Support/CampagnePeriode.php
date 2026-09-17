<?php

namespace App\Support;

use App\Models\Year;
use Illuminate\Support\Carbon;

/**
 * ============================================================================
 *  « QUELLE CAMPAGNE, ET QUELLE PÉRIODE DEDANS ? »
 * ============================================================================
 *
 * Trois écrans du back-office du Conseil posent désormais la MÊME question —
 * Producteurs, Coopératives, Délégations régionales — et leurs extractions la
 * reposent une seconde fois, dans un job de queue. Cinq copies d'une règle de
 * dates finissent toujours par diverger, et c'est celle qu'on oublie de mettre
 * à jour qui ment : un fichier qui ne contient pas ce que l'écran montrait.
 *
 * Cette classe est donc la seule définition. Elle ne rend pas de lignes : elle
 * rend des BORNES, que l'appelant pose sur la colonne de son choix.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ ELLE NE LIT NI LA SESSION NI L'UTILISATEUR CONNECTÉ
 * ----------------------------------------------------------------------------
 *
 * Tout lui est REMIS. C'est la convention déjà suivie par StatsService et
 * AgribusinessListService dans ce dépôt, et ce n'est pas une préférence
 * d'écriture : un job de queue n'a NI session NI utilisateur connecté, si bien
 * qu'un « session('year_id') » y renvoie silencieusement null et calcule faux,
 * sans lever la moindre erreur. C'est exactement le défaut qu'avait l'export des
 * coopératives, qui retombait toujours sur le Cacao.
 *
 * ============================================================================
 *  LE POINT DÉLICAT : LES ACHATS ANTIDATÉS PAR L'HORLOGE DES TERMINAUX
 * ============================================================================
 *
 * Un achat est rattaché à sa campagne par `purchases.year_id`, posé à
 * l'insertion depuis la campagne active CÔTÉ SERVEUR. Cette colonne est fiable.
 *
 * Sa DATE, elle, ne l'est pas toujours. À la synchronisation hors ligne
 * (API\PurchaseController), `created_at` vient de l'horloge du TPE, sans
 * aucune borne. Or les V2s perdent l'heure au redémarrage et repartent d'une
 * date d'usine : mesuré en production le 2026-09-15, 68 achats (27,6 T) de la
 * campagne en cours portaient des dates de 2023 ou 2024.
 *
 * Conséquence si on filtrait naïvement sur `created_at` : ces achats seraient
 * INVISIBLES dans toute période de la campagne, et le total d'un écran filtré
 * ne retomberait jamais sur le total non filtré.
 *
 * ----------------------------------------------------------------------------
 *  LA RÈGLE RETENUE : ON RAMÈNE LA DATE DANS LA FENÊTRE DE LA CAMPAGNE
 * ----------------------------------------------------------------------------
 *
 * La date retenue pour juger de l'activité est :
 *
 *      date_effective = MIN(MAX(created_at, début_campagne), fin_campagne)
 *
 * Un achat antidaté compte donc au PREMIER jour de la campagne, un achat
 * postdaté au DERNIER. Il n'en disparaît aucun, et aucun ne change de campagne.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ POURQUOI ON N'ÉCRIT PAS CE « MIN(MAX(…)) » DANS LE SQL
 * ----------------------------------------------------------------------------
 *
 * Parce qu'une colonne enveloppée dans une fonction n'est plus indexable : la
 * base devrait calculer l'expression pour CHACUNE des 305 000 lignes d'une
 * campagne avant de pouvoir filtrer. Sur l'écran Producteurs, adossé à une table
 * de plus d'un million de lignes, c'est rédhibitoire.
 *
 * On s'en passe, et sans rien approximer : le bornage est une fonction
 * MONOTONE, donc « date_effective ∈ [d, f] » se réécrit exactement en un
 * intervalle sur `created_at` lui-même. Pour une période [d, f] incluse dans la
 * campagne [S, E] :
 *
 *      created_at < S  ->  date_effective = S,  retenu si et seulement si d <= S
 *      created_at > E  ->  date_effective = E,  retenu si et seulement si f >= E
 *      sinon           ->  date_effective = created_at
 *
 * d'où les DEUX bornes réellement envoyées à la base :
 *
 *      borne basse = (d <= S) ? AUCUNE : d
 *      borne haute = (f >= E) ? AUCUNE : f
 *
 * « AUCUNE » veut dire : pas de condition du tout de ce côté-là. Le filtre reste
 * une simple comparaison de plage sur une colonne indexée
 * (purchases_year_created_at_index), et le résultat est IDENTIQUE à celui du
 * bornage explicite. CampagnePeriodeTest fige cette équivalence.
 *
 * ⚠️ COROLLAIRE, ET C'EST VOULU : quand la période demandée couvre toute la
 * campagne, il ne reste AUCUNE condition de date. Le total filtré retombe alors
 * exactement sur le total de la campagne — ce qui est précisément ce qu'on veut
 * qu'un utilisateur puisse vérifier.
 */
final class CampagnePeriode
{
    /** La campagne de référence, ou null si aucune n'a pu être déterminée. */
    private ?Year $campagne;

    /** Les bornes de la campagne (Y-m-d), telles qu'écrites dans `years`. */
    private ?string $debutCampagne;

    private ?string $finCampagne;

    /** Ce que l'utilisateur a demandé, déjà ramené dans la campagne. */
    private ?string $debut;

    private ?string $fin;

    /**
     * ============================================================================
     *  ⚠️ UNE DEMANDE DE FILTRE NE DOIT JAMAIS SE TRADUIRE PAR « AUCUN FILTRE »
     * ============================================================================
     *
     * 🐞 Constaté en QA sur la liste des producteurs : une période du 01/01/2024
     * au 01/06/2024 rendait les 116 lignes de la campagne, dont des activités de
     * juillet 2024. Le filtre n'était pas mal appliqué — il avait DISPARU.
     *
     * Deux situations y menaient, et toutes deux en silence :
     *
     *  1. **La période ne croise pas la campagne.** Le recadrage tirait les deux
     *     dates jusqu'au bord de la campagne, où la règle des bornes les
     *     éliminait l'une après l'autre.
     *
     *  2. **La campagne a ses dates à l'envers** — c'est le cas de « Campagne
     *     intermédiaire 2023 - 2024 », qui porte un début au 2024-04-01 pour une
     *     fin au 2023-09-30, en QA comme en local. Les quatre règles de recadrage
     *     se contredisent alors et collent les deux dates sur une même valeur,
     *     que les bornes éliminent toutes les deux.
     *
     * Montrer PLUS que ce qui est demandé est le pire des comportements
     * possibles : rien à l'écran ne dit que la demande a été ignorée, et les
     * chiffres lus sont ceux d'un autre périmètre.
     *
     * D'où les deux drapeaux ci-dessous, et leur traitement distinct — voir le
     * constructeur et normaliser() pour le détail de chacun.
     */
    private bool $campagneIncoherente = false;

    private bool $sansIntersection = false;

    private function __construct(?Year $campagne, ?string $debut, ?string $fin)
    {
        $this->campagne = $campagne;
        $this->debutCampagne = $campagne ? self::jour($campagne->year_start_at) : null;
        $this->finCampagne = $campagne ? self::jour($campagne->year_end_at) : null;

        /**
         * ⚠️ UNE CAMPAGNE DONT LA FIN PRÉCÈDE LE DÉBUT N'A PAS DE FENÊTRE.
         *
         * On ne s'en sert alors NI pour recadrer la saisie, NI pour rattraper les
         * achats antidatés : les deux calculs supposent un intervalle, et il n'y
         * en a pas.
         *
         * Les dates de l'utilisateur s'appliquent donc telles quelles. C'est
         * volontairement plus permissif que de rendre une liste vide : la
         * campagne reste posée par « year_id », le périmètre reste donc juste, et
         * l'utilisateur obtient exactement la fenêtre qu'il a demandée. Refuser
         * de répondre parce qu'une AUTRE donnée est incohérente ne l'aiderait en
         * rien.
         */
        if ($this->debutCampagne !== null
            && $this->finCampagne !== null
            && $this->debutCampagne > $this->finCampagne) {
            $this->campagneIncoherente = true;
            $this->debutCampagne = null;
            $this->finCampagne = null;
        }

        [$this->debut, $this->fin] = $this->normaliser($debut, $fin);
    }

    // ------------------------------------------------------------------------
    // CONSTRUCTION
    // ------------------------------------------------------------------------

    /**
     * @param Year|string|null $campagne La campagne, son identifiant, ou null.
     * @param string|null      $debut    Borne basse saisie (Y-m-d).
     * @param string|null      $fin      Borne haute saisie (Y-m-d).
     */
    public static function pour($campagne, ?string $debut = null, ?string $fin = null): self
    {
        return new self(self::resoudreCampagne($campagne), $debut, $fin);
    }

    /**
     * ============================================================================
     *  UNE PÉRIODE SANS CAMPAGNE — « TOUTES LES CAMPAGNES », MAIS AVEC DES DATES
     * ============================================================================
     *
     * 🐞 Jusqu'ici, choisir « Toutes les campagnes » ET une période jetait les
     * deux dates en silence : l'écran rendait tout l'historique. C'est pourtant
     * le réflexe naturel de qui cherche sur une année sans savoir à quelle
     * campagne elle appartient.
     *
     * ⚠️ ON NE PEUT PAS PASSER PAR pour(null, …) : resoudreCampagne() traite
     * null comme « aucun choix » et retombe sur la campagne en cours du Cacao.
     * C'est le bon repli pour un écran qui s'ouvre, et exactement le mauvais ici,
     * où l'absence de campagne est un CHOIX de l'utilisateur.
     *
     * Sans campagne, il n'y a ni recadrage ni rattrapage des achats antidatés :
     * les deux supposent une fenêtre de référence. Les dates s'appliquent donc
     * telles quelles sur created_at, ce qui est précisément ce qui est demandé.
     */
    public static function sansCampagne(?string $debut = null, ?string $fin = null): self
    {
        return new self(null, $debut, $fin);
    }

    /**
     * La campagne demandée, ou — à défaut — la campagne principale du Cacao en
     * cours.
     *
     * ⚠️ Le « === 0 » et la chaîne « 0 » sont volontaires : la session du site
     * porte parfois 0 pour dire « aucune campagne choisie », valeur qu'un simple
     * test de nullité laisserait passer comme un identifiant. Le code d'origine
     * (GetSelectedYear, AgribusinessMetrics) fait déjà ce test ; on le reprend
     * plutôt que de laisser une variante de plus s'installer.
     *
     * @param Year|string|null $campagne
     */
    private static function resoudreCampagne($campagne): ?Year
    {
        if ($campagne instanceof Year) {
            return $campagne;
        }

        if ($campagne === null || $campagne === 0 || $campagne === '0' || $campagne === '') {
            return self::campagneParDefaut();
        }

        // Une campagne explicitement demandée mais introuvable ne doit PAS
        // retomber en silence sur la campagne en cours : l'écran afficherait
        // alors des chiffres qui ne correspondent pas au libellé choisi.
        return Year::find($campagne);
    }

    /**
     * La campagne en cours du Cacao, comme partout ailleurs dans le back-office
     * (voir Actions\GetSelectedYear et AgribusinessMetrics::campagnes()).
     *
     * On ne se sert PAS de Year::enCours() ici. Cette portée substitue la
     * campagne PRÉCÉDENTE aux utilisateurs des coopératives fermées faute
     * d'agrément (voir Support\CampagneVisible) : c'est le bon comportement pour
     * eux, mais cette classe sert des écrans du Conseil, où « la campagne en
     * cours » doit rester la vraie. La campagne reste de toute façon choisie
     * explicitement par l'utilisateur dans l'immense majorité des cas.
     */
    private static function campagneParDefaut(): ?Year
    {
        return Year::query()
            ->where('state', 1)
            ->whereHas('speculation', fn ($q) => $q->where('speculation_name', '=', 'Cacao'))
            ->orderByDesc('year_start_at')
            ->first();
    }

    // ------------------------------------------------------------------------
    // CE QUE L'ÉCRAN AFFICHE
    // ------------------------------------------------------------------------

    public function campagne(): ?Year
    {
        return $this->campagne;
    }

    /** L'identifiant de la campagne, pour un « where year_id = ? ». */
    public function campagneId(): ?string
    {
        return $this->campagne ? (string) $this->campagne->id : null;
    }

    /**
     * L'identifiant de campagne du Conseil (`cam_code` du miroir d'agréments).
     *
     * ⚠️ `years.ccc_id` vaut 25 pour la campagne 2025-2026, quand le Conseil
     * écrit 2025 dans `ccc_agrement_states.cam_code` : la correspondance est
     * `cam_code = 2000 + ccc_id`, et non l'inverse. Voir la campagne 2026-2027
     * (`ccc_id` 26 / `CAM_CODE` 2026), vérifiée en production.
     */
    public function campagneCcc(): ?int
    {
        $cccId = $this->campagne ? $this->campagne->ccc_id : null;

        return is_null($cccId) ? null : 2000 + (int) $cccId;
    }

    /** Le premier jour de la campagne (Y-m-d), pour le « min » du sélecteur. */
    public function debutCampagne(): ?string
    {
        return $this->debutCampagne;
    }

    /** Le dernier jour de la campagne (Y-m-d), pour le « max » du sélecteur. */
    public function finCampagne(): ?string
    {
        return $this->finCampagne;
    }

    /** La borne basse retenue, après recadrage dans la campagne (Y-m-d). */
    public function debut(): ?string
    {
        return $this->debut;
    }

    /** La borne haute retenue, après recadrage dans la campagne (Y-m-d). */
    public function fin(): ?string
    {
        return $this->fin;
    }

    /** L'utilisateur a-t-il restreint la période à moins que la campagne ? */
    public function estRestreinte(): bool
    {
        // ⚠️ Le cas « aucune intersection » restreint AU MAXIMUM — à rien du
        // tout. L'oublier ici ferait dire à l'écran qu'aucun filtre n'est posé
        // alors qu'il n'affiche aucune ligne.
        return $this->sansIntersection
            || $this->borneBasse() !== null
            || $this->borneHaute() !== null;
    }

    /**
     * La période demandée ne rencontre pas la campagne : aucune ligne ne peut
     * exister. L'écran s'en sert pour EXPLIQUER une liste vide, qui sans cela
     * passerait pour une panne.
     */
    public function estSansIntersection(): bool
    {
        return $this->sansIntersection;
    }

    /**
     * La campagne porte des dates incohérentes (fin avant début). Ses bornes ont
     * été écartées : les dates de l'utilisateur s'appliquent telles quelles, et
     * les achats antidatés ne sont pas rattrapés, faute de fenêtre où les ramener.
     */
    public function campagneEstIncoherente(): bool
    {
        return $this->campagneIncoherente;
    }

    // ------------------------------------------------------------------------
    // CE QU'ON ENVOIE À LA BASE
    // ------------------------------------------------------------------------

    /**
     * ============================================================================
     *  ⚠️ LE « T » ENTRE LA DATE ET L'HEURE N'EST PAS UNE COQUETTERIE
     * ============================================================================
     *
     * 🐞 Panne constatée en QA, invisible en local :
     *
     *     SQLSTATE[22007] … La conversion d'un type de données nvarchar en type
     *     de données datetime a créé une valeur hors limites.
     *
     * Les bornes partent en paramètre nvarchar, et SQL Server les convertit avec
     * la LANGUE de la session. Pour une colonne « datetime », la forme
     * « AAAA-MM-JJ hh:mm:ss » — avec une espace — est interprétée selon le
     * DATEFORMAT courant. Le serveur de QA étant en français, donc en jj/mm/aaaa,
     * « 2025-01-02 00:00:00 » est lu comme le JOUR 2025 du mois 01 : un jour qui
     * n'existe pas, d'où « valeur hors limites ».
     *
     * La forme ISO 8601 avec « T » est la seule, avec « AAAAMMJJ », que SQL
     * Server lit INDÉPENDAMMENT de la langue et du DATEFORMAT.
     *
     * ⚠️ Le défaut ne se voit pas en local : MySQL accepte les deux formes et
     * n'a pas de notion de DATEFORMAT. Un test vert ici ne prouve donc RIEN sur
     * le comportement en QA et en production — il prouve seulement que le « T »
     * ne casse pas MySQL, ce qui reste utile à figer.
     *
     * ⚠️ D'autres endroits du code concatènent encore « ' 00:00:00' » de la même
     * façon (CooperativeFarmersController, plusieurs commandes d'export). Ils
     * portent le même défaut latent ; ils n'ont pas été touchés ici pour ne pas
     * mélanger un correctif de panne avec une reprise de fond.
     */

    /**
     * La borne basse à poser sur la colonne de date, ou null pour n'en poser
     * aucune. Voir l'en-tête de classe : « aucune » n'est pas un oubli, c'est ce
     * qui fait entrer les achats antidatés dans le premier jour de la campagne.
     */
    public function borneBasse(): ?string
    {
        if ($this->debut === null) {
            return null;
        }

        if ($this->debutCampagne !== null && $this->debut <= $this->debutCampagne) {
            return null;
        }

        return $this->debut . 'T00:00:00';
    }

    /** Symétrique de borneBasse() : voir l'en-tête de classe. */
    public function borneHaute(): ?string
    {
        if ($this->fin === null) {
            return null;
        }

        if ($this->finCampagne !== null && $this->fin >= $this->finCampagne) {
            return null;
        }

        return $this->fin . 'T23:59:59';
    }

    /**
     * Pose les bornes de période sur une colonne de date.
     *
     * ⚠️ CETTE MÉTHODE NE POSE PAS LA CAMPAGNE. L'appelant doit filtrer
     * lui-même sur `year_id` : c'est lui qui sait si la colonne est
     * `purchases.year_id`, `chargements.year_id`, ou une autre — et sans ce
     * filtre, le recadrage décrit en tête de classe n'aurait aucun sens.
     *
     * @param \Illuminate\Database\Query\Builder|\Illuminate\Database\Eloquent\Builder $query
     * @param string $colonne Le nom qualifié de la colonne (« purchases.created_at »).
     */
    public function appliquerA($query, string $colonne)
    {
        /**
         * ⚠️ « 1 = 0 » PLUTÔT QU'UNE DATE IMPOSSIBLE.
         *
         * C'est la seule écriture qui rende zéro ligne de façon identique sur
         * MySQL et sur SQL Server sans dépendre d'un format de date — et c'est
         * précisément un format de date qui a déjà fait tomber cet écran en QA
         * (voir le commentaire du « T » plus bas).
         */
        if ($this->sansIntersection) {
            return $query->whereRaw('1 = 0');
        }

        if ($basse = $this->borneBasse()) {
            $query->where($colonne, '>=', $basse);
        }

        if ($haute = $this->borneHaute()) {
            $query->where($colonne, '<=', $haute);
        }

        return $query;
    }

    // ------------------------------------------------------------------------
    // LE RECADRAGE DE LA SAISIE
    // ------------------------------------------------------------------------

    /**
     * Ramène les deux dates saisies dans la campagne, et les remet dans l'ordre.
     *
     * ⚠️ CE RECADRAGE EST FAIT CÔTÉ SERVEUR, ET PAS SEULEMENT DANS LE
     * NAVIGATEUR. Les attributs « min » et « max » d'un champ date sont un
     * confort de saisie : une requête Livewire se forge à la main, et ce qui
     * garde une règle, c'est toujours le serveur.
     *
     * Une date hors campagne n'est pas refusée mais RAMENÉE à la borne la plus
     * proche. Refuser obligerait l'utilisateur qui change de campagne à ressaisir
     * ses deux dates avant de voir quoi que ce soit ; ramener lui montre
     * immédiatement la campagne entière, ce qu'il cherchait presque toujours.
     *
     * @return array{0: string|null, 1: string|null}
     */
    private function normaliser(?string $debut, ?string $fin): array
    {
        $debut = self::jour($debut);
        $fin = self::jour($fin);

        // Deux dates à l'envers : on les remet dans l'ordre plutôt que de vider
        // la liste sans explication.
        if ($debut !== null && $fin !== null && $debut > $fin) {
            [$debut, $fin] = [$fin, $debut];
        }

        /**
         * ⚠️ AUCUNE INTERSECTION AVEC LA CAMPAGNE : LA RÉPONSE EST « RIEN ».
         *
         * Ce contrôle passe AVANT le recadrage, et c'est tout son objet : une
         * fois les dates ramenées sur le bord de la campagne, plus rien ne
         * distingue « l'utilisateur a demandé cette borne » de « on l'y a tirée ».
         *
         * La démonstration en tête de classe le pose déjà : la date effective
         * d'un achat vit toujours dans [S, E]. Une fenêtre demandée qui ne
         * rencontre pas [S, E] ne peut donc contenir aucun achat, et la seule
         * réponse honnête est une liste vide.
         */
        if ($this->debutCampagne !== null && $fin !== null && $fin < $this->debutCampagne) {
            $this->sansIntersection = true;
        }

        if ($this->finCampagne !== null && $debut !== null && $debut > $this->finCampagne) {
            $this->sansIntersection = true;
        }

        if ($this->debutCampagne !== null) {
            if ($debut !== null && $debut < $this->debutCampagne) {
                $debut = $this->debutCampagne;
            }

            if ($fin !== null && $fin < $this->debutCampagne) {
                $fin = $this->debutCampagne;
            }
        }

        if ($this->finCampagne !== null) {
            if ($fin !== null && $fin > $this->finCampagne) {
                $fin = $this->finCampagne;
            }

            if ($debut !== null && $debut > $this->finCampagne) {
                $debut = $this->finCampagne;
            }
        }

        return [$debut, $fin];
    }

    /**
     * Une date au format Y-m-d, ou null si la valeur n'en est pas une.
     *
     * ⚠️ `years.year_start_at` est une COLONNE TEXTE, pas une date. Elle contient
     * « 2025-09-01 » en production, mais aussi « 2024-10-01 » avec une heure,
     * et les fabriques de test y mettent parfois une année seule — que Carbon
     * lirait comme une heure. CurrentCampaign fait déjà ce contrôle ; on le
     * reprend plutôt que de laisser une variante s'installer.
     */
    private static function jour($valeur): ?string
    {
        if ($valeur instanceof Carbon || $valeur instanceof \DateTimeInterface) {
            return $valeur->format('Y-m-d');
        }

        if (! is_string($valeur) || ! preg_match('/^\d{4}-\d{2}-\d{2}/', $valeur)) {
            return null;
        }

        return substr($valeur, 0, 10);
    }

    // ------------------------------------------------------------------------
    // LA LISTE PROPOSÉE À L'ÉCRAN
    // ------------------------------------------------------------------------

    /**
     * Les campagnes sélectionnables, de la plus récente à la plus ancienne.
     *
     * ⚠️ Les campagnes CLOSES en font partie, et c'est tout l'objet de la
     * demande : le Conseil consulte l'activité d'une campagne passée. On ne
     * passe donc PAS par Year::enCours().
     *
     * Le libellé porte la spéculation, parce que deux campagnes homonymes
     * coexistent en base — « Campagne principale 2025-2026 » existe pour le
     * Cacao ET pour le Café, et rien ne les distinguerait dans une liste
     * déroulante.
     *
     * @return array<string, string> [id => libellé]
     */
    public static function options(): array
    {
        return Year::query()
            ->with('speculation:id,speculation_name')
            ->orderByDesc('year_start_at')
            ->get(['id', 'name', 'year_start_at', 'speculation_id'])
            ->mapWithKeys(function (Year $year) {
                $speculation = optional($year->speculation)->speculation_name;

                return [
                    (string) $year->id => $speculation ? $year->name . ' — ' . $speculation : $year->name,
                ];
            })
            ->all();
    }
}
