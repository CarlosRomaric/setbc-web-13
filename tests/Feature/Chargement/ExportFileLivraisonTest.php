<?php

namespace Tests\Feature\Chargement;

use App\Http\Livewire\ExportFile\FichiersEnAttente;
use App\Jobs\ExportChargementItemDataJob;
use App\Models\Chargement;
use App\Models\ExportFile;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  QUAND LE SERVEUR DE MAIL RACCROCHE, LE FICHIER N'EST PAS PERDU
 * ============================================================================
 *
 * Le 23/10, Horizon a montré la vraie cause des exports jamais reçus :
 * « Swift_TransportException: Expected response code 250 but got an empty
 * response ». Le classeur était prêt ; le serveur de mail refusait la
 * connexion, tout l'après-midi, puis il est revenu.
 *
 * Ces tests vérifient le chemin complet d'une panne de mail :
 *
 *   1. l'envoi échoue → le classeur RESTE sur le disque (l'essai suivant, 2,
 *      10 ou 30 minutes plus tard, le renverra) ;
 *   2. tous les essais échouent → failed() le confie à l'application
 *      (export_files) et le mail d'avertissement porte un lien ;
 *   3. le demandeur le voit dans un bandeau et le télécharge — LUI SEUL ;
 *   4. à expiration, la purge efface la ligne ET le fichier.
 *
 * La panne est simulée en remplaçant la façade Mail par une doublure qui
 * lève la même exception qu'en production. On ne teste pas Swiftmailer : on
 * teste ce que NOTRE code fait quand il échoue.
 */
class ExportFileLivraisonTest extends TestCase
{
    use DatabaseTransactions, DecorDepuisAchats;

    private Chargement $chargement;
    private User $gerant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->monterLeDecor();

