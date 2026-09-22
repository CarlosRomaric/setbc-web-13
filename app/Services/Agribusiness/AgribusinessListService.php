<?php

namespace App\Services\Agribusiness;

use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\User;
use App\Services\Ccc\AgrementMiroir;
use App\Support\CampagnePeriode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * ============================================================================
 *  LA REQUÊTE DE LA LISTE DES COOPÉRATIVES
 * ============================================================================
 *
 * Cette classe répond à une seule question : **quelles coopératives cet
 * utilisateur a-t-il le droit de voir, et avec quelles valeurs ?** Elle rend un
 * « Builder » Eloquent, c'est-à-dire une requête PRÊTE mais PAS ENCORE EXÉCUTÉE :
 * c'est l'appelant qui décide de la paginer, de la trier ou de la parcourir.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI CETTE LOGIQUE N'EST PLUS DANS LE COMPOSANT LIVEWIRE
 * ----------------------------------------------------------------------------
 *
 * Elle vivait dans Http\Livewire\Agribusiness\AgribusinessTable, mêlée à
 * l'affichage — les colonnes, le HTML des cellules, les filtres de l'écran.
 * Trois inconvénients concrets, pas théoriques :
 *
 *  1. **On ne pouvait pas s'en servir ailleurs.** Les exports Excel des
 *     coopératives refont aujourd'hui leur propre requête, à la main, dans les
 *     jobs — d'où des écarts entre ce que l'écran montre et ce que le fichier
 *     contient. Avec une source de vérité unique, ce risque disparaît.
 *
 *  2. **On ne pouvait pas la tester sans Livewire.** Il fallait monter un
 *     composant, donc une session, donc un utilisateur connecté, pour vérifier
 *     une règle de cloisonnement. Voir AgribusinessListServiceTest : la même
 *     règle s'y vérifie en trois lignes.
 *
 *  3. **On ne voyait plus les règles métier.** Elles étaient noyées entre deux
 *     blocs de HTML.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ CETTE CLASSE NE LIT NI LA SESSION NI L'UTILISATEUR CONNECTÉ
 * ----------------------------------------------------------------------------
 *
 * Tout ce dont elle a besoin lui est REMIS à la construction. C'est délibéré, et
 * c'est la convention déjà suivie par StatsService dans ce dépôt : l'appelant
 * (le composant, un job, une commande) lit la session et l'authentification, le
 * service ne connaît que des valeurs.
 *
 * Ce que ça change, très concrètement : un job de queue n'a NI session NI
 * utilisateur connecté. Une classe qui appelle « session() » ou « auth() » y
 * renvoie silencieusement null et produit des résultats faux. Celle-ci ne peut
 * pas : sans valeurs, elle ne se construit pas.
 */
class AgribusinessListService
{
    /**
     * Le préfixe des références de coopérative.
     *
     * ⚠️ Il n'est PAS décoratif. La table « agribusinesses » héberge aussi les
     * ACHETEURS, listés par un autre écran (Buyer\BuyerTable) : c'est ce préfixe,
     * et lui seul, qui sépare les deux populations. Le retirer ferait apparaître
     * les acheteurs parmi les coopératives sans la moindre erreur visible.
     */
    public const PREFIXE_REFERENCE = 'SC';

    /** Les valeurs reconnues des filtres « Activité » et « Agrément ». */
    public const ACTIVE = 'active';

    public const INACTIVE = 'inactive';

    public const AGREEE = 'agreee';

    public const NON_AGREEE = 'non_agreee';

    /**
     * Plafond du nombre d'identifiants résolus en amont lors d'une recherche.
     *
     * SQL Server refuse au-delà de 2100 paramètres dans une requête. On reste très
     * en dessous : au-delà de 300 délégations correspondantes, le terme saisi est
     * de toute façon trop vague pour être utile.
     */
    private const PLAFOND_IDS_RECHERCHE = 300;

    /** L'utilisateur dont on calcule le périmètre. */
    private $user;

    /** La délégation « consultée », si l'application en impose une. */
    private $delegationId;

    /**
     * Les valeurs que la base calcule pour nous.
     *
     * ⚠️ PARTAGÉES AVEC L'EXPORT (AgribusinessExportService). C'est délibéré et
     * c'est même l'essentiel : tant que l'écran et le fichier passent par la même
     * classe, ils ne peuvent pas afficher deux chiffres différents pour la même
     * coopérative. Chacun refaisant sa propre requête, ils divergeaient.
     *
     * @var AgribusinessMetrics
     */
    private $metrics;

