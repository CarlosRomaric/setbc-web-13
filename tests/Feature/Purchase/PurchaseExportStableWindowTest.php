<?php

namespace Tests\Feature\Purchase;

use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use App\Services\Purchase\PurchaseExportService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use Tests\TestCase;

/**
 * ============================================================================
 *  L'EXTRACTION LIT-ELLE UN ENSEMBLE FIGÉ, OU UNE CIBLE MOUVANTE ?
 * ============================================================================
 *
 * ⚠️ **LE DÉFAUT QUE CE FICHIER GARDE NE PRODUIT AUCUNE ERREUR.** Le fichier
 * part, il s'ouvre, ses colonnes sont bonnes. Il contient simplement une ligne
 * DEUX FOIS. Personne ne s'en aperçoit avant de rapprocher des totaux.
 *
 * ----------------------------------------------------------------------------
 *  LE MÉCANISME, EN TROIS FAITS QUI SE COMBINENT
 * ----------------------------------------------------------------------------
 *
 * 1. « lazy() » ne parcourt pas un curseur ouvert : il enchaîne des requêtes
 *    indépendantes « OFFSET n LIMIT 500 » (voir le framework, BuildsQueries.php
 *    -> forPage()). Entre deux paquets, la base est libre de changer.
 *
 * 2. L'extraction trie par « created_at DESC ». Un achat qui vient d'être
 *    enregistré porte donc la date la plus récente : il s'insère EN TÊTE.
 *
 * 3. La borne de fin est « created_at <= <date> 23:59:59 ». Quand l'utilisateur
 *    demande une période qui va jusqu'à AUJOURD'HUI — le cas courant — les achats
 *    saisis pendant l'extraction tombent dans la sélection.
 *
 * Résultat : chaque achat enregistré pendant l'extraction décale tout l'ensemble
 * d'un rang. La ligne qui se trouvait au dernier rang d'un paquet glisse au
 * premier rang du suivant, et se retrouve écrite deux fois.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ CE QUE LE DÉPARTAGE PAR IDENTIFIANT NE RÈGLE PAS
 * ----------------------------------------------------------------------------
 *
 * PurchaseListService trie par « created_at DESC, id » et un commentaire de
 * PurchaseExportService en déduit que le parcours est sûr. C'est vrai à MOITIÉ :
 * le départage par identifiant règle les EX ÆQUO — deux achats de même horodatage
 * ne peuvent plus permuter d'une requête à l'autre. Il ne dit rien de l'ensemble
 * qui GRANDIT sous le curseur, qui est un tout autre problème.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI 600 ACHATS, ET PAS DIX
 * ----------------------------------------------------------------------------
 *
 * Le doublon naît au passage d'un paquet à l'autre. Avec des paquets de 500
 * (PurchaseExportService::TAILLE_PAQUET), il faut donc franchir ce seuil pour
 * que le défaut ait lieu d'être. 600 suffit : deux paquets, et le second est
 * court, ce qui termine le parcours.
 */
class PurchaseExportStableWindowTest extends TestCase
{
    use DatabaseTransactions;

    /** Assez d'achats pour franchir la frontière de paquet, pas un de plus. */
    private const LIGNES = 600;

    /**
     * L'instant où se déroule tout ce fichier.
     *
     * ⚠️ LE TEMPS EST FIGÉ, ET CE N'EST PAS UN CONFORT — C'EST CE QUI EMPÊCHE CE
     * TEST DE DEVENIR CAPRICIEUX.
     *
     * Le correctif borne la lecture à la minute en cours. Sans temps figé, un
     * passage qui tomberait à cheval sur un changement de minute verrait l'intrus
     * daté d'une minute et la borne calculée sur la suivante : le test échouerait
     * une fois sur quelques centaines, sans rien dire d'utile. Le dépôt connaît
     * déjà ce genre de test, et le prix qu'il coûte en confiance.
     */
    private const MAINTENANT = '2026-05-20 14:35:30';

