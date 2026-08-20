<?php

namespace Tests\Feature\UserManual;

use App\Http\Livewire\ManualUser\CreateManualUser;
use App\Http\Livewire\ManualUser\ManualUserTable;
use App\Models\User;
use App\Models\UserManual;
use App\Support\UploadLimit;
use App\Support\UserManualAccess;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\GrantsPermissions;
use Tests\TestCase;

/**
 * ============================================================================
 *  L'ÉCRAN DES GUIDES UTILISATEUR : LISTE, DÉPÔT, TÉLÉCHARGEMENT
 * ============================================================================
 *
 * Trois préoccupations, dans cet ordre d'importance :
 *
 *   1. LA CONFIDENTIALITÉ. Les PDF sont sur un disque privé et la seule voie
 *      vers eux est une route qui vérifie le droit. Si un jour quelqu'un les
 *      range sur le disque « public » pour simplifier, les permissions
 *      deviennent décoratives — le fichier est joignable par son adresse.
 *   2. LES DROITS D'ÉCRITURE. Un composant Livewire est un point d'entrée
 *      réseau : il reçoit ses requêtes sans repasser par le contrôleur. Un
 *      lecteur ne doit donc pas pouvoir déposer ni supprimer, même en
 *      fabriquant la requête à la main.
 *   3. LE FICHIER ET SA LIGNE, TOUJOURS COHÉRENTS. Supprimer une ligne efface
 *      son PDF ; remplacer un PDF efface l'ancien. Sinon le disque se remplit
 *      d'orphelins que plus rien ne référence.
 *
 * ⚠️ Storage::fake est indispensable : sans lui, chaque exécution de ces tests
 * écrirait de vrais fichiers dans storage/app et ne les nettoierait jamais.
 */
class ManageUserManualsTest extends TestCase
{
    use DatabaseTransactions;
    use GrantsPermissions;

    protected function setUp(): void
    {
        parent::setUp();

        // « local » est le disque configuré par défaut (config/setbc.php) ET le
        // disque par défaut du framework, celui où Livewire range ses fichiers
        // temporaires. Le simuler couvre donc les deux.
        Storage::fake('local');
    }

    /** Un lecteur : il consulte et télécharge, il ne dépose rien. */
    private function reader(): User
    {
        $user = $this->userWithRole('ADMIN. COOPERATIVE');
        $this->grantPermission($user, UserManualAccess::PERMISSION_CONSULT);

        return $user;
    }

    /**
     * Un utilisateur porteur de cette seule permission du module.
     *
     * ⚠️ UNE SEULE, JAMAIS PLUS. C'est ce qui donne leur valeur aux tests de
     * droits plus bas : un déposant qui aurait aussi reçu l'édition « pour
     * simplifier » ne prouverait plus rien du découpage. Chaque helper ci-dessous
     * fabrique donc quelqu'un qui ne sait faire qu'UNE chose.
     */
    private function userWith(string $permission): User
    {
        // ⚠️ UN RÔLE DIFFÉRENT PAR PERMISSION. Une permission s'attache à un
        // RÔLE, pas à un compte : deux utilisateurs de test qui partagent le
        // même rôle partagent leurs permissions, et les tests de droits croisés
        // ci-dessous ne prouveraient plus rien.
        $user = $this->userWithRole('TEST MANUEL — ' . $permission);
        $this->grantPermission($user, $permission);

        return $user;
    }

    /** Il dépose des guides — et rien d'autre. */
    private function creator(): User
    {
        return $this->userWith(UserManualAccess::PERMISSION_CREATE);
    }

    /** Il corrige les fiches existantes — et rien d'autre. */
    private function editor(): User
    {
        return $this->userWith(UserManualAccess::PERMISSION_EDIT);
    }

    /** Il retire des guides — et rien d'autre. */
    private function deleter(): User
    {
        return $this->userWith(UserManualAccess::PERMISSION_DELETE);
    }