    /**
     * La campagne et la période d'ACTIVITÉ retenues, ou null.
     *
     * ⚠️ Facultative : sans elle, l'écran se comporte comme avant (campagne
     * déduite de la spéculation, aucune borne de date). C'est ce qui permet
     * d'ajouter ces filtres sans déplacer les chiffres des appelants qui ne les
     * proposent pas encore.
     *
     * @var CampagnePeriode|null
     */
    private $periode;

    /**
     * @param User                 $user          L'utilisateur dont on calcule le périmètre.
     * @param string|null          $delegationId  La délégation consultée (session « delegation_id »).
     * @param string|null          $speculationId La spéculation choisie (session « speculation_id »), ou « tout ».
     * @param mixed                $yearId        La campagne choisie (session « year_id »), 0 ou null si aucune.
     * @param CampagnePeriode|null $periode       La campagne ET la période d'activité de l'écran.
     */
    public function __construct(User $user, $delegationId = null, $speculationId = null, $yearId = null, ?CampagnePeriode $periode = null)
    {
        $this->user = $user;
        $this->delegationId = $delegationId;
        $this->periode = $periode;
        $this->metrics = new AgribusinessMetrics($speculationId, $yearId, $periode);
    }

    public function periode(): ?CampagnePeriode
    {
        return $this->periode;
    }

    /**
     * Le filtre « Agréée / Non agréée » est-il exploitable ?
     *
     * ⚠️ **UN MIROIR VIDE N'EST PAS « PERSONNE N'EST AGRÉÉ ».** C'est
     * « l'import des agréments n'a pas tourné pour cette campagne ». Sans cette
     * porte, une panne d'import ferait basculer d'un coup toutes les
     * coopératives du côté « non agréées » — et l'écran l'affirmerait sans le
     * moindre avertissement.
     *
     * L'écran s'en sert pour ne PAS proposer le filtre plutôt que pour proposer
     * une réponse fausse.
     */
    public function agrementConnu(): bool
    {
        $campagne = $this->periode ? $this->periode->campagneCcc() : null;

        return $campagne !== null && app(AgrementMiroir::class)->renseigne($campagne);
    }

    // ------------------------------------------------------------------------
    // LE POINT D'ENTRÉE
    // ------------------------------------------------------------------------

    /**
     * La requête de la liste : cloisonnée, puis filtrée.
     *
     * ⚠️ L'ORDRE DES DEUX ÉTAPES EST LA SÉCURITÉ DE CET ÉCRAN. Le cloisonnement
     * D'ABORD, les critères ensuite — et ces derniers toujours enfermés dans un
     * groupe (voir appliquerRecherche()).
     *
     * @param array $criteres Clés reconnues : « delegation_filter »,
     *                        « activity_status », « agrement_status », et les
     *                        quatre critères nommés « matricule », « nom »,
     *                        « sigle », « departement ». Une clé absente ou vide
     *                        ne restreint rien.
     *
     * ⚠️ « search » reste acceptée, mais plus aucun écran ne l'alimente : la case
     * de recherche générale a été remplacée par les critères nommés du panneau
     * (voir Agribusiness\AdvancedAgribusinessFilter). Elle est conservée parce
     * que l'export peut encore la porter dans un contexte déjà en file d'attente
     * au moment du déploiement.
     */
    public function query(array $criteres = []): Builder
    {
        $query = $this->requeteCloisonnee();

        $this->appliquerCriteres($query, $criteres);

        return $query;
    }

    /**
     * ============================================================================
     *  LE SOCLE COMMUN À L'ÉCRAN ET AU FICHIER — SANS LE CLOISONNEMENT
     * ============================================================================
     *
     * ⚠️ **CETTE REQUÊTE N'EST PAS CLOISONNÉE. NE JAMAIS L'EXÉCUTER TELLE
     * QUELLE.** Elle rend le préfixe « SC », les chiffres joints et le tri — pas
     * le « qui a le droit de voir quoi ». L'appelant DOIT poser son propre
     * périmètre avant de l'exécuter.
     *
     * Elle existe parce que **le périmètre de l'export n'est pas celui de
     * l'écran**, et que c'est délibéré (voir le tableau en tête
     * d'AgribusinessExportService : un profil coopérative voit toute sa
     * délégation à l'écran mais n'exporte que la sienne). Les CHIFFRES, eux,
     * doivent être rigoureusement les mêmes des deux côtés — d'où ce partage.
     *
     * Publique et nommée sans ambiguïté plutôt que recopiée dans l'export : deux
     * copies d'une requête d'agrégats finissent toujours par diverger, et c'est
     * exactement l'écart écran / fichier qu'on cherche à rendre impossible.
     */
    public function requeteCommune(): Builder
    {
        return $this->requeteDeBase();
    }