    /** La période demandée s'arrête AUJOURD'HUI — le cas courant, et le seul risqué. */
    private const DEBUT = '2026-05-01';

    private const FIN = '2026-05-20';

    /** L'horodatage des achats déjà en base : la veille, donc bien avant le gel. */
    private const AVANT = '2026-05-19 10:00:00';

    /**
     * L'horodatage de l'achat concurrent.
     *
     * ⚠️ LES SECONDES SONT À ZÉRO, ET C'EST LA CLÉ DE TOUT CE TEST. Le parcours
     * réel de création (API\PurchaseController) écrit
     * « Carbon::now()->format('Ymd H:i') » : un achat synchronisé à 14:35:50 est
     * donc enregistré à 14:35:00. Une borne de gel posée à la SECONDE (14:35:30)
     * le laisserait repasser en dessous, et ne figerait rien du tout.
     */
    private const PENDANT = '2026-05-20 14:35:00';

    /** @var string[] */
    private array $fichiers = [];

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(self::MAINTENANT);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        foreach ($this->fichiers as $fichier) {
            @unlink($fichier);
        }

        parent::tearDown();
    }

    /**
     * ⚠️ LE TEST CENTRAL — VU ROUGE AVANT LE CORRECTIF.
     *
     * On simule très exactement ce que fait un délégué sur le terrain : il
     * enregistre un achat pendant que l'extraction tourne. L'insertion est
     * déclenchée par l'écoute des requêtes, juste après la lecture du PREMIER
     * paquet — c'est-à-dire au seul moment où elle peut décaler le second.
     *
     * Sans correctif, le fichier compte 601 lignes pour 600 achats, et l'une
     * d'elles est écrite deux fois.
     */
    public function test_un_achat_enregistre_pendant_l_extraction_ne_produit_pas_de_doublon(): void
    {
        [$service, $chemin] = $this->preparerExtraction();

        $this->enregistrerUnAchatPendantLaLectureDuPremierPaquet();

        $ecrites = $service->ecrireClasseur($chemin);

        $references = $this->referencesDuFichier($chemin);
        $doublons = $this->doublons($references);

        $this->assertSame(
            [],
            $doublons,
            sprintf(
                "Le fichier contient %d référence(s) en double (par exemple « %s »). Un achat "
                    . "enregistré pendant l'extraction a décalé la pagination, et une ligne a été "
                    . 'écrite deux fois.',
                count($doublons),
                $doublons[0] ?? '—'
            )
        );

        $this->assertSame(
            self::LIGNES,
            $ecrites,
            "L'extraction a écrit un nombre de lignes différent du nombre d'achats de la période."
        );
    }

    /**
     * Le corollaire : le fichier est une PHOTOGRAPHIE prise au lancement. Un achat
     * enregistré après ce moment-là n'y figure pas, même si sa date tombe dans la
     * période demandée.
     *
     * C'est une DÉCISION, et c'est la bonne : un fichier cohérent qui s'arrête à un
     * instant connu vaut mieux qu'un fichier contenant « à peu près » les achats du
     * jour, avec des doublons pour faire bonne mesure. Qui veut les achats du jour
     * relance l'extraction ; qui rapproche des totaux a besoin que le fichier se
     * tienne.
     *
     * ⚠️ CE TEST EST DOCUMENTAIRE, PAS PROTECTEUR DU DÉFAUT D'ORIGINE — et il faut
     * le savoir pour ne pas lui prêter une force qu'il n'a pas. Il passait DÉJÀ
     * avant le correctif : l'intrus se plaçant en tête, le premier paquet était
     * déjà lu quand il arrivait, et il n'était donc écrit nulle part. C'est le test
     * des doublons, au-dessus, qui attrape le défaut.
     *
     * Ce qu'il garde vraiment, c'est le SENS du fichier. Si quelqu'un passait un
     * jour le tri en ordre croissant — ce qui paraîtrait anodin — l'intrus
     * atterrirait en FIN de parcours et serait bel et bien écrit. Ce test le dirait.
     */
    public function test_un_achat_enregistre_pendant_l_extraction_ne_figure_pas_dans_le_fichier(): void
    {
        [$service, $chemin] = $this->preparerExtraction();

        $this->enregistrerUnAchatPendantLaLectureDuPremierPaquet();

        $service->ecrireClasseur($chemin);

        $this->assertNotContains(
            'INTRUS',
            $this->referencesDuFichier($chemin),
            "Un achat enregistré APRÈS le lancement de l'extraction s'est glissé dans le fichier : "
                . "l'ensemble lu n'est donc pas figé."
        );
    }

    /**
     * Le garde-fou du garde-fou : une période CLOSE doit rester intégralement
     * extraite.
     *
     * ⚠️ Le correctif borne la lecture à l'instant du lancement. Mal posé — une
     * borne sur la mauvaise colonne, ou un fuseau qui décale d'une heure — il
     * amputerait silencieusement la fin des extractions ordinaires. Ce test
     * vérifie qu'on n'a pas échangé un défaut discret contre un autre.
     */
    public function test_une_periode_close_est_extraite_en_entier(): void
    {
        [$service, $chemin] = $this->preparerExtraction();

        $ecrites = $service->ecrireClasseur($chemin);

        $this->assertSame(
            self::LIGNES,
            $ecrites,
            "Sans aucune écriture concurrente, l'extraction doit rendre exactement les achats "
                . 'de la période.'
        );
    }

    // ------------------------------------------------------------------------
    // LE DÉCOR
    // ------------------------------------------------------------------------

    /**
     * Monte le décor et rend le service prêt à écrire, ainsi que le chemin visé.
     *
     * L'utilisateur qui extrait est un CONSEIL : profil NATIONAL, donc aucun
     * cloisonnement ne vient réduire l'ensemble et masquer le décalage.
     *
     * @return array{0: PurchaseExportService, 1: string}
     */
    private function preparerExtraction(): array
    {
        $cacao = Speculation::factory()->cacao()->create();
        $campagne = Year::factory()->current()->forSpeculation($cacao)->create();

        $delegation = Delegation::factory()->create(['delegation_name' => 'NORD']);
        $coop = Agribusiness::factory()->forDelegation($delegation)->create();
        $delegue = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $coop->id,
        ]);

        $this->insererAchats($delegue, $campagne, self::LIGNES);

        $conseil = User::factory()->create(['type' => 'CONSEIL']);

        $chemin = tempnam(sys_get_temp_dir(), 'fenetre') . '.xlsx';
        $this->fichiers[] = $chemin;

        $service = new PurchaseExportService([
            'userId' => $conseil->id,
            'speculation_id' => $cacao->id,
            'start_date' => self::DEBUT,
            'end_date' => self::FIN,
        ]);

        return [$service, $chemin];
    }

    /**
     * Insère les achats de la période, en masse.
     *
     * ⚠️ ON N'APPELLE PAS LA FACTORY EN BOUCLE : elle crée un producteur par
     * achat, donc plusieurs insertions. On fabrique UNE ligne complète, puis on
     * duplique ses attributs — on hérite ainsi du schéma réel sans le recopier
     * ici, où il vieillirait mal. (Même procédé que PurchaseExportVolumeTest.)
     *
     * ⚠️ Tous ces achats partagent le même horodatage. C'est VOLONTAIRE : leur
     * ordre relatif est alors fixé par le départage sur l'identifiant, qui ne
     * bouge pas d'une requête à l'autre. Le seul mouvement possible dans ce test
     * est donc bien celui qu'on cherche à observer, et non un hasard de tri.
     */
    private function insererAchats(User $delegue, Year $campagne, int $nombre): void
    {
        $modele = Purchase::factory()
            ->byUser($delegue)
            ->forYear($campagne)
            ->create(['reference' => 'FEN-0', 'created_at' => self::AVANT]);

        $attributs = $modele->getAttributes();

        foreach (array_chunk(range(1, $nombre - 1), 500) as $paquet) {
            $lignes = [];

            foreach ($paquet as $i) {
                $ligne = $attributs;
                $ligne['id'] = (string) Str::uuid();
                $ligne['reference'] = 'FEN-' . $i;

                $lignes[] = $ligne;
            }

            DB::table('purchases')->insert($lignes);
        }
    }

    /**
     * Fait enregistrer un achat AU MILIEU de l'extraction, comme le ferait un
     * délégué sur le terrain.
     *
     * ⚠️ L'INSTANT EST TOUT. Insérer avant l'extraction ne prouverait rien —
     * l'achat ferait simplement partie de la sélection. Il faut insérer entre la
     * lecture du premier paquet et celle du second : c'est la seule fenêtre où
     * l'ensemble peut se décaler sous le curseur. On s'accroche donc à l'écoute
     * des requêtes, et on déclenche sur la première lecture paginée des achats.
     *
     * ⚠️ Le drapeau n'est pas une précaution de style : l'insertion déclenche
     * elle-même un événement de requête, et sans lui l'écoute se rappellerait
     * sans fin.
     *
     * L'intrus porte la date la PLUS RÉCENTE de la période : au tri décroissant,
     * il se place en tête et décale donc l'ensemble des lignes qui suivent.
     */
    private function enregistrerUnAchatPendantLaLectureDuPremierPaquet(): void
    {
        $dejaFait = false;

        DB::listen(function ($requete) use (&$dejaFait) {
            if ($dejaFait) {
                return;
            }

            $sql = strtolower($requete->sql);

            // La lecture d'un paquet : un SELECT paginé sur les achats. Les
            // chargements de relations, eux, visent d'autres tables.
            $estUnPaquetDAchats = strpos($sql, 'from `purchases`') !== false
                && (strpos($sql, 'limit') !== false || strpos($sql, 'fetch') !== false);

            if (! $estUnPaquetDAchats) {
                return;
            }

            $dejaFait = true;

            $modele = Purchase::query()->where('reference', 'FEN-0')->firstOrFail();

            $ligne = $modele->getAttributes();
            $ligne['id'] = (string) Str::uuid();
            $ligne['reference'] = 'INTRUS';
            $ligne['created_at'] = self::PENDANT;

            DB::table('purchases')->insert([$ligne]);
        });
    }

    // ------------------------------------------------------------------------
    // LA LECTURE DU FICHIER PRODUIT
    // ------------------------------------------------------------------------

    /**
     * Les références écrites dans le fichier, dans l'ordre.
     *
     * ⚠️ ON NE LIT QUE LA COLONNE A, ET CE N'EST PAS UNE OPTIMISATION GRATUITE.
     * Le LECTEUR de PhpSpreadsheet a le même défaut que l'ancien écrivain : il
     * reconstruit un classeur entier en mémoire, un objet par cellule. Relire
     * 600 lignes × 16 colonnes est déjà coûteux ; le filtre ramène la charge au
     * seizième, et la référence est la seule colonne dont ce test a besoin.
     *
     * @return string[]
     */
    private function referencesDuFichier(string $chemin): array
    {
        $filtre = new class implements IReadFilter
        {
            public function readCell($columnAddress, $row, $worksheetName = ''): bool
            {
                return $columnAddress === 'A';
            }
        };

        $lecteur = IOFactory::createReaderForFile($chemin);
        $lecteur->setReadFilter($filtre);

        $feuille = $lecteur->load($chemin)->getActiveSheet();

        $references = [];

        // La ligne 1 porte les en-têtes.
        for ($ligne = 2; $ligne <= $feuille->getHighestRow(); $ligne++) {
            $references[] = (string) $feuille->getCell('A' . $ligne)->getFormattedValue();
        }

        return $references;
    }

    /**
     * Les valeurs présentes plus d'une fois.
     *
     * @param string[] $valeurs
     *
     * @return string[]
     */
    private function doublons(array $valeurs): array
    {
        return array_values(array_unique(
            array_keys(array_filter(array_count_values($valeurs), fn ($n) => $n > 1))
        ));
    }
}
