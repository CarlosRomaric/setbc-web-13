<?php

namespace Tests\Unit\Ccc;

use App\Services\Ccc\SftpCccDocumentFetcher;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * ============================================================================
 *  RETROUVER UNE PIÈCE DU CONSEIL SUR LE DÉPÔT SFTP
 * ============================================================================
 *
 * Toute la difficulté tient dans cette traduction, et elle se teste sans réseau.
 *
 * Deux constats, tirés du dépôt réel, la gouvernent :
 *
 *   1. LE DÉPÔT EST PLAT. Ses 24 693 pièces vivent dans un seul dossier.
 *      L'arborescence Windows enregistrée en base ne correspond à rien —
 *      le plus souvent un répertoire temporaire de téléversement au nom
 *      aléatoire, effacé depuis longtemps. Seul le nom du fichier compte.
 *
 *   2. TOUT Y EST EN .jpeg. Le Conseil convertit ce qu'il reçoit : un
 *      « PIECE PCA.pdf » en base devient « PIECE PCA.jpeg » sur le serveur.
 *      Il n'existe pas un seul fichier d'une autre extension.
 *
 * Le référentiel contient par ailleurs DEUX écritures de chemin, dont une
 * contre-intuitive : « fichier;dossier », les moitiés inversées. La lire de
 * travers ne produit pas une erreur, mais une pièce déclarée introuvable —
 * donc une coopérative écartée pour une mauvaise raison, en silence.
 */
class SftpCccDocumentFetcherTest extends TestCase
{
    /** @return array<int, string> */
    private function candidats(string $valeur, string $racine = '/PARTAGE-PANELYS/SYDORE-PHOTO'): array
    {
        $fetcher = new SftpCccDocumentFetcher([
            'hote' => 'exemple', 'port' => 22, 'utilisateur' => 'u',
            'motdepasse' => 'p', 'racine' => $racine, 'taille_max_ko' => 2048,
        ]);

        $m = new ReflectionMethod($fetcher, 'candidats');
        $m->setAccessible(true);

        return $m->invoke($fetcher, $valeur);
    }

    /**
     * @dataProvider valeursReelles
     */
    public function test_seul_le_nom_de_fichier_est_retenu(string $brut, string $attendu): void
    {
        $this->assertSame($attendu, $this->candidats($brut)[0] ?? null, "Entrée : « {$brut} »");
    }

    public function valeursReelles(): array
    {
        $d = '/PARTAGE-PANELYS/SYDORE-PHOTO/';

        return [
            'chemin Windows' => ['C:\\Sites\\SYDORE\\testkko.jpg', $d.'testkko.jpg'],
            'avec espaces' => ['C:\\Sites\\SYDORE\\OLIVIER PCA MOYE.jpg', $d.'OLIVIER PCA MOYE.jpg'],
            'autre racine' => ['C:\\Mes Sites\\SYDORE\\Exe\\cabosse2.jpg', $d.'cabosse2.jpg'],
            'sous-dossier ignoré' => ['E:\\web_files\\webdev\\sydore6\\LOGO CCC.png', $d.'LOGO CCC.png'],
            'barres obliques' => ['C:/Sites/SYDORE/photo.jpg', $d.'photo.jpg'],
        ];
    }

    /**
     * ⚠️ Le format le plus piégeux, et le plus répandu : le NOM DU FICHIER vient
     * en premier, le dossier — un répertoire temporaire sans intérêt — après le
     * point-virgule.
     */
    public function test_la_forme_composite_donne_le_nom_avant_le_point_virgule(): void
    {
        $this->assertSame(
            '/PARTAGE-PANELYS/SYDORE-PHOTO/IMG-20230920-WA0049.jpg',
            $this->candidats('IMG-20230920-WA0049.jpg;C:\\WebDev21\\TmpUpload\\WEBDEV_0_5924_-1047892702')[0]
        );
    }

    /**
     * Le cas courant, vérifié sur le dépôt réel : le fichier est enregistré en
     * base sous une extension, et stocké converti en .jpeg.
     */
    public function test_la_variante_convertie_est_proposee_en_second(): void
    {
        $c = $this->candidats('PIECE PCA.pdf;C:\\WebDev21\\TmpUpload');

        $this->assertCount(2, $c);
        $this->assertSame('/PARTAGE-PANELYS/SYDORE-PHOTO/PIECE PCA.pdf', $c[0]);
        $this->assertSame('/PARTAGE-PANELYS/SYDORE-PHOTO/PIECE PCA.jpeg', $c[1]);
    }

    /** Un nom déjà en .jpeg ne produit pas deux fois le même candidat. */
    public function test_un_nom_deja_converti_ne_produit_qu_un_candidat(): void
    {
        $this->assertCount(1, $this->candidats('C:\\Sites\\SYDORE\\photo.jpeg'));
    }

    /**
     * « ../ » isolé — 1 337 lignes du référentiel — n'est pas un chemin mais un
     * reliquat de saisie.
     */
    public function test_un_reliquat_de_saisie_ne_designe_aucun_fichier(): void
    {
        $this->assertSame([], $this->candidats('../'));
        $this->assertSame([], $this->candidats('./'));
        $this->assertSame([], $this->candidats('   '));
        $this->assertSame([], $this->candidats(';C:\\WebDev21\\TmpUpload'));
    }

    /**
     * Ces valeurs viennent d'une base du Conseil, pas d'un formulaire public.
     * Raison de plus pour ne pas leur faire confiance : elles ont bien été
     * saisies par quelqu'un, et une base n'est pas un certificat d'innocuité.
     *
     * Le dépôt étant plat, la règle est simple : un nom de fichier ne contient
     * jamais de séparateur.
     */
    public function test_une_tentative_de_sortie_du_dossier_est_refusee(): void
    {
        $this->assertSame([], $this->candidats('../../etc/passwd;/tmp'));
        $this->assertSame([], $this->candidats('sous/dossier/fichier.jpg;/tmp'));
    }

    public function test_une_racine_vide_donne_un_nom_relatif(): void
    {
        $this->assertSame('testkko.jpg', $this->candidats('C:\\Sites\\SYDORE\\testkko.jpg', '')[0]);
    }
}