    /**
     * Les critères de l'écran — recherche, délégation, activité, agrément.
     *
     * ⚠️ Ils ne restreignent JAMAIS au-delà de ce que le cloisonnement autorise :
     * chacun s'ajoute en ET. Un « delegation_filter » forgé à la main par un
     * utilisateur borné à sa délégation ne peut donc que réduire sa liste, pas
     * l'élargir.
     */
    public function appliquerCriteres(Builder $query, array $criteres): void
    {
        $this->appliquerDelegationChoisie($query, $criteres['delegation_filter'] ?? null);
        $this->appliquerRecherche($query, $criteres['search'] ?? null);
        $this->appliquerCriteresNommes($query, $criteres);
        $this->appliquerActivite($query, $criteres['activity_status'] ?? null);
        $this->appliquerAgrement($query, $criteres['agrement_status'] ?? null);
        $this->appliquerAchatImpliqueParLaCampagne($query, $criteres);
    }

    /**
     * ============================================================================
     *  CHOISIR UNE CAMPAGNE, C'EST DEMANDER CEUX QUI Y ONT ACHETÉ
     * ============================================================================
     *
     * Quand l'utilisateur ajoute le critère « Campagne » et valide, la liste ne
     * montre plus que les coopératives ayant acheté sur cette campagne. Sans
     * cela, le critère ne changeait que les CHIFFRES des colonnes : la liste
     * gardait les mêmes lignes, la plupart à zéro, et il fallait ajouter un second
     * critère « Activité » pour obtenir ce que le premier laissait attendre.
     *
     * ⚠️ LE PRODUIT EST DÉJÀ DEDANS. Une campagne appartient à une spéculation,
     * et l'agrégat d'achats est borné à la campagne (voir
     * AgribusinessMetrics::bornerAuxAchats) : « a acheté sur cette campagne »
     * signifie donc bien « a acheté ce produit-là ».
     *
     * ----------------------------------------------------------------------------
     *  ⚠️ LE CRITÈRE « ACTIVITÉ » GAGNE TOUJOURS, MÊME VIDE
     * ----------------------------------------------------------------------------
     *
     * Dès que l'utilisateur a AJOUTÉ le critère « Activité », c'est lui qui
     * décide — y compris laissé sur « Toutes ». Deux raisons :
     *
     *  1. Sans cela, « Inactives » deviendrait inatteignable dès qu'une campagne
     *     est choisie : deux critères se contrediraient, et le plus discret
     *     gagnerait en silence.
     *  2. Cela laisse une porte de sortie. « Quelles coopératives étaient agréées
     *     sur la campagne passée ? » est une question légitime qui n'a rien à voir
     *     avec le fait d'avoir acheté : on ajoute « Activité », on le laisse sur
     *     « Toutes », et la liste redevient complète.
     *
     * C'est pourquoi on teste la PRÉSENCE DE LA CLÉ et non sa valeur : le panneau
     * n'émet « activity_status » que si le critère a été ajouté.
     *
     * ⚠️ MÊME RÈGLE POUR « year_id » : la clé n'existe que si le critère
     * « Campagne » a été ajouté. La campagne que l'écran applique PAR DÉFAUT vient
     * de la session et ne passe pas par là : ouvrir la page ne filtre donc rien,
     * conformément à ce que le Conseil attend de l'écran d'accueil.
     */
    private function appliquerAchatImpliqueParLaCampagne(Builder $query, array $criteres): void
    {
        if (! array_key_exists('year_id', $criteres)) {
            return;
        }

        if (array_key_exists('activity_status', $criteres)) {
            return;
        }

        $query->where('activite.purchased_weight', '>', 0);
    }

    /** Le filtre « Délégation régionale » de l'écran. */
    private function appliquerDelegationChoisie(Builder $query, $delegationId): void
    {
        if ($delegationId) {
            $query->where('agribusinesses.delegation_id', $delegationId);
        }
    }

