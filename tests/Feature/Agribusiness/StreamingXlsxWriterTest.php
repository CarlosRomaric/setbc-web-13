<?php

namespace Tests\Feature\Agribusiness;

use App\Exports\StreamingXlsxWriter;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE CLASSEUR ÉCRIT À LA MAIN EST-IL UN VRAI FICHIER EXCEL ?
 * ============================================================================
 *
 * StreamingXlsxWriter fabrique le .xlsx lui-même, en écrivant le XML que
 * contient l'archive. C'est ce qui permet une empreinte mémoire constante — mais
 * cela veut aussi dire que **plus personne ne valide le format à notre place**.
 *
 * ----------------------------------------------------------------------------
 *  D'OÙ LA MÉTHODE DE VÉRIFICATION : ON RELIT AVEC UNE AUTRE BIBLIOTHÈQUE
 * ----------------------------------------------------------------------------
 *
 * Chaque test écrit un fichier, puis le rouvre avec **PhpSpreadsheet** — un
 * lecteur indépendant, celui-là même qu'utilisait l'ancien export. S'il parvient
 * à le lire et y retrouve les bonnes valeurs, c'est que le fichier est
 * conforme : on ne se relit pas soi-même.
 *
 * Un XLSX invalide ne s'ouvre pas « à moitié ». Excel refuse le fichier ENTIER,
 * en annonçant seulement qu'il est corrompu. C'est pourquoi les cas tordus — une
 * esperluette dans un nom, un caractère de contrôle, plus de 26 colonnes — sont
 * testés explicitement : chacun est un moyen de produire un fichier que
 * personne ne pourra ouvrir.
 */
class StreamingXlsxWriterTest extends TestCase
{
    /** @var string[] */
    private array $fichiers = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (! class_exists(\ZipArchive::class)) {
            $this->markTestSkipped(
                "L'extension PHP « zip » est absente : activez « extension=zip » dans le php.ini du CLI."
            );
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->fichiers as $fichier) {
            @unlink($fichier);
        }

