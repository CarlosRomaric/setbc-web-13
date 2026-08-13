<?php

namespace Tests\Feature\Purchase;

use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use App\Services\Purchase\PurchaseExportService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * ============================================================================
 *  L'EXTRACTION DES ACHATS TIENT-ELLE LA VOLUMÉTRIE ?
 * ============================================================================
 *
 * La production compte plus de 54 000 achats, et ce nombre ne fera que croître.
 * L'ancienne écriture montait un classeur COMPLET en mémoire : chaque cellule y
 * était un objet, et la consommation suivait donc le nombre de lignes.
 *
 * Mesuré sur l'extraction des coopératives, avec la limite réelle du worker
 * (128 Mo, config/horizon.php) et SEPT colonnes par ligne :
 *
 *      1 000 -> 70 Mo    5 000 -> 110 Mo    7 000 -> 124 Mo    8 000 -> ✗ plantage
 *
 * Ce fichier-ci en compte SEIZE. Son plafond était donc plus bas encore, et seule
 * l'obligation de choisir une période le tenait à distance.
 *
 * ----------------------------------------------------------------------------
 *  CE QUE CE TEST GARDE, ET QUE LES AUTRES NE GARDENT PAS
 * ----------------------------------------------------------------------------
 *
 * StreamingXlsxWriterTest prouve déjà que **l'écrivain** a une empreinte
 * constante. Ce n'est pas suffisant : entre la base et lui, il y a la lecture par
 * paquets et la construction des lignes, qui accèdent à quatre relations par
 * achat. Un « get() » au lieu d'un « lazy() », ou une relation qui s'accumulerait,
 * ramènerait le plafond sans que l'écrivain n'y soit pour rien.
 *
 * On mesure donc le CHEMIN COMPLET : requête, lecture par paquets, construction
 * des lignes, écriture du fichier.
 */
class PurchaseExportVolumeTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Le nombre d'achats écrits.
     *
     * Volontairement modeste : ce test tourne à chaque exécution de la suite, et
     * ce qu'on cherche est une PENTE, pas un record. Si l'empreinte suivait le
     * volume, elle se verrait déjà ici — l'ancienne écriture consommait environ
     * 70 Mo dès 1 000 lignes à sept colonnes.
     */
    private const LIGNES = 3000;

    /**
     * Le volume du test de RELECTURE, bien plus modeste — et la raison est
     * savoureuse.
     *
     * ⚠️ **LE LECTEUR DE PhpSpreadsheet A LE MÊME PLAFOND QUE L'ANCIEN ÉCRIVAIN.**
     * Rouvrir le fichier de 3 000 lignes avec IOFactory::load() épuise les 128 Mo
     * du processus — constaté en écrivant ce fichier, sur la suite complète. Le
     * lecteur reconstruit lui aussi un classeur entier en mémoire, un objet par
     * cellule : exactement le défaut que cette réécriture a supprimé côté
     * écriture.
     *
     * On relit donc un fichier plus petit. Ce n'est pas une concession sur la
     * qualité de la vérification : la VALIDITÉ du format ne dépend pas du nombre
     * de lignes, et StreamingXlsxWriterTest l'éprouve déjà en détail. Ce qui
     * dépend du volume, c'est l'empreinte mémoire — et elle est mesurée au-dessus,
     * sur 3 000 lignes.
     */
    private const LIGNES_RELUES = 400;

    /** @var string[] */
    private array $fichiers = [];

    protected function tearDown(): void
    {
        foreach ($this->fichiers as $fichier) {
            @unlink($fichier);
        }

        parent::tearDown();
    }

    /**
     * Insère un grand nombre d'achats à partir d'un modèle.
     *
     * ⚠️ ON N'UTILISE PAS LA FACTORY EN BOUCLE. Elle crée un producteur — et donc
     * plusieurs insertions — par achat : trois mille appels rendraient ce test
     * insupportablement lent. On fabrique UNE ligne avec la factory, puis on
     * duplique ses attributs en insertions groupées. On hérite ainsi du schéma
     * réel sans avoir à le recopier ici, où il vieillirait mal.
     */
    private function insererAchats(User $delegue, Year $campagne, int $nombre): void
    {
        $modele = Purchase::factory()
            ->byUser($delegue)
            ->forYear($campagne)
            ->create(['reference' => 'VOL-MODELE', 'created_at' => '2026-05-05 10:00:00']);

        $attributs = $modele->getAttributes();

        foreach (array_chunk(range(1, $nombre - 1), 500) as $paquet) {
            $lignes = [];

            foreach ($paquet as $i) {
                $ligne = $attributs;
                $ligne['id'] = (string) Str::uuid();
                $ligne['reference'] = 'VOL-' . $i;

                $lignes[] = $ligne;
            }

            DB::table('purchases')->insert($lignes);
        }
    }

    /**
     * ⚠️ LE TEST QUI JUSTIFIE LA RÉÉCRITURE : L'EMPREINTE NE SUIT PAS LE VOLUME.
     *
     * On tolère 24 Mo pour le chemin complet — la lecture par paquets charge
     * légitimement cinq cents modèles et leurs relations à la fois, ce qui n'a
     * rien à voir avec un classeur qui grandit sans fin. L'ancienne écriture, elle,
     * dépassait déjà largement ce seuil à ce volume-là.
     *
     * Si ce test tombe, ce n'est jamais un détail : cela veut dire que l'export
     * est reparti pour mourir en production dès que la volumétrie montera.
     */
    public function test_l_empreinte_memoire_reste_modeste_sur_trois_mille_achats(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $campagne = Year::factory()->current()->forSpeculation($cacao)->create();

        $delegation = Delegation::factory()->create(['delegation_name' => 'NORD']);
        $coop = Agribusiness::factory()->forDelegation($delegation)->create();
        $delegue = User::factory()->create([
            'type' => 'delegue',
            'agribusiness_id' => $coop->id,
        ]);

        $this->insererAchats($delegue, $campagne, self::LIGNES);

        $conseil = User::factory()->create(['type' => 'CONSEIL']);

        $service = new PurchaseExportService([
            'userId' => $conseil->id,
            'speculation_id' => $cacao->id,
            'start_date' => '2026-05-01',
            'end_date' => '2026-05-31',
        ]);

        $chemin = tempnam(sys_get_temp_dir(), 'volume') . '.xlsx';
        $this->fichiers[] = $chemin;

        gc_collect_cycles();
        $avant = memory_get_usage(true);

        $ecrites = $service->ecrireClasseur($chemin);

        $consomme = (memory_get_usage(true) - $avant) / 1048576;

        $this->assertSame(self::LIGNES, $ecrites, "Toutes les lignes n'ont pas été écrites.");

        $this->assertLessThan(
            24,
            $consomme,
            sprintf(
                "Écrire %d achats a consommé %.1f Mo : l'empreinte suit de nouveau le "
                    . 'volume, le plafond mémoire est de retour.',
                self::LIGNES,
                $consomme
            )
        );
    }

    /**
     * Le fichier produit à ce volume reste un vrai classeur, lisible en entier.
     *
     * ⚠️ Un XLSX invalide ne s'ouvre pas « à moitié » : Excel refuse le fichier
     * ENTIER en annonçant seulement qu'il est corrompu. Compter les lignes après
     * relecture par un lecteur indépendant est donc la seule vérification qui
     * vaille — on ne se relit pas soi-même.
     */
    public function test_le_fichier_produit_reste_relisible_en_entier(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $campagne = Year::factory()->current()->forSpeculation($cacao)->create();

        $delegation = Delegation::factory()->create(['delegation_name' => 'NORD']);
        $coop = Agribusiness::factory()->forDelegation($delegation)->create();
        $delegue = User::factory()->create([
            'type' => 'delegue',
            'agribusiness_id' => $coop->id,
        ]);

        $this->insererAchats($delegue, $campagne, self::LIGNES_RELUES);

        $conseil = User::factory()->create(['type' => 'CONSEIL']);

        $chemin = tempnam(sys_get_temp_dir(), 'volume') . '.xlsx';
        $this->fichiers[] = $chemin;

        (new PurchaseExportService([
            'userId' => $conseil->id,
            'speculation_id' => $cacao->id,
            'start_date' => '2026-05-01',
            'end_date' => '2026-05-31',
        ]))->ecrireClasseur($chemin);

        $feuille = IOFactory::load($chemin)->getActiveSheet();

        // L'en-tête plus les données.
        $this->assertSame(self::LIGNES_RELUES + 1, $feuille->getHighestRow());
        $this->assertSame('Reférence', $feuille->getCell('A1')->getFormattedValue());
        $this->assertSame("Date d'echeance", $feuille->getCell('P1')->getFormattedValue());
    }
}
