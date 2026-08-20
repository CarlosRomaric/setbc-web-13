<?php

namespace Tests\Feature\UserManual;

use App\Http\Livewire\ManualUser\ManualUserTable;
use App\Models\User;
use App\Support\UserManualAccess;
use App\Support\UserManualLibrary;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\Support\GrantsPermissions;
use Tests\TestCase;

/**
 * ============================================================================
 *  LES GUIDES LUS DEPUIS UN DOSSIER
 * ============================================================================
 *
 * Il n'y a ni table ni formulaire d'envoi : les manuels PDF sont déposés dans
 * un dossier du serveur, et le dossier EST la liste. Ces tests vérifient que
 * l'écran reflète fidèlement son contenu.
 *
 * ⚠️ CE QUI REND CE MODULE FRAGILE, ET QUE CES TESTS SURVEILLENT. Quand la
 * source de vérité est un système de fichiers, les défauts ne viennent pas de
 * la logique métier mais de la réalité des fichiers : un dossier absent, un
 * nom avec des espaces et des accents, un fichier qui n'est pas un PDF. Aucun
 * de ces cas ne lève d'exception — ils produisent simplement une liste fausse
 * ou un lien mort, ce que personne ne remarque avant un utilisateur.
 *
 * On écrit dans un VRAI dossier temporaire, pas dans un disque simulé :
 * UserManualLibrary lit le disque avec glob() et filemtime(), que Storage::fake
 * n'intercepte pas. Le simuler donnerait des tests verts sur du code qui
 * échouerait en production.
 */
class UserManualLibraryTest extends TestCase
{
    use DatabaseTransactions;
    use GrantsPermissions;

    /** Le dossier de test, sous public/, effacé après chaque test. */
    private string $dossier = 'guides-de-test';

    protected function setUp(): void
    {
        parent::setUp();

        config(['setbc.user_manuals.directory' => $this->dossier]);

        File::deleteDirectory($this->chemin());
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->chemin());