        parent::tearDown();
    }

    /** Un chemin temporaire, nettoyé à la fin du test. */
    private function chemin(): string
    {
        $chemin = tempnam(sys_get_temp_dir(), 'test') . '.xlsx';
        $this->fichiers[] = $chemin;

        return $chemin;
    }

    /** Le contenu du fichier, relu par PhpSpreadsheet. */
    private function relire(string $chemin): array
    {
        return IOFactory::load($chemin)->getActiveSheet()->toArray();
    }

    /**
     * Le cas nominal : le fichier s'ouvre, et les valeurs y sont.
     *
     * Si ce test tombe, il ne s'agit jamais d'un détail : cela veut dire que les
     * utilisateurs reçoivent un fichier qu'Excel refuse d'ouvrir.
     */
    public function test_le_fichier_produit_est_relisible_et_contient_les_valeurs(): void
    {
        $chemin = $this->chemin();

        $classeur = new StreamingXlsxWriter('Coopératives');
        $classeur->ecrireEntetes(['Identifiant', 'Nom', 'Qté']);
        $classeur->ecrireLigne(['SC000001', 'COOPERATIVE DU NORD', '1 500']);
        $classeur->ecrireLigne(['SC000002', 'COOPERATIVE DU SUD', '2 000']);
        $classeur->fermer($chemin);

        $this->assertSame([
            ['Identifiant', 'Nom', 'Qté'],
            ['SC000001', 'COOPERATIVE DU NORD', '1 500'],
            ['SC000002', 'COOPERATIVE DU SUD', '2 000'],
        ], $this->relire($chemin));
    }

    /**
     * ⚠️ UNE COLONNE DEMANDÉE EN NOMBRE EST UN NOMBRE — ET SEULEMENT ELLE.
     *
     * Sur une cellule texte, la SOMME d'Excel répond 0 : c'est ce qui rendait
     * la colonne des poids inutilisable dans l'export d'un chargement. On
     * vérifie trois choses avec le lecteur indépendant :
     *   - « 60.00 » (une colonne décimale lue en base) sort en nombre 60 ;
     *   - une valeur non numérique dans cette colonne reste du texte, sans
     *     corrompre le fichier ;
     *   - les autres colonnes restent du texte : le comportement par défaut
     *     des exports existants ne bouge pas.
     */
    public function test_seules_les_colonnes_demandees_sortent_en_nombre(): void
    {
        $chemin = $this->chemin();

        $classeur = new StreamingXlsxWriter();
        $classeur->ecrireEntetes(['Poids', 'Code']);
        $classeur->ecrireLigne(['60.00', '0724000000001'], null, [0]);
        $classeur->ecrireLigne(['', '0724000000002'], null, [0]);
        $classeur->fermer($chemin);

        $feuille = IOFactory::load($chemin)->getActiveSheet();

        $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC, $feuille->getCell('A2')->getDataType());
        $this->assertEquals(60, $feuille->getCell('A2')->getValue());

        // Le code du scellé n'a pas été demandé en nombre : il garde ses zéros.
        // (PhpSpreadsheet relit nos cellules texte comme « inlineStr », pas
        // « s » : on vérifie donc qu'elle n'est PAS numérique, et sa valeur.)
        $this->assertNotSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC, $feuille->getCell('B2')->getDataType());
        $this->assertSame('0724000000001', (string) $feuille->getCell('B2')->getValue());

        // Une valeur vide dans la colonne numérique reste une cellule texte.
        $this->assertNotSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC, $feuille->getCell('A3')->getDataType());
    }

    /**
     * ⚠️ L'EN-TÊTE EST EN GRAS — C'EST UNE EXIGENCE EXPLICITE.
     *
     * On ne se contente pas de vérifier que le fichier s'ouvre : on demande au
     * lecteur si la police de la première ligne est grasse, et si celle des
     * données ne l'est pas. Un style mal référencé dans styles.xml passerait
     * autrement inaperçu.
     */
    public function test_la_ligne_d_entete_est_en_gras_et_les_donnees_ne_le_sont_pas(): void
    {
        $chemin = $this->chemin();

        $classeur = new StreamingXlsxWriter();
        $classeur->ecrireEntetes(['Identifiant', 'Nom']);
        $classeur->ecrireLigne(['SC000001', 'COOPERATIVE']);
        $classeur->fermer($chemin);

        $feuille = IOFactory::load($chemin)->getActiveSheet();

        $this->assertTrue(
            $feuille->getStyle('A1')->getFont()->getBold(),
            "L'en-tête n'est pas en gras."
        );
        $this->assertTrue($feuille->getStyle('B1')->getFont()->getBold());

        $this->assertFalse(
            $feuille->getStyle('A2')->getFont()->getBold(),
            'Les lignes de données ne doivent pas être en gras.'
        );
    }

    /**
     * ⚠️ UNE ESPERLUETTE DANS UN NOM SUFFIT À CORROMPRE TOUT LE FICHIER.
     *
     * « & », « < » et « > » ont un sens en XML. Écrits tels quels dans une
     * cellule, ils produisent un document invalide — et Excel refuse alors le
     * classeur ENTIER, pas seulement la cellule fautive. Des noms de
     * coopératives contenant « & » existent : ce n'est pas un cas d'école.
     */
    public function test_les_caracteres_speciaux_xml_ne_cassent_pas_le_fichier(): void
    {
        $chemin = $this->chemin();

        $classeur = new StreamingXlsxWriter();
        $classeur->ecrireEntetes(['Nom']);
        $classeur->ecrireLigne(['COOP A & B <SARL> "GUILLEMETS"']);
        $classeur->ecrireLigne(["Côte d'Ivoire — Cacao"]);
        $classeur->fermer($chemin);

        $this->assertSame([
            ['Nom'],
            ['COOP A & B <SARL> "GUILLEMETS"'],
            ["Côte d'Ivoire — Cacao"],
        ], $this->relire($chemin));
    }

    /**
     * ⚠️ LES CARACTÈRES DE CONTRÔLE SONT INTERDITS EN XML 1.0, MÊME ÉCHAPPÉS.
     *
     * Une donnée mal saisie en base — un caractère invisible collé depuis un
     * autre logiciel — suffirait à rendre le fichier illisible. On les retire :
     * mieux vaut perdre un caractère qu'on ne voit pas que le fichier entier.
     */
    public function test_un_caractere_de_controle_est_retire_au_lieu_de_casser_le_fichier(): void
    {
        $chemin = $this->chemin();

        $classeur = new StreamingXlsxWriter();
        $classeur->ecrireEntetes(['Nom']);
        $classeur->ecrireLigne(["COOP\x07 ABIDJAN"]);
        $classeur->fermer($chemin);

        $this->assertSame([['Nom'], ['COOP ABIDJAN']], $this->relire($chemin));
    }

    /**
     * ⚠️ APRÈS LA COLONNE Z VIENT AA, PAS BA.
     *
     * La numérotation des colonnes d'Excel n'est pas une base 26 ordinaire : il
     * n'y a pas de « chiffre zéro ». Se tromper d'un cran décale les références
     * de cellules, et le fichier devient invalide — pas seulement mal rangé.
     */
    public function test_les_colonnes_au_dela_de_z_sont_correctement_nommees(): void
    {
        $chemin = $this->chemin();

        // 28 colonnes : la dernière doit être AB.
        $valeurs = [];
        for ($i = 1; $i <= 28; $i++) {
            $valeurs[] = 'v' . $i;
        }

        $classeur = new StreamingXlsxWriter();
        $classeur->ecrireLigne($valeurs);
        $classeur->fermer($chemin);

        $feuille = IOFactory::load($chemin)->getActiveSheet();

        // ⚠️ On lit par getFormattedValue() et non getValue() : une chaîne « en
        // ligne » est rendue par PhpSpreadsheet sous forme d'objet RichText, pas
        // de chaîne. Comparer à une chaîne échouerait alors que le fichier est
        // parfaitement valide — c'est arrivé en écrivant ce test.
        $this->assertSame('v26', $feuille->getCell('Z1')->getFormattedValue());
        $this->assertSame('v27', $feuille->getCell('AA1')->getFormattedValue());
        $this->assertSame('v28', $feuille->getCell('AB1')->getFormattedValue());

        // La colonne suivante doit être vide : 28 valeurs, pas 29.
        $this->assertSame('', $feuille->getCell('AC1')->getFormattedValue());
    }

    /**
     * ⚠️ LE TEST QUI JUSTIFIE TOUTE LA CLASSE : L'EMPREINTE NE SUIT PAS LE VOLUME.
     *
     * On écrit 200 lignes, puis 20 000, et on compare la mémoire consommée par
     * l'écriture elle-même. Avec l'ancienne approche — un classeur construit en
     * mémoire — cette consommation grandissait avec le nombre de lignes jusqu'à
     * tuer le worker au-delà de ~7 500 coopératives.
     *
     * On tolère un écart de 4 Mo : PHP alloue par blocs, et un test qui exigerait
     * l'égalité stricte serait instable sans rien prouver de plus.
     */
    public function test_l_empreinte_memoire_ne_depend_pas_du_nombre_de_lignes(): void
    {
        $mesurer = function (int $lignes): int {
            gc_collect_cycles();
            $avant = memory_get_usage(true);

            $classeur = new StreamingXlsxWriter();
            $classeur->ecrireEntetes(['A', 'B', 'C', 'D', 'E', 'F', 'G']);

            for ($i = 0; $i < $lignes; $i++) {
                $classeur->ecrireLigne([
                    'SC' . $i, 'SIGLE', 'COOPERATIVE AGRICOLE DE TEST NUMERO ' . $i,
                    'DELEGATION', '01 02 03 04 05', '1 500', '2 000 ',
                ]);
            }

            $classeur->fermer($this->chemin());

            return memory_get_usage(true) - $avant;
        };

        $petit = $mesurer(200);
        $grand = $mesurer(20000);

        $ecart = ($grand - $petit) / 1048576;

        $this->assertLessThan(
            4,
            $ecart,
            sprintf(
                'Écrire 20 000 lignes coûte %.1f Mo de plus que 200 : '
                    . "l'empreinte suit de nouveau le volume, le plafond est de retour.",
                $ecart
            )
        );
    }
}