    /**
     * ============================================================================
     *  ACTIVE / INACTIVE — UN FAIT, PAS UN STATUT DE COMPTE
     * ============================================================================
     *
     * ⚠️ **ON NE LIT PAS `agribusinesses.status`.** Cette colonne dit si le compte
     * est ouvert ou fermé — elle est écrite par la commande d'alignement sur les
     * agréments, ou à la main pour fraude (voir Cooperative\CooperativeNonAgreee).
     * Une coopérative au compte parfaitement ouvert qui n'a rien acheté de la
     * campagne n'est pas « active » au sens où le Conseil l'entend.
     *
     * La définition retenue est donc : **quantité achetée > 0 sur le périmètre
     * sélectionné**. Elle découle directement de la table dérivée des achats,
     * ce qui garantit que le filtre et la colonne affichée ne peuvent pas se
     * contredire.
     *
     * ⚠️ « inactive » doit attraper DEUX cas : la coopérative absente de la table
     * dérivée (aucun achat du tout) et celle qui y figure avec un poids nul. Ne
     * tester que le second laisserait passer l'immense majorité des inactives,
     * sans que rien ne le signale.
     */
    private function appliquerActivite(Builder $query, $statut): void
    {
        if ($statut === self::ACTIVE) {
            $query->where('activite.purchased_weight', '>', 0);

            return;
        }

        if ($statut === self::INACTIVE) {
            $query->where(function (Builder $q) {
                $q->whereNull('activite.purchased_weight')
                    ->orWhere('activite.purchased_weight', '<=', 0);
            });
        }
    }

    /**
     * Agréée / Non agréée, POUR LA CAMPAGNE CHOISIE.
     *
     * ⚠️ Sans campagne du Conseil connue, ou avec un miroir d'agréments vide, le
     * filtre ne restreint RIEN. Il vaut mieux une liste complète, que
     * l'utilisateur voit, qu'une liste amputée sur la foi d'un référentiel qui
     * n'a pas été importé. Voir agrementConnu().
     */
    private function appliquerAgrement(Builder $query, $statut): void
    {
        if (! in_array($statut, [self::AGREEE, self::NON_AGREEE], true) || ! $this->agrementConnu()) {
            return;
        }

        $campagne = $this->periode->campagneCcc();

        $existe = function ($q) use ($campagne) {
            $q->selectRaw('1')
                ->from('ccc_agrement_states')
                ->whereColumn('ccc_agrement_states.code_op', 'agribusinesses.reference')
                ->where('ccc_agrement_states.cam_code', '=', $campagne)
                ->whereNotNull('ccc_agrement_states.date_agrement');
        };

        $statut === self::AGREEE
            ? $query->whereExists($existe)
            : $query->whereNotExists($existe);
    }

    // ------------------------------------------------------------------------
    // 🔐 LE CLOISONNEMENT
    // ------------------------------------------------------------------------

    /**
     * 🔐 QUI A LE DROIT DE VOIR QUELLES COOPÉRATIVES.
     *
     * Trois cas, dans cet ordre :
     *
     *   1. Profil NATIONAL (Conseil, administrateur, développeur, agent Panelys)
     *      ET aucune délégation imposée : il voit tout, et peut restreindre
     *      lui-même avec le filtre « Délégation ». Voir voitToutesLesDelegations().
     *   2. Une délégation est déterminable : il ne voit qu'elle.
     *   3. Aucune délégation déterminable : il ne voit RIEN.
     *
     * ⚠️ Bien lire le cas 2 : il borne à une DÉLÉGATION, pas à une coopérative. Un
     * utilisateur de coopérative voit donc toutes les coopératives de sa
     * délégation, pas seulement la sienne. C'est le comportement d'origine,
     * conservé tel quel — le restreindre serait une décision métier, pas un effet
     * de bord de refactorisation.
     *
     * ⚠️ Le cas 3 FERME. Un cloisonnement qui échoue ne doit jamais s'ouvrir « par
     * défaut » : mieux vaut une liste vide, qu'on remarque, qu'une liste complète,
     * qu'on ne remarque pas.
     */
    private function requeteCloisonnee(): Builder
    {
        $query = $this->requeteDeBase();

        $this->appliquerCloisonnement($query);

        return $query;
    }

    /**
     * Le cloisonnement seul, posé sur N'IMPORTE QUELLE requête portant la table
     * « agribusinesses ».
     *
     * ⚠️ EXTRAIT DE requeteCloisonnee() POUR N'EXISTER QU'EN UN SEUL
     * EXEMPLAIRE. La liste des coopératives passe par la requête complète, avec
     * ses agrégats ; la liste déroulante des départements n'a besoin que d'une
     * colonne (voir departementsDisponibles()). Faire porter les agrégats à
     * cette seconde requête serait coûteux pour rien ; recopier la règle de
     * périmètre serait pire — c'est exactement ainsi qu'un écran finit par
     * proposer des choix qu'il n'a pas le droit de montrer.
     */
    public function appliquerCloisonnement(Builder $query): void
    {
        $delegationId = $this->delegationId;

        if ($this->voitToutesLesDelegations() && empty($delegationId)) {
            // ⚠️ Le filtre « Délégation régionale » n'est PLUS posé ici : il est
            // devenu un critère comme les autres (appliquerCriteres), pour que
            // l'export puisse le respecter tout en gardant SON propre
            // cloisonnement. Le déplacer ne l'affaiblit pas — un critère ne peut
            // que restreindre, jamais élargir.
            return;
        }

        if (empty($delegationId)) {
            // ⚠️ « optional() » n'est pas de la coquetterie : un compte sans
            // délégation rattachée provoquait ici un « property id on null », donc
            // une page blanche plutôt qu'un message.
            $delegationId = optional($this->user->delegation)->id;
        }

        if (empty($delegationId)) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where('agribusinesses.delegation_id', $delegationId);
    }