    /**
     * Un PDF factice de la taille demandée (en kilo-octets).
     *
     * ⚠️ Le CONTENU compte : le formulaire vérifie l'en-tête « %PDF- » du
     * fichier (voir App\Rules\RealPdfFile). Un fichier de remplissage sans cet
     * en-tête serait refusé, et à juste titre.
     */
    private function pdf(string $name = 'manuel.pdf', int $kilobytes = 120): UploadedFile
    {
        $header = '%PDF-1.4';
        $padding = str_repeat('0', max(0, $kilobytes * 1024 - strlen($header)));

        return UploadedFile::fake()->createWithContent($name, $header . $padding);
    }

    /** Un guide déjà déposé, fichier compris. */
    private function existingManual(User $owner): UserManual
    {
        Storage::disk('local')->put('user-manuals/deja-la.pdf', 'contenu');

        return UserManual::create([
            'title' => 'Manuel du délégué',
            'description' => 'Prise en main du terminal.',
            'disk' => 'local',
            'file_path' => 'user-manuals/deja-la.pdf',
            'original_name' => 'Manuel du delegue.pdf',
            'file_size' => 7,
            'uploaded_by' => $owner->id,
        ]);
    }

    // ------------------------------------------------------------------------
    // DÉPÔT
    // ------------------------------------------------------------------------

    public function test_un_deposant_depose_un_guide(): void
    {
        $deposant = $this->creator();

        Livewire::actingAs($deposant)
            ->test(CreateManualUser::class)
            ->set('title', 'Manuel du délégué')
            ->set('description', 'Prise en main du terminal.')
            ->set('document', $this->pdf('Manuel du delegue.pdf'))
            ->call('save')
            ->assertHasNoErrors()
            ->assertEmitted('refreshList');

        $manual = UserManual::first();

        $this->assertNotNull($manual);
        $this->assertSame('Manuel du délégué', $manual->title);
        $this->assertSame((string) $deposant->id, $manual->uploaded_by);
        $this->assertTrue($manual->fileExists());
    }

    /**
     * Le fichier est rangé sous un nom TIRÉ AU HASARD, pas sous celui que
     * l'utilisateur avait sur son poste. Deux dépôts homonymes s'écraseraient
     * l'un l'autre, et un nom fabriqué (« ../../.env ») ferait écrire ailleurs
     * que prévu. Le nom d'origine est conservé À CÔTÉ, pour le rendre au
     * téléchargement — recevoir « 9xKq2....pdf » n'aide personne.
     */
    public function test_le_nom_du_fichier_sur_le_disque_n_est_pas_celui_d_origine(): void
    {
        Livewire::actingAs($this->creator())
            ->test(CreateManualUser::class)
            ->set('title', 'Note de version')
            ->set('document', $this->pdf('note-de-version.pdf'))
            ->call('save')
            ->assertHasNoErrors();

        $manual = UserManual::first();

        $this->assertSame('note-de-version.pdf', $manual->original_name);
        $this->assertStringStartsWith('user-manuals/', $manual->file_path);
        $this->assertStringNotContainsString('note-de-version', $manual->file_path);
    }

    // ------------------------------------------------------------------------
    // VALIDATION
    // ------------------------------------------------------------------------

