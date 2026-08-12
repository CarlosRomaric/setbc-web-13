<?php

namespace Tests\Feature\Farmer;

use App\Http\Livewire\Farmer\MobileMoneyNumbers;
use App\Models\Delegation;
use App\Models\Farmer;
use App\Models\FarmerMobileMoneyNumber;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  LA CHAÎNE COMPLÈTE : CLIC → TRAVAIL EN FILE → zip:farmer → FICHIER ZIP
 * ============================================================================
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI CE FICHIER EXISTE, EN PLUS DE MobileMoneyNumbersManagementTest
 * ----------------------------------------------------------------------------
 *
 * L'autre fichier fait Queue::fake() : il prouve qu'un travail PART, avec le bon
 * département. C'est nécessaire, mais ça ne prouve pas que le travail ABOUTIT.
 * Tout ce qui vient après le dispatch — la commande zip:farmer, sa résolution du
 * département vers la délégation, l'écriture du ZIP — restait non vérifié.
 *
 * Or c'est précisément là que se trouve le piège connu : zip:farmer fait
 * `Departement::whereName(...)->first()->delegation_id` SANS contrôle. Un test
 * qui s'arrête au dispatch ne verra jamais ce genre d'échec, parce qu'en file
 * d'attente il ne remonte à personne : l'utilisateur a simplement un fichier qui
 * ne se met jamais à jour.
 *
 * ⚠️ CES TESTS NE FONT DONC **PAS** Queue::fake(). phpunit.xml impose
 * QUEUE_CONNECTION=sync : le travail s'exécute pour de vrai, ici, et
 * zip:farmer produit réellement son fichier. C'est tout l'intérêt — et c'est
 * l'inverse de la consigne de l'autre fichier, d'où ce rappel.
 *
 * Storage::fake() intercepte l'écriture finale : rien ne part dans le vrai
 * stockage. La commande écrit aussi deux fichiers temporaires via storage_path()
 * puis les supprime elle-même.
 *
 * ----------------------------------------------------------------------------
 *  CE QUE ÇA REND VÉRIFIABLE MALGRÉ LA BASE DE DÉVELOPPEMENT
 * ----------------------------------------------------------------------------
 *
 * En local, la table `departements` est VIDE : aucune régénération ne peut
 * partir depuis un poste de développement, et la fonctionnalité semblait donc
 * ne pouvoir être validée qu'en QA. Ces tests créent leur propre département et
 * leur propre délégation, ce qui permet de valider la chaîne ENTIÈRE ici.
 *
 * Ce qui reste non couvert : la VOLUMÉTRIE. On tourne sur deux producteurs, pas
 * sur une délégation réelle. La durée du traitement, la mémoire et le timeout du
 * worker ne se mesurent qu'en QA.
 */
class MobileMoneyArchiveRegenerationTest extends TestCase
{
    use DatabaseTransactions;

    private Delegation $delegation;
    private string $departement = 'DEPT ARCHIVE TEST';