        $this->acheter($this->delegueA, ['0724000000001' => 60, '0724000000002' => 60]);
        $this->chargement = $this->chargementScanne(['0724000000001', '0724000000002']);
        $this->gerant = $this->compte('COOPERATIVE', $this->coop);
    }

    private function job(): ExportChargementItemDataJob
    {
        return new ExportChargementItemDataJob(
            ['userId' => $this->gerant->id, 'chargement_id' => $this->chargement->id],
            'gerant@example.test',
            'document-du-chargement'
        );
    }

    /** L'emplacement où le job écrit son classeur (voir son $jeton). */
    private function cheminDuClasseur(ExportChargementItemDataJob $job): string
    {
        return 'exports/en-attente/' . $job->jeton . '.xlsx';
    }

    /** La panne du 23/10, à l'identique (Laravel 9 : l'exception de Symfony Mailer remplace Swift_TransportException). */
    private function panneDeMail(): \Symfony\Component\Mailer\Exception\TransportException
    {
        return new \Symfony\Component\Mailer\Exception\TransportException('Expected response code 250 but got an empty response');
    }

    // ------------------------------------------------------------------------
    // 1. L'ENVOI ÉCHOUE : LE CLASSEUR RESTE
    // ------------------------------------------------------------------------

    public function test_le_jeton_est_fixe_a_la_creation_du_job(): void
    {
        $job = $this->job();

        // Il voyage dans la charge sérialisée : chaque essai écrit donc au
        // même endroit, et failed() sait où retrouver le classeur.
        $relu = unserialize(serialize($job));

        $this->assertNotEmpty($job->jeton);
        $this->assertSame($job->jeton, $relu->jeton);
    }

    public function test_un_mail_refuse_laisse_le_classeur_sur_le_disque(): void
    {
        Mail::shouldReceive('send')->once()->andThrow($this->panneDeMail());

        $job = $this->job();

        try {
            $job->handle();
            $this->fail("L'exception du serveur de mail doit remonter : c'est elle qui déclenche l'essai suivant.");
        } catch (\Symfony\Component\Mailer\Exception\TransportException $attendue) {
            // Le classeur est prêt et gardé pour l'essai suivant.
            $this->assertTrue(Storage::disk('local')->exists($this->cheminDuClasseur($job)));
        } finally {
            Storage::disk('local')->delete($this->cheminDuClasseur($job));
        }
    }

    /**
     * SEULE LA PANNE DE MAIL EST RÉESSAYÉE.
     *
     * Une erreur pendant la FABRICATION du classeur (ici : un emplacement où
     * l'on ne peut pas écrire) ne disparaîtra pas en 30 minutes. Le job doit
     * échouer TOUT DE SUITE — fail(), qui saute les essais restants — sans
     * jamais tenter d'envoyer de mail.
     */
    public function test_une_erreur_de_fabrication_echoue_sans_nouvel_essai(): void
    {
        // Un disque dont le chemin pointe vers un dossier inexistant :
        // ZipArchive ne pourra pas y écrire le classeur.
        $disque = \Mockery::mock(\Illuminate\Contracts\Filesystem\Filesystem::class);
        $disque->shouldReceive('makeDirectory')->andReturn(true);
        $disque->shouldReceive('path')->andReturn(sys_get_temp_dir() . '/dossier-inexistant-' . uniqid() . '/x.xlsx');
        Storage::shouldReceive('disk')->with('local')->andReturn($disque);

        Mail::shouldReceive('send')->never();

        // Le job tel qu'un worker l'exécute : avec son « job » de file, à qui
        // fail() s'adresse.
        $travailEnFile = \Mockery::mock(\Illuminate\Contracts\Queue\Job::class);
        $travailEnFile->shouldReceive('fail')->once();

        $job = $this->job();
        $job->setJob($travailEnFile);

        $job->handle();
    }

    public function test_un_envoi_reussi_efface_le_classeur(): void
    {
        $job = $this->job();
        $job->handle();

        $this->assertFalse(Storage::disk('local')->exists($this->cheminDuClasseur($job)));
        $this->assertSame(0, ExportFile::where('user_id', $this->gerant->id)->count());
    }

    // ------------------------------------------------------------------------
    // 2. TOUS LES ESSAIS ÉCHOUENT : LE CLASSEUR EST CONFIÉ À L'APPLICATION
    // ------------------------------------------------------------------------

    public function test_apres_le_dernier_essai_le_classeur_est_confie_au_demandeur(): void
    {
        $lienEnvoye = null;

        Mail::shouldReceive('send')->once()->andThrow($this->panneDeMail());
        Mail::shouldReceive('raw')->once()->andReturnUsing(function ($texte) use (&$lienEnvoye) {
            $lienEnvoye = $texte;
        });

        $job = $this->job();

        try {
            $job->handle();
        } catch (\Symfony\Component\Mailer\Exception\TransportException $attendue) {
            // Ce que Laravel ferait après le 4e essai :
            $job->failed($attendue);
        }

        $fichier = ExportFile::where('user_id', $this->gerant->id)->firstOrFail();

        $this->assertSame('document-du-chargement.xlsx', $fichier->filename);
        $this->assertSame($this->cheminDuClasseur($job), $fichier->path);
        $this->assertTrue($fichier->estDisponible());
        $this->assertTrue($fichier->expires_at->between(now()->addDays(6), now()->addDays(8)));

        // Le mail d'avertissement porte le lien de téléchargement.
        $this->assertStringContainsString(route('backend.export-files.download', $fichier), $lienEnvoye);

        Storage::disk('local')->delete($fichier->path);
    }

    /** Sans classeur écrit (sa fabrication a échoué), il n'y a rien à confier. */
    public function test_sans_classeur_rien_n_est_confie(): void
    {
        $this->job()->failed(new \RuntimeException('base injoignable'));

        $this->assertSame(0, ExportFile::where('user_id', $this->gerant->id)->count());
    }

    // ------------------------------------------------------------------------
    // 3. LE DEMANDEUR LE VOIT ET LE TÉLÉCHARGE — LUI SEUL
    // ------------------------------------------------------------------------

    /** Un fichier en attente, posé directement sur le disque et en base. */
    private function fichierEnAttente(User $proprietaire, array $attributs = []): ExportFile
    {
        $chemin = 'exports/en-attente/test-' . uniqid() . '.xlsx';
        Storage::disk('local')->put($chemin, 'PK-contenu-de-test');

        return ExportFile::create(array_merge([
            'user_id' => $proprietaire->id,
            'filename' => 'document-de-test.xlsx',
            'path' => $chemin,
            'expires_at' => now()->addDays(7),
        ], $attributs));
    }

    public function test_le_proprietaire_telecharge_son_fichier(): void
    {
        $fichier = $this->fichierEnAttente($this->gerant);

        $this->actingAs($this->gerant)
            ->get(route('backend.export-files.download', $fichier))
            ->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename=document-de-test.xlsx');

        // Noté téléchargé : le bandeau cesse de le proposer.
        $this->assertNotNull($fichier->fresh()->downloaded_at);

        Storage::disk('local')->delete($fichier->path);
    }

    /**
     * UN AUTRE COMPTE N'Y A PAS ACCÈS — ET N'APPREND PAS QU'IL EXISTE.
     *
     * 404 et non 403 : un 403 confirmerait qu'un fichier existe sous cet
     * identifiant.
     */
    public function test_un_autre_compte_ne_peut_pas_le_telecharger(): void
    {
        $fichier = $this->fichierEnAttente($this->gerant);
        $voisin = $this->compte('COOPERATIVE', $this->coopVoisine);

        $this->actingAs($voisin)
            ->get(route('backend.export-files.download', $fichier))
            ->assertNotFound();

        $this->assertNull($fichier->fresh()->downloaded_at);

        Storage::disk('local')->delete($fichier->path);
    }

    /**
     * LE PIÈGE SQL SERVER : UN IDENTIFIANT EN MAJUSCULES.
     *
     * SQL Server renvoie une colonne uniqueidentifier en MAJUSCULES (et une
     * nchar complétée d'espaces), alors que users.id est en minuscules. Une
     * égalité stricte refusait au propriétaire son propre fichier — en QA et
     * en PROD seulement, puisque MySQL rend la casse d'origine. On reproduit
     * ici ce que SQL Server renverrait.
     */
    public function test_le_proprietaire_est_reconnu_meme_en_majuscules(): void
    {
        $fichier = $this->fichierEnAttente($this->gerant);

        \Illuminate\Support\Facades\DB::table('export_files')
            ->where('id', $fichier->id)
            ->update(['user_id' => strtoupper($this->gerant->id)]);

        $this->actingAs($this->gerant)
            ->get(route('backend.export-files.download', $fichier))
            ->assertOk();

        Storage::disk('local')->delete($fichier->path);
    }

    public function test_un_fichier_expire_n_est_plus_telechargeable(): void
    {
        $fichier = $this->fichierEnAttente($this->gerant, ['expires_at' => now()->subMinute()]);

        $this->actingAs($this->gerant)
            ->get(route('backend.export-files.download', $fichier))
            ->assertStatus(410);

        Storage::disk('local')->delete($fichier->path);
    }

    public function test_le_bandeau_ne_montre_que_les_fichiers_du_compte_connecte(): void
    {
        $mien = $this->fichierEnAttente($this->gerant, ['filename' => 'mon-export.xlsx']);
        $autre = $this->fichierEnAttente(
            $this->compte('COOPERATIVE', $this->coopVoisine),
            ['filename' => 'export-du-voisin.xlsx']
        );
        $dejaPris = $this->fichierEnAttente($this->gerant, [
            'filename' => 'deja-telecharge.xlsx',
            'downloaded_at' => now(),
        ]);

        Livewire::actingAs($this->gerant)
            ->test(FichiersEnAttente::class)
            ->assertSee('mon-export.xlsx')
            ->assertDontSee('export-du-voisin.xlsx')
            ->assertDontSee('deja-telecharge.xlsx');

        foreach ([$mien, $autre, $dejaPris] as $fichier) {
            Storage::disk('local')->delete($fichier->path);
        }
    }

    // ------------------------------------------------------------------------
    // 4. À EXPIRATION, LA PURGE EFFACE LA LIGNE ET LE FICHIER
    // ------------------------------------------------------------------------

    public function test_la_purge_efface_les_fichiers_expires_et_garde_les_autres(): void
    {
        $expire = $this->fichierEnAttente($this->gerant, ['expires_at' => now()->subDay()]);
        $valide = $this->fichierEnAttente($this->gerant);

        $this->artisan('export-files:purge')->assertExitCode(0);

        $this->assertNull(ExportFile::find($expire->id));
        $this->assertFalse(Storage::disk('local')->exists($expire->path));

        $this->assertNotNull(ExportFile::find($valide->id));
        $this->assertTrue(Storage::disk('local')->exists($valide->path));

        Storage::disk('local')->delete($valide->path);
    }
}