    /**
     * ⚠️ CE TEST A DÉJÀ SERVI, ET IL A TROUVÉ QUELQUE CHOSE.
     *
     * Écrit d'abord contre la seule règle « mimes:pdf », il a ÉCHOUÉ : le faux
     * fichier passait. Explication en toutes lettres dans App\Rules\RealPdfFile
     * — sous Livewire, « mimes » ne regarde que l'EXTENSION du fichier
     * temporaire, jamais son contenu. N'importe quoi renommé « .pdf » entrait.
     *
     * Ce que ça coûterait : ces documents sont mis en téléchargement depuis un
     * écran officiel de la plateforme. Un exécutable servi là porte la caution
     * de l'application, et l'utilisateur qui l'ouvre a toutes les raisons de
     * faire confiance.
     */
    public function test_un_fichier_qui_n_est_pas_un_pdf_est_refuse_malgre_son_extension(): void
    {
        // Une extension impeccable, un contenu qui n'a rien d'un PDF.
        // Les deux premiers octets d'un exécutable Windows sont « MZ ».
        // Écrits en clair ici : un vrai octet nul dans un fichier source
        // PHP ferait passer le fichier pour du binaire aux yeux de git,
        // de grep et des outils de relecture.
        $faux = UploadedFile::fake()->createWithContent('manuel.pdf', 'MZ ceci est un exécutable, pas un PDF');

        Livewire::actingAs($this->creator())
            ->test(CreateManualUser::class)
            ->set('title', 'Faux manuel')
            ->set('document', $faux)
            ->call('save')
            ->assertHasErrors(['document']);

        $this->assertSame(0, UserManual::count());
    }

    public function test_le_titre_est_obligatoire(): void
    {
        Livewire::actingAs($this->creator())
            ->test(CreateManualUser::class)
            ->set('title', '')
            ->set('document', $this->pdf())
            ->call('save')
            ->assertHasErrors(['title' => 'required']);

        $this->assertSame(0, UserManual::count());
    }

    public function test_un_depot_sans_fichier_est_refuse(): void
    {
        Livewire::actingAs($this->creator())
            ->test(CreateManualUser::class)
            ->set('title', 'Manuel sans fichier')
            ->call('save')
            ->assertHasErrors(['document' => 'required']);

        $this->assertSame(0, UserManual::count());
    }

    /**
     * ⚠️ ON PART DE LA LIMITE EFFECTIVE, PAS DU RÉGLAGE DE L'APPLICATION.
     *
     * Le formulaire valide contre UploadLimit, qui retient le plus bas des trois
     * plafonds (application, Livewire, php.ini). Écrire ce test contre
     * config('setbc.user_manuals.max_size_kb') le ferait diverger de la règle
     * réellement appliquée dès que le php.ini de la machine est plus serré — et
     * c'est le cas courant, pas l'exception.
     */
    public function test_un_pdf_trop_volumineux_est_refuse(): void
    {
        $maxKb = UploadLimit::maxKilobytes((int) config('setbc.user_manuals.max_size_kb'));

        Livewire::actingAs($this->creator())
            ->test(CreateManualUser::class)
            ->set('title', 'Manuel trop lourd')
            ->set('document', $this->pdf('lourd.pdf', $maxKb + 1))
            ->call('save')
            ->assertHasErrors(['document' => 'max']);

        $this->assertSame(0, UserManual::count());
    }

    // ------------------------------------------------------------------------
    // MODIFICATION
    // ------------------------------------------------------------------------

    /**
     * Corriger un titre mal orthographié ne doit pas obliger à redéposer un
     * fichier de 8 Mo. Sans ce comportement, la moindre coquille coûterait un
     * envoi complet — et beaucoup de gens renonceraient à corriger.
     */
    public function test_modifier_la_fiche_sans_redeposer_conserve_le_fichier(): void
    {
        $editeur = $this->editor();
        $manual = $this->existingManual($editeur);

        Livewire::actingAs($editeur)
            ->test(CreateManualUser::class, ['manualId' => $manual->id])
            ->set('title', 'Manuel du délégué (v2)')
            ->call('save')
            ->assertHasNoErrors();

        $manual->refresh();

        $this->assertSame('Manuel du délégué (v2)', $manual->title);
        $this->assertSame('user-manuals/deja-la.pdf', $manual->file_path);
        $this->assertTrue($manual->fileExists());
    }