    protected function setUp(): void
    {
        parent::setUp();

        /**
         * ⚠️ DEUX PHP COEXISTENT SUR CE POSTE, ET UN SEUL SAIT FAIRE DES ZIP.
         *
         *   C:\tools\php83  (PHP 8.3.0)  -> celui du PATH, extension zip ABSENTE
         *   EnvKit          (PHP 8.3.32) -> celui qui sert le site, zip PRÉSENTE
         *
         * Un simple « php artisan test » prend donc celui du PATH, et zip:farmer
         * meurt sur « Class ZipArchive not found ». Pour exécuter réellement ces
         * tests :
         *
         *   C:\ProgramData\envkit\services\php\8.3.32\php.exe artisan test
         *
         * On SAUTE plutôt que d'échouer : sans l'extension, ces tests ne peuvent
         * rien démontrer, et un rouge ferait croire à une régression du code.
         *
         * ⚠️ CE N'EST PAS QU'UN SOUCI DE TEST. Le worker de file d'attente
         * (« php artisan horizon ») utilise lui aussi le php du PATH : lancé
         * ainsi en local, il ne pourra JAMAIS produire d'archive. En QA et en
         * production, vérifier que le PHP des workers a bien l'extension zip.
         */
        if (! class_exists(\ZipArchive::class)) {
            $this->markTestSkipped(
                "L'extension PHP « zip » est absente de cet exécutable "
                    . '(' . PHP_BINARY . '). Relancer avec le PHP d\'EnvKit.'
            );
        }

        Storage::fake();

        // ⚠️ Le lien departements -> delegations passe par « identifier », PAS par
        // la clé primaire : departements.delegation_id contient l'IDENTIFIANT
        // métier de la délégation (voir Departement::delegation() et la commande
        // zip:farmer, qui fait Delegation::where('identifier', ...)).
        $this->delegation = Delegation::factory()->create([
            'delegation_name' => 'ARCHIVETEST',
        ]);

        DB::table('departements')->insert([
            'name' => $this->departement,
            'delegation_id' => $this->delegation->identifier,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Un producteur de la délégation de test, avec un numéro au statut voulu. */
    private function producteurAvecNumero(string $phone, string $status): Farmer
    {
        $farmer = Farmer::factory()->create(['departement' => $this->departement]);

        FarmerMobileMoneyNumber::create([
            'farmer_id' => $farmer->id,
            'phone' => $phone,
            'status' => $status,
        ]);

        return $farmer;
    }

    /**
     * Le contenu du JSON contenu dans le ZIP produit par zip:farmer.
     *
     * On relit le fichier tel que l'application mobile le recevra : c'est la
     * seule lecture qui prouve quelque chose. Vérifier une variable PHP en
     * mémoire ne dirait rien de ce qui est réellement écrit.
     */
    private function producteursDeLArchive(): array
    {
        $chemin = "zip-files/farmers/{$this->delegation->delegation_name}.zip";

        $this->assertTrue(
            Storage::exists($chemin),
            "Aucune archive n'a été produite : la chaîne s'est arrêtée avant zip:farmer."
        );

        // ZipArchive travaille sur un vrai fichier : on écrit le contenu du
        // disque simulé dans un fichier temporaire pour pouvoir l'ouvrir.
        $temporaire = tempnam(sys_get_temp_dir(), 'archive') . '.zip';
        file_put_contents($temporaire, Storage::get($chemin));

        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($temporaire) === true, "Le ZIP produit est illisible.");

        $json = $zip->getFromName("{$this->delegation->delegation_name}.json");
        $zip->close();
        unlink($temporaire);

        return json_decode($json, true);
    }

    // ------------------------------------------------------------------------

    /**
     * DÉSACTIVATION — le producteur n'a plus de numéro actif, et l'archive doit
     * le dire. Un receiver_reference resté renseigné ferait payer le mobile sur
     * un numéro que le back-office vient justement de retirer.
     */
    public function test_desactiver_un_numero_produit_une_archive_sans_receiver_reference(): void
    {
        $farmer = $this->producteurAvecNumero('0700000001', FarmerMobileMoneyNumber::STATUS_ACTIVE);
        $numero = $farmer->mobileMoneyNumbers()->first();

        Livewire::test(MobileMoneyNumbers::class, ['farmer' => $farmer])
            ->call('deactivate', $numero->id);

        $ligne = collect($this->producteursDeLArchive())->firstWhere('identifier', $farmer->identifier);

        $this->assertNotNull($ligne, "Le producteur n'apparaît pas dans l'archive régénérée.");
        $this->assertNull($ligne['receiver_reference'], 'Le numéro désactivé est encore désigné comme destinataire.');
    }

    /** ACTIVATION — l'archive doit désigner le NOUVEAU numéro, pas l'ancien. */
    public function test_activer_un_numero_produit_une_archive_avec_le_nouveau_numero(): void
    {
        $farmer = $this->producteurAvecNumero('0700000001', FarmerMobileMoneyNumber::STATUS_ACTIVE);

        $nouveau = FarmerMobileMoneyNumber::create([
            'farmer_id' => $farmer->id,
            'phone' => '0500000002',
            'status' => FarmerMobileMoneyNumber::STATUS_INACTIVE,
        ]);

        Livewire::test(MobileMoneyNumbers::class, ['farmer' => $farmer])
            ->call('activate', $nouveau->id);

        $ligne = collect($this->producteursDeLArchive())->firstWhere('identifier', $farmer->identifier);

        $this->assertSame('0500000002', $ligne['receiver_reference'], "L'archive retient encore l'ancien numéro.");
    }

    /**
     * ⚠️ L'ARCHIVE COUVRE TOUTE LA DÉLÉGATION, PAS LE SEUL PRODUCTEUR MODIFIÉ.
     *
     * C'est ce qui justifie que l'unicité du travail porte sur la délégation :
     * un seul fichier est produit pour tout le monde. Ce test le rend visible —
     * sinon on pourrait croire que chaque clic ne régénère que sa propre ligne.
     */
    public function test_l_archive_contient_tous_les_producteurs_de_la_delegation(): void
    {
        $modifie = $this->producteurAvecNumero('0700000001', FarmerMobileMoneyNumber::STATUS_ACTIVE);
        $voisin = $this->producteurAvecNumero('0700000009', FarmerMobileMoneyNumber::STATUS_ACTIVE);

        Livewire::test(MobileMoneyNumbers::class, ['farmer' => $modifie])
            ->call('deactivate', $modifie->mobileMoneyNumbers()->first()->id);

        $matricules = collect($this->producteursDeLArchive())->pluck('identifier');

        $this->assertContains($modifie->identifier, $matricules->all());
        $this->assertContains(
            $voisin->identifier,
            $matricules->all(),
            "L'archive ne contient pas le voisin : elle ne couvre donc pas toute la délégation."
        );
    }

    /**
     * ⚠️ LE CAS QUI TUAIT LA COMMANDE EN SILENCE.
     *
     * zip:farmer fait `Departement::whereName(...)->first()->delegation_id` sans
     * contrôle. Avec un département absent de la table, c'est une erreur fatale
     * — invisible, puisqu'elle survient dans un worker. La garde posée dans la
     * modale doit empêcher le travail de partir du tout.
     *
     * Ici la preuve est directe : AUCUNE archive ne doit être écrite, et la
     * modale ne doit pas lever d'erreur.
     */
    public function test_un_departement_non_resolu_n_ecrit_aucune_archive_et_ne_casse_rien(): void
    {
        $farmer = Farmer::factory()->create(['departement' => 'DEPARTEMENT ABSENT DE LA TABLE']);

        FarmerMobileMoneyNumber::create([
            'farmer_id' => $farmer->id,
            'phone' => '0700000003',
            'status' => FarmerMobileMoneyNumber::STATUS_ACTIVE,
        ]);

        Livewire::test(MobileMoneyNumbers::class, ['farmer' => $farmer])
            ->call('deactivate', $farmer->mobileMoneyNumbers()->first()->id)
            ->assertOk();

        $this->assertEmpty(
            Storage::files('zip-files/farmers'),
            "Une archive a été écrite alors que le département ne se résout pas."
        );

        // Le changement de statut, lui, a bien eu lieu : la garde ne doit bloquer
        // que la régénération, pas l'action de l'utilisateur.
        $this->assertSame(
            FarmerMobileMoneyNumber::STATUS_INACTIVE,
            $farmer->mobileMoneyNumbers()->first()->status
        );
    }
}