        parent::tearDown();
    }

    private function chemin(): string
    {
        return public_path($this->dossier);
    }

    /** Dépose un fichier dans le dossier des guides. */
    private function deposer(string $nomFichier, string $contenu = '%PDF-1.4 contenu'): string
    {
        File::ensureDirectoryExists($this->chemin());

        $chemin = $this->chemin() . DIRECTORY_SEPARATOR . $nomFichier;
        File::put($chemin, $contenu);

        return $chemin;
    }

    private function bibliotheque(): UserManualLibrary
    {
        return app(UserManualLibrary::class);
    }

    /** Un lecteur : la seule permission du module. */
    private function lecteur(): User
    {
        $user = $this->userWithRole('TEST MANUEL — CONSULTATION');
        $this->grantPermission($user, UserManualAccess::PERMISSION_CONSULT);

        return $user;
    }

    // ------------------------------------------------------------------------
    // CE QUE LE DOSSIER CONTIENT
    // ------------------------------------------------------------------------

    /**
     * ⚠️ LE CAS QUI ARRIVE EN PREMIER, EN VRAI : au premier déploiement, le
     * dossier n'existe pas encore. Ce n'est pas une erreur, c'est une liste
     * vide. Sans ce garde, glob() sur un chemin inexistant et l'écran tomberait
     * en erreur au tout premier accès, avant même que quiconque ait pu déposer
     * quoi que ce soit.
     */
    public function test_un_dossier_absent_donne_une_liste_vide_sans_erreur(): void
    {
        $this->assertDirectoryDoesNotExist($this->chemin());

        $this->assertTrue($this->bibliotheque()->all()->isEmpty());
        $this->assertTrue($this->bibliotheque()->isEmpty());
    }

    public function test_les_pdf_deposes_sont_listes(): void
    {
        $this->deposer('Manuel du delegue.pdf');
        $this->deposer('Mode operatoire.pdf');

        $noms = $this->bibliotheque()->all()->pluck('name')->all();

        $this->assertCount(2, $noms);
        $this->assertContains('Manuel du delegue', $noms);
        $this->assertContains('Mode operatoire', $noms);
    }

    /**
     * Le nom du fichier SANS son extension sert de titre. C'est la seule chose
     * que l'utilisateur verra : il n'y a pas de champ « titre » à saisir, donc
     * pas d'endroit où rattraper un nom de fichier obscur.
     */
    public function test_le_titre_affiche_est_le_nom_du_fichier_sans_extension(): void
    {
        $this->deposer('Manuel du delegue - v3.pdf');

        $guide = $this->bibliotheque()->all()->first();

        $this->assertSame('Manuel du delegue - v3', $guide['name']);
        $this->assertSame('Manuel du delegue - v3.pdf', $guide['file']);
    }

    /**
     * ⚠️ TOUT CE QUI N'EST PAS UN PDF EST IGNORÉ, et ce n'est pas de la
     * cosmétique. Ce dossier est alimenté à la main, par SFTP : il s'y glisse
     * des notes, des archives, des fichiers temporaires laissés par l'outil de
     * transfert. Les proposer au téléchargement depuis un écran officiel de la
     * plateforme leur donnerait la caution de l'application.
     */
    public function test_les_fichiers_qui_ne_sont_pas_des_pdf_sont_ignores(): void
    {
        $this->deposer('Manuel.pdf');
        $this->deposer('notes.txt', 'brouillon');
        $this->deposer('archive.zip', 'PK');
        $this->deposer('.DS_Store', '');

        $guides = $this->bibliotheque()->all();

        $this->assertCount(1, $guides);
        $this->assertSame('Manuel', $guides->first()['name']);
    }

    /**
     * L'extension en majuscules arrive plus souvent qu'on ne croit, selon
     * l'outil qui a produit le fichier. Un guide déposé en « .PDF » qui
     * n'apparaîtrait pas dans la liste serait un défaut invisible : le fichier
     * est bien là, le dépôt a « marché », et pourtant personne ne le voit.
     */
    public function test_l_extension_en_majuscules_est_reconnue(): void
    {
        $this->deposer('Manuel en majuscules.PDF');

        $this->assertCount(1, $this->bibliotheque()->all());
    }

    // ------------------------------------------------------------------------
    // LE LIEN
    // ------------------------------------------------------------------------

    /**
     * ⚠️ LE DÉFAUT LE PLUS PROBABLE DE TOUT CE MODULE.
     *
     * Les guides portent des noms lisibles, donc avec des espaces : « Manuel du
     * délégué - v3.pdf ». Tel quel dans un href, l'espace coupe l'URL et le
     * bouton « Consulter » tombe en 404 — alors que le fichier est bien là, et
     * que la liste l'affiche correctement. Le seul symptôme est un lien mort,
     * et il ne se voit qu'en cliquant.
     */
    public function test_le_lien_encode_les_espaces_et_les_accents(): void
    {
        $this->deposer('Manuel du délégué - v3.pdf');

        $url = $this->bibliotheque()->all()->first()['url'];

        // Plus aucun espace brut dans l'adresse.
        $this->assertStringNotContainsString(' ', $url);
        $this->assertStringContainsString('Manuel%20du', $url);

        // Et les séparateurs de chemin, eux, restent des séparateurs : encoder
        // le chemin entier transformerait « / » en « %2F » et l'adresse ne
        // pointerait plus nulle part.
        $this->assertStringContainsString('/' . $this->dossier . '/', $url);
    }

    // ------------------------------------------------------------------------
    // L'ÉCRAN
    // ------------------------------------------------------------------------

    public function test_la_liste_affiche_les_guides_et_leur_bouton(): void
    {
        $this->deposer('Manuel du delegue.pdf');

        Livewire::actingAs($this->lecteur())
            ->test(ManualUserTable::class)
            ->assertOk()
            ->assertSee('Manuel du delegue')
            ->assertSee('Consulter');
    }

    /**
     * Une liste vide parce qu'aucun guide n'existe et une liste vide parce que
     * la recherche ne trouve rien sont deux situations très différentes. Le
     * même message pour les deux laisserait quelqu'un conclure qu'aucun guide
     * n'est disponible alors qu'il a simplement mal tapé.
     */
    public function test_la_recherche_filtre_et_le_distingue_du_dossier_vide(): void
    {
        $this->deposer('Manuel du delegue.pdf');
        $this->deposer('Mode operatoire.pdf');

        Livewire::actingAs($this->lecteur())
            ->test(ManualUserTable::class)
            ->set('search', 'delegue')
            ->assertSee('Manuel du delegue')
            ->assertDontSee('Mode operatoire')
            ->set('search', 'introuvable')
            ->assertSee('Aucun guide ne correspond');
    }

    /**
     * L'ordre est FIXE : du plus récemment déposé au plus ancien. Il n'y a plus
     * de tri à choisir à l'écran, donc plus rien pour rattraper un ordre faux —
     * un utilisateur qui tomberait d'abord sur la v1 d'un manuel n'aurait aucun
     * moyen de s'apercevoir qu'une v2 existe plus bas.
     */
    public function test_les_guides_sont_ordonnes_du_plus_recent_au_plus_ancien(): void
    {
        $ancien = $this->deposer('Ancien manuel.pdf');
        $recent = $this->deposer('Manuel recent.pdf');

        // On écarte franchement les deux dates : déposés dans la même seconde,
        // les fichiers porteraient le même horodatage et le test deviendrait
        // un tirage au sort.
        touch($ancien, time() - 86400);
        touch($recent, time());

        clearstatcache();

        $noms = $this->bibliotheque()->all()->pluck('name')->all();

        $this->assertSame(['Manuel recent', 'Ancien manuel'], $noms);
    }

    // ------------------------------------------------------------------------
    // LES DROITS
    // ------------------------------------------------------------------------

    /**
     * Un composant Livewire reçoit ses requêtes SANS repasser par la route du
     * contrôleur : masquer le lien du menu ne protège rien, seul le garde côté
     * serveur le fait.
     */
    public function test_la_liste_est_refusee_sans_la_permission(): void
    {
        Livewire::actingAs($this->userWithRole('ADMIN. COOPERATIVE'))
            ->test(ManualUserTable::class)
            ->assertForbidden();
    }
}