    /**
     * ============================================================================
     *  LES DÉPARTEMENTS À PROPOSER DANS LE FILTRE
     * ============================================================================
     *
     * Les valeurs RÉELLEMENT présentes dans « agribusinesses.departement », sur
     * le périmètre de l'utilisateur, triées alphabétiquement.
     *
     * ⚠️ ON NE LIT PAS LA TABLE « departements », ET C'EST DÉLIBÉRÉ. Le
     * référentiel et la colonne peuvent diverger : la colonne est du texte libre
     * côté base, alimentée par des chemins de saisie différents selon l'époque.
     * Construire la liste sur le référentiel aurait deux effets, tous deux
     * silencieux :
     *
     *   - un département du référentiel sans aucune coopérative serait proposé,
     *     et ne rendrait jamais rien — l'utilisateur conclurait à une panne ;
     *   - une coopérative dont le département ne figure pas au référentiel
     *     deviendrait INTROUVABLE, alors que le champ texte la trouvait.
     *
     * Partir des données garantit l'inverse : chaque option rend au moins une
     * ligne, et aucune coopérative ne sort du filtre.
     *
     * @return array<int, string>
     */
    public function departementsDisponibles(): array
    {
        $query = Agribusiness::query()
            // Même porte d'entrée que la liste : seules les coopératives
            // préfixées « SC » y figurent, donc seuls leurs départements
            // ont un sens ici.
            ->where('agribusinesses.reference', 'like', self::PREFIXE_REFERENCE . '%')
            ->whereNotNull('agribusinesses.departement')
            ->where('agribusinesses.departement', '<>', '');

        $this->appliquerCloisonnement($query);

        return $query->distinct()
            ->orderBy('agribusinesses.departement')
            ->pluck('agribusinesses.departement')
            ->all();
    }

    /**
     * ============================================================================
     *  LES PROFILS NATIONAUX — CEUX QUI VOIENT AU-DELÀ D'UNE DÉLÉGATION
     * ============================================================================
     *
     * ⚠️ **CONSEIL EST UN PROFIL NATIONAL, PAS RÉGIONAL.** C'est le Conseil du
     * Café-Cacao : son périmètre est le pays entier. Le profil borné à une seule
     * délégation, c'est DELEGATION.
     *
     * Les deux se ressemblent beaucoup — mêmes allures de profils de supervision,
     * et AgribusinessTable::columns() les traite d'ailleurs ENSEMBLE pour proposer
     * le lien « Consulter le tableau de bord ». Cette proximité rend la confusion
     * facile, et elle a déjà eu lieu : il ne faut PAS déduire de ce voisinage
     * qu'ils ont la même étendue.
     *
     * Le reste de l'application dit la même chose — voir
     * AgribusinessController, qui écrit à quatre reprises :
     *
     *     in_array($user->type, ['CONSEIL', 'DEVELOPER', 'PANELYS', 'ADMIN'])
     *
     * c'est-à-dire CONSEIL rangé avec les administrateurs, jamais avec DELEGATION.
     *
     * ----------------------------------------------------------------------------
     *  ⚠️ POURQUOI ON MÉLANGE ICI UN « type » ET DES RÔLES
     * ----------------------------------------------------------------------------
     *
     * Les trois premiers appels interrogent les RÔLES (table role_user), le
     * quatrième la COLONNE « type » de l'utilisateur. Ce sont deux mécanismes
     * distincts, et les mélanger n'est pas élégant.
     *
     * On le fait quand même parce que c'est ainsi que le profil CONSEIL est
     * identifié PARTOUT ailleurs dans l'application : par son « type ». Inventer
     * ici un rôle « CONSEIL » qui n'existe nulle part ailleurs donnerait un écran
     * qui se comporte différemment de tous les autres.
     */
    private function voitToutesLesDelegations(): bool
    {
        return $this->user->isAdmin()
            || $this->user->isDeveloper()
            || $this->user->isPanelysAgent()
            || $this->user->type === 'CONSEIL';
    }