    /**
     * Remplacer le PDF efface l'ancien. Sans cela, chaque correction laisserait
     * un fichier de plus sur le disque, que plus aucune ligne ne référence et
     * que personne ne retrouvera jamais pour faire le ménage.
     */
    public function test_redeposer_un_pdf_efface_l_ancien(): void
    {
        $editeur = $this->editor();
        $manual = $this->existingManual($editeur);

        Livewire::actingAs($editeur)
            ->test(CreateManualUser::class, ['manualId' => $manual->id])
            ->set('document', $this->pdf('manuel-v2.pdf'))
            ->call('save')
            ->assertHasNoErrors();

        $manual->refresh();

        $this->assertSame('manuel-v2.pdf', $manual->original_name);
        $this->assertNotSame('user-manuals/deja-la.pdf', $manual->file_path);
        Storage::disk('local')->assertMissing('user-manuals/deja-la.pdf');
        $this->assertTrue($manual->fileExists());
    }

    // ------------------------------------------------------------------------
    // SUPPRESSION
    // ------------------------------------------------------------------------

    public function test_supprimer_un_guide_efface_aussi_son_fichier(): void
    {
        $suppresseur = $this->deleter();
        $manual = $this->existingManual($suppresseur);

        Livewire::actingAs($suppresseur)
            ->test(ManualUserTable::class)
            ->call('askDelete', $manual->id)
            ->call('performDelete')
            ->assertEmitted('refreshList');

        $this->assertSame(0, UserManual::count());
        Storage::disk('local')->assertMissing('user-manuals/deja-la.pdf');
    }

    // ------------------------------------------------------------------------
    // DROITS
    // ------------------------------------------------------------------------

    /**
     * Le cœur du sujet. Un composant Livewire reçoit ses requêtes SANS repasser
     * par la route du contrôleur : masquer les boutons ne protège rien, seul le
     * garde côté serveur le fait. On appelle donc les méthodes directement,
     * comme le ferait quelqu'un qui fabrique la requête.
     */
    public function test_un_lecteur_ne_peut_ni_deposer_ni_editer_ni_supprimer(): void
    {
        $reader = $this->reader();
        $manual = $this->existingManual($this->creator());

        // Ouvrir le formulaire de dépôt : refusé dès le montage.
        Livewire::actingAs($reader)
            ->test(CreateManualUser::class)
            ->assertForbidden();

        // Ouvrir la même fenêtre en mode édition : refusé aussi.
        Livewire::actingAs($reader)
            ->test(CreateManualUser::class, ['manualId' => $manual->id])
            ->assertForbidden();

        // Supprimer une ligne : refusé.
        Livewire::actingAs($reader)
            ->test(ManualUserTable::class)
            ->call('askDelete', $manual->id)
            ->assertForbidden();

        // Et la ligne est toujours là, fichier compris.
        $this->assertSame(1, UserManual::count());
        Storage::disk('local')->assertExists('user-manuals/deja-la.pdf');
    }

    /**
     * ⚠️ LE TEST QUI JUSTIFIE TOUT LE DÉCOUPAGE, ET LE PIÈGE QU'IL GARDE.
     *
     * Le MÊME popup sert à déposer et à éditer. Si la garde était posée une fois
     * pour toutes — « peut écrire, oui ou non » — quelqu'un n'ayant que le droit
     * de DÉPÔT ouvrirait ce popup avec l'id d'un guide existant et le
     * modifierait. Rien à l'écran ne le proposerait ; la requête, elle, suffirait.
     *
     * D'où la garde qui CHANGE selon la présence d'un id, dans mount() comme dans
     * save(). Ce test est le seul endroit où sa disparition se verrait.
     */
    public function test_un_deposant_ne_peut_pas_editer_un_guide_existant(): void
    {
        $manual = $this->existingManual($this->creator());

        Livewire::actingAs($this->creator())
            ->test(CreateManualUser::class, ['manualId' => $manual->id])
            ->assertForbidden();

        // La fiche est intacte.
        $this->assertSame('Manuel du délégué', $manual->fresh()->title);
    }

    /** Corriger une fiche n'autorise pas à en effacer une. */
    public function test_un_editeur_ne_peut_pas_supprimer(): void
    {
        $manual = $this->existingManual($this->editor());

        Livewire::actingAs($this->editor())
            ->test(ManualUserTable::class)
            ->call('askDelete', $manual->id)
            ->assertForbidden();

        $this->assertSame(1, UserManual::count());
        Storage::disk('local')->assertExists('user-manuals/deja-la.pdf');
    }

    /**
     * Et l'inverse : pouvoir retirer un guide n'autorise pas à en déposer.
     *
     * ⚠️ La garde est reposée dans save(), pas seulement dans mount() : entre le
     * montage du composant et l'enregistrement, l'état peut avoir été modifié
     * par une requête fabriquée. Vérifier une seule fois, à l'ouverture, ne
     * suffirait pas.
     */
    public function test_un_suppresseur_ne_peut_pas_deposer(): void
    {
        Livewire::actingAs($this->deleter())
            ->test(CreateManualUser::class)
            ->assertForbidden();

        $this->assertSame(0, UserManual::count());
    }

    public function test_un_lecteur_voit_la_liste(): void
    {
        $manual = $this->existingManual($this->creator());

        Livewire::actingAs($this->reader())
            ->test(ManualUserTable::class)
            ->assertOk()
            ->assertSee('Manuel du délégué');

        $this->assertSame(1, UserManual::count());
        $this->assertNotNull($manual->fresh());
    }

    public function test_la_liste_est_refusee_sans_aucune_permission(): void
    {
        Livewire::actingAs($this->userWithRole('ADMIN. COOPERATIVE'))
            ->test(ManualUserTable::class)
            ->assertForbidden();
    }

    // ------------------------------------------------------------------------
    // TÉLÉCHARGEMENT
    // ------------------------------------------------------------------------

    public function test_un_lecteur_telecharge_le_pdf_sous_son_nom_d_origine(): void
    {
        $manual = $this->existingManual($this->creator());

        $response = $this->actingAs($this->reader())
            ->get(route('backend.user-manuals.download', ['userManual' => $manual->id]));

        $response->assertOk();

        // Le navigateur doit proposer « Manuel du delegue.pdf », pas le nom
        // tiré au hasard sous lequel le fichier est rangé sur le disque.
        $disposition = $response->headers->get('content-disposition');

        $this->assertStringContainsString('attachment', $disposition);
        $this->assertStringContainsString('Manuel du delegue.pdf', $disposition);
    }

    /**
     * ⚠️ LE TEST QUI GARDE LA CONFIDENTIALITÉ DU MODULE. Les PDF sont sur un
     * disque privé : cette route est le SEUL chemin vers eux. Si elle cesse de
     * vérifier le droit, les documents deviennent accessibles à tout utilisateur
     * connecté — et rien à l'écran ne le montrerait.
     */
    public function test_le_telechargement_est_refuse_sans_permission(): void
    {
        $manual = $this->existingManual($this->creator());

        $this->actingAs($this->userWithRole('ADMIN. COOPERATIVE'))
            ->get(route('backend.user-manuals.download', ['userManual' => $manual->id]))
            ->assertForbidden();
    }

    /**
     * Un PDF peut disparaître du disque sans que la ligne bouge : ménage manuel,
     * restauration partielle, bascule de disque mal préparée. On répond 404, qui
     * décrit la situation, au lieu d'une erreur 500 illisible.
     */
    public function test_un_fichier_disparu_du_disque_repond_404(): void
    {
        $manual = $this->existingManual($this->creator());

        Storage::disk('local')->delete('user-manuals/deja-la.pdf');

        $this->actingAs($this->reader())
            ->get(route('backend.user-manuals.download', ['userManual' => $manual->id]))
            ->assertNotFound();
    }
}