    // ------------------------------------------------------------------------
    // LA REQUÊTE DE BASE ET SES VALEURS CALCULÉES
    // ------------------------------------------------------------------------

    /**
     * Les coopératives, plus les deux valeurs que la base calcule pour nous.
     *
     * ⚠️ ON NE PRÉCHARGE AUCUNE RELATION, ET C'EST VOULU. La version d'origine
     * faisait « with(['delegation', 'users']) » : « delegation » est remplacée par
     * une sous-requête, et « users » n'était lue par aucune colonne ni aucune vue
     * — on chargeait donc en mémoire tous les utilisateurs de chaque coopérative
     * affichée, pour rien.
     */
    private function requeteDeBase(): Builder
    {
        /**
         * L'agrément est une SOUS-REQUÊTE DE SELECT, pas une jointure : on
         * l'AFFICHE, on ne trie jamais dessus, et la base ne l'évalue donc que
         * pour les lignes de la page. Le FILTRE « Agréée / Non agréée », lui,
         * passe par un EXISTS distinct (voir appliquerAgrement) — un EXISTS
         * s'arrête à la première ligne trouvée là où ce COUNT les compte toutes.
         *
         * ⚠️ Elle vaut null quand la campagne du Conseil n'est pas connue : la
         * colonne est alors absente de la requête, et libelleAgrement() dit
         * « Non renseigné » plutôt que d'inventer une réponse.
         */
        $agrement = $this->metrics->agreementFlag();

        return Agribusiness::query()
            ->when($agrement, fn (Builder $q) => $q->addSelect(['agreed' => $agrement]))
            // ⚠️ Qualifié : la requête porte désormais des jointures, et une
            // colonne nue deviendrait ambiguë au premier ajout de colonne
            // homonyme dans une table dérivée.
            ->where('agribusinesses.reference', 'like', self::PREFIXE_REFERENCE . '%')
            ->select('agribusinesses.*')
            ->addSelect([
                'delegation_name' => $this->metrics->delegationName(),
            ])
            /**
             * ============================================================================
             *  LES CHIFFRES ARRIVENT PAR DEUX JOINTURES, PAS PAR QUATRE
             *  SOUS-REQUÊTES PAR LIGNE
             * ============================================================================
             *
             * ⚠️ **LEFT JOIN, ET SURTOUT PAS INNER JOIN.** Une coopérative sans
             * aucun achat sur le périmètre doit rester dans la liste — c'est
             * exactement ce que demande le filtre « Inactive », et c'est aussi ce
             * qui permet de trier « les plus gros acheteurs d'abord, les zéros
             * ensuite ». Un INNER JOIN les ferait disparaître sans erreur.
             *
             * ⚠️ D'où le COALESCE sur chaque colonne : l'absence de ligne jointe
             * donne NULL, et une cellule vide se confond avec une colonne oubliée.
             * On affiche 0, qui se lit.
             */
            ->leftJoinSub($this->metrics->achatsParCooperative(), 'activite', function ($jointure) {
                $jointure->on('activite.agribusiness_id', '=', 'agribusinesses.id');
            })
            ->leftJoinSub($this->metrics->chargementsParCooperative(), 'chargement', function ($jointure) {
                $jointure->on('chargement.agribusiness_id', '=', 'agribusinesses.id');
            })
            ->selectRaw('COALESCE(activite.purchased_weight, 0) AS purchased_weight')
            ->selectRaw('COALESCE(activite.active_farmers, 0) AS active_farmers')
            ->selectRaw('COALESCE(chargement.loaded_weight, 0) AS loaded_weight')
            /**
             * ============================================================================
             *  LE TRI PAR DÉFAUT : LA QUANTITÉ ACHETÉE, DÉCROISSANTE
             * ============================================================================
             *
             * C'est ce que demande le Conseil : la coopérative qui a le plus
             * acheté en tête, celles à zéro en fin de liste. Le COALESCE n'est pas
             * cosmétique — sans lui, les NULL du LEFT JOIN se placeraient en
             * PREMIER sur certaines bases et en dernier sur d'autres, et l'ordre
             * changerait en passant de MySQL (local) à SQL Server (production).
             *
             * ⚠️ UN ORDRE TOTAL EST OBLIGATOIRE, PAS COSMÉTIQUE. Sans le départage
             * par identifiant, deux coopératives à égalité — et il y en a
             * beaucoup, toutes celles à zéro — peuvent être renvoyées dans un
             * ordre qui CHANGE d'une requête à l'autre. Avec de la pagination
             * par-dessus, la même coopérative apparaît alors deux fois pendant
             * qu'une autre n'apparaît jamais.
             *
             * Ce tri est le tri PAR DÉFAUT. Quand l'utilisateur clique un en-tête,
             * c'est AgribusinessTable::applySorting() qui le retire et le repose
             * EN DERNIER. Lire cette méthode avant d'ajouter un orderBy() ici.
             */
            ->orderByRaw('COALESCE(activite.purchased_weight, 0) DESC')
            ->orderBy('agribusinesses.id');
    }

    /**
     * Les campagnes servant de référence à la quantité achetée : « tout » = toutes
     * les campagnes en cours, une campagne explicitement choisie prime, sinon le
     * Cacao en cours par défaut.
     *
     * Publique parce que c'est la règle qui décide QUELS ACHATS COMPTENT, et
     * qu'elle mérite d'être lisible — et vérifiable — sans dérouler une requête
     * SQL. Le calcul lui-même vit dans AgribusinessMetrics, partagé avec l'export
     * pour que l'écran et le fichier ne puissent pas diverger.
     *
     * @return string[]
     */
    public function campagnes(): array
    {
        return $this->metrics->campagnes();
    }

    // ------------------------------------------------------------------------
    // LES CRITÈRES
    // ------------------------------------------------------------------------

    /**
     * La recherche générale.
     *
     * ⚠️ **TOUT LE BLOC VIT DANS UN GROUPE** (« where(function … ) »). Sans lui, le
     * premier « orWhere » annule le cloisonnement posé plus haut — en SQL, AND lie
     * plus fort que OR — et la liste montre les coopératives des autres
     * délégations, sans la moindre erreur visible. AgribusinessTableTest et
     * AgribusinessListServiceTest gardent tous deux cette porte.
     *
     * ----------------------------------------------------------------------------
     *  POURQUOI « %terme% » EST CONSERVÉ ICI, ALORS QU'IL EST PROSCRIT AILLEURS
     * ----------------------------------------------------------------------------
     *
     * Farmer\FarmerTable impose la recherche par PRÉFIXE (« terme% ») : un joker en
     * tête interdit à la base d'utiliser un index, ce qui est rédhibitoire sur une
     * table de plus d'un million de producteurs.
     *
     * Cet écran n'est pas dans ce cas. Les coopératives se comptent en milliers, et
     * leurs noms sont longs et très préfixés — « COOPERATIVE AGRICOLE DE … » —, si
     * bien que chercher un mot au MILIEU du nom est l'usage normal. Passer en
     * préfixe casserait la recherche des utilisateurs pour un gain invisible à
     * cette volumétrie. C'est un arbitrage, pas un oubli.
     */
    /**
     * ============================================================================
     *  LES CRITÈRES NOMMÉS DU PANNEAU DE RECHERCHE
     * ============================================================================
     *
     * Le pendant, pour les coopératives, de ce que FarmerListService fait pour
     * les producteurs. Chaque critère ne vise QU'UNE colonne, celle que
     * l'utilisateur avait en tête — c'est plus rapide à exécuter qu'une case
     * unique qui tente le terme partout, et surtout plus prévisible pour celui
     * qui cherche.
     *
     * ⚠️ LA RECHERCHE PORTE SUR LE DÉBUT DE LA VALEUR (« terme% »), comme sur
     * l'écran des producteurs. Un « %terme% » interdirait l'usage des index. La
     * vue le dit à l'utilisateur, faute de quoi chercher « BOUA » pour trouver
     * « YEBOUA » ne rend rien et passe pour une panne.
     *
     * ⚠️ CHAQUE CRITÈRE EST POSÉ À PLAT, ET C'EST VOULU. Ce sont des « where »
     * successifs, donc un ET : ils se cumulent. Les enfermer dans un groupe
     * « orWhere », comme le fait appliquerRecherche(), transformerait quatre
     * critères précis en une recherche floue.
     */
    private function appliquerCriteresNommes(Builder $query, array $criteres): void
    {
        $champs = [
            'nom' => 'agribusinesses.name',
            'sigle' => 'agribusinesses.sigle',
            /**
             * ⚠️ LE DÉPARTEMENT DE LA COOPÉRATIVE — pas la délégation régionale,
             * qui est une autre notion présente sur le même écran et dispose de
             * son propre critère. Les intervertir donnerait des résultats faux
             * sans lever la moindre erreur.
             */
            'departement' => 'agribusinesses.departement',
        ];

        foreach ($champs as $critere => $colonne) {
            $valeur = $criteres[$critere] ?? null;

            if (! is_string($valeur) || trim($valeur) === '') {
                continue;
            }

            $query->where($colonne, 'like', trim($valeur) . '%');
        }

        $this->appliquerMatricule($query, $criteres['matricule'] ?? null);
    }

    /**
     * Le matricule, qui s'affiche « SC000123 ».
     *
     * ⚠️ L'UTILISATEUR TAPE INDIFFÉREMMENT « SC000123 » OU « 000123 ». On recolle
     * le préfixe dans le second cas — sans quoi une recherche par les seuls
     * chiffres, qui est la plus naturelle, ne rendrait jamais rien. C'est la même
     * règle que la recherche générale qu'il remplace ; la recopier ici sans la
     * reprendre aurait fait diverger les deux.
     */
    private function appliquerMatricule(Builder $query, $valeur): void
    {
        if (! is_string($valeur) || trim($valeur) === '') {
            return;
        }

        $valeur = trim($valeur);

        $reference = strpos($valeur, self::PREFIXE_REFERENCE) === 0
            ? $valeur
            : self::PREFIXE_REFERENCE . $valeur;

        $query->where('agribusinesses.reference', 'like', $reference . '%');
    }

    private function appliquerRecherche(Builder $query, $recherche): void
    {
        if (! $recherche) {
            return;
        }

        $contient = '%' . $recherche . '%';

        // La délégation est une entité LIÉE : ses identifiants sont résolus en une
        // requête indexée, puis filtrés par clé étrangère. Un « orWhereHas » ici
        // produirait une sous-requête corrélée réévaluée pour CHAQUE coopérative.
        $delegationIds = Delegation::where('delegation_name', 'like', $contient)
            ->limit(self::PLAFOND_IDS_RECHERCHE)
            ->pluck('id');

        $query->where(function (Builder $q) use ($recherche, $contient, $delegationIds) {
            /**
             * La référence s'affiche « SC000123 ». L'utilisateur tape indifféremment
             * la référence complète ou seulement les chiffres : on recolle le
             * préfixe dans le second cas. Recherche par PRÉFIXE dans les deux cas —
             * une référence se lit du début, et la colonne est indexée (unique).
             */
            $reference = strpos($recherche, self::PREFIXE_REFERENCE) === 0
                ? $recherche
                : self::PREFIXE_REFERENCE . $recherche;

            $q->where('agribusinesses.reference', 'like', $reference . '%')
                ->orWhere('agribusinesses.name', 'like', $contient)
                ->orWhere('agribusinesses.sigle', 'like', $contient)
                ->orWhere('agribusinesses.city', 'like', $contient)
                ->orWhere('agribusinesses.departement', 'like', $contient)
                ->orWhere('agribusinesses.address', 'like', $contient)
                ->orWhere('agribusinesses.sms_amount', 'like', $contient);

            // Le numéro est comparé sans séparateur : il est stocké ainsi, et
            // « 07 00 00 » ne trouverait jamais rien autrement.
            $telephone = str_replace(' ', '', $recherche);

            if ($telephone !== '') {
                $q->orWhere('agribusinesses.phone', 'like', $telephone . '%');
            }

            if ($delegationIds->isNotEmpty()) {
                $q->orWhereIn('agribusinesses.delegation_id', $delegationIds);
            }
        });
    }

    /**
     * ============================================================================
     *  ⚠️ IL N'Y A PLUS DE FILTRE SUR LA DATE DE CRÉATION — C'EST VOULU
     * ============================================================================
     *
     * Les deux bornes de date portaient sur `agribusinesses.created_at`,
     * c'est-à-dire sur l'ENREGISTREMENT de la coopérative dans SETBC. Elles
     * portent désormais sur son ACTIVITÉ, et elles ne sont plus posées ici : ce
     * sont les tables dérivées des achats et des chargements qui les appliquent
     * (voir AgribusinessMetrics), puisque ce sont elles qui savent quels achats
     * comptent.
     *
     * Les deux questions n'ont rien à voir. « Les coopératives créées entre le
     * 1er et le 15 septembre » ne dit rien de l'activité de la campagne : une
     * coopérative de 2019 qui achète tous les jours en était absente, une
     * coopérative créée le 2 septembre et qui n'a jamais acheté y figurait.
     * C'est la seconde que l'écran montrait, et la première que le Conseil
     * demande.
     *
     * ⚠️ Si quelqu'un a besoin de retrouver les coopératives par date de
     * création, il faut un filtre SÉPARÉ et nommé comme tel — pas réutiliser
     * celui-ci, sous peine de remettre deux sens sous un même libellé.
     */
}
