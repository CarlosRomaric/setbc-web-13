<?php

namespace Tests\Feature\Chargement;

use App\Jobs\ExportChargementItemDataJob;
use App\Models\Chargement;
use App\Models\ChargementItem;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ============================================================================
 *  EXPORTER TOUT UN CHARGEMENT — ET RIEN DE PLUS
 * ============================================================================
 *
 * L'extraction des éléments d'un chargement imposait une période, et cette
 * période était forcée à SEPT JOURS : la date de fin était calculée à « début
 * + 7 jours » et le champ était en lecture seule. Un chargement étalé sur trois
 * semaines demandait donc trois extractions, à recoller à la main.
 *
 * La période a d'abord été rendue facultative, puis RETIRÉE tout à fait : un
 * chargement est déjà un périmètre arrêté, et découper son contenu par date de
 * saisie ne répond à aucune question métier. L'extraction porte donc toujours
 * sur le chargement entier.
 *
 * ----------------------------------------------------------------------------
 *  🐞 CE QUE CES TESTS PROTÈGENT VRAIMENT
 * ----------------------------------------------------------------------------
 *
 * Retirer les dates n'était pas anodin. Elles bornaient la requête par effet de
 * bord, et masquaient un défaut de périmètre : le filtre sur le chargement — et
 * le cloisonnement par coopérative écrit dans le même « if » — ne s'appliquait
 * QUE si un chargement_id était présent. Ce chargement_id vient de la session ;
 * une session vide donne null, et le classeur partait alors avec TOUS les
 * éléments de chargement de la base.
 *
 * Tant que les dates étaient obligatoires, le dégât restait borné à une semaine.
 * Sans elles, c'est la base entière. D'où le test du chargement absent, qui est
 * le vrai sujet de ce fichier : une restriction qui DISPARAÎT ne se remarque pas
 * à l'usage, puisque tout fonctionne — en trop large.
 *
 * ⚠️ AUCUN TEST NE POSE DE SESSION. C'est délibéré : le job tourne dans un
 * worker de queue, où il n'y en a pas. Tout ce dont il a besoin doit voyager
 * dans ses propres paramètres.
 */
class ChargementItemExportTest extends TestCase
{
    use DatabaseTransactions, DecorDepuisAchats;

    private Chargement $chargement;
    private User $gerant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->monterLeDecor();

        // Un chargement de la coopérative, avec trois sacs.
        $this->acheter($this->delegueA, [
            '0724000000001' => 60,
            '0724000000002' => 60,
            '0724000000003' => 60,
        ]);

        $this->chargement = $this->chargementScanne([
            '0724000000001',
            '0724000000002',
            '0724000000003',
        ]);

        // Un sac chargé il y a un mois : hors de toute fenêtre de sept jours.
        // ⚠️ IL RESTE LE CŒUR DU DÉCOR. Tant qu'il sort dans le fichier, on sait
        // qu'aucune borne temporelle ne s'est réintroduite quelque part.
        $this->daterLeSac('0724000000003', now()->subMonth());

        $this->gerant = $this->compte('COOPERATIVE', $this->coop);
    }

    // ------------------------------------------------------------------------
    // LE MONTAGE
    // ------------------------------------------------------------------------

    /** Repositionne dans le temps la ligne de chargement portant ce code. */
    private function daterLeSac(string $code, $date): void
    {
        $ligne = ChargementItem::whereHas('sealed', function ($q) use ($code) {
            $q->where('code', $code);
        })->firstOrFail();

        // update() passerait par les timestamps automatiques d'Eloquent, qui
        // réécriraient created_at : on écrit donc la colonne directement.
        DB::table('chargement_items')->where('id', $ligne->id)->update(['created_at' => $date]);
    }

    /**
     * Les scellés présents dans le classeur que produiraient ces critères.
     *
     * @return array|null null quand le job refuse d'exporter quoi que ce soit.
     */
    private function scellesDuFichier(?User $demandeur, $chargementId): ?array
    {
        $job = new ExportChargementItemDataJob(
            [
                'userId' => $demandeur ? $demandeur->id : null,
                'chargement_id' => $chargementId,
            ],
            'destinataire@example.test',
            'fichier-de-test'
        );

        $lignes = $job->donnees();

        if ($lignes === null) {
            return null;
        }

        return array_map('trim', array_column($lignes, 'scellé'));
    }

    // ------------------------------------------------------------------------
    // LE CHARGEMENT ENTIER, TOUJOURS
    // ------------------------------------------------------------------------

    public function test_le_fichier_contient_tout_le_chargement(): void
    {
        $scelles = $this->scellesDuFichier($this->gerant, $this->chargement->id);

        // Les trois sacs, y compris celui d'il y a un mois.
        $this->assertCount(3, $scelles);
        $this->assertContains(
            '0724000000003',
            $scelles,
            "Le sac le plus ancien doit sortir : aucune borne temporelle ne s'applique plus."
        );
    }

    /**
     * ⚠️ LE JOB N'ACCEPTE PLUS DE DATES DU TOUT.
     *
     * Ce test ne regarde pas un résultat mais une SIGNATURE, et c'est voulu :
     * tant qu'un paramètre de date subsiste, un appelant peut le remplir et
     * produire un fichier partiel que rien, à la lecture, ne distinguerait d'un
     * fichier complet. Le seul moyen sûr de fermer ce chemin est qu'il n'existe
     * pas.
     */
    public function test_le_job_n_expose_aucune_borne_temporelle(): void
    {
        $parametres = (new \ReflectionMethod(ExportChargementItemDataJob::class, '__construct'))
            ->getParameters();

        $noms = array_map(fn ($p) => $p->getName(), $parametres);

        $this->assertSame(['queryChargementItem', 'email', 'filename'], $noms);

        foreach (['startDate', 'endDate'] as $disparu) {
            $this->assertFalse(
                property_exists(ExportChargementItemDataJob::class, $disparu),
                "La propriete {$disparu} doit avoir disparu du job."
            );
        }
    }

    /**
     * La fenêtre d'export ne demande plus qu'une adresse.
     */
    public function test_la_fenetre_ne_propose_plus_de_periode(): void
    {
        foreach (['startDate', 'endDate', 'dateError'] as $disparu) {
            $this->assertFalse(
                property_exists(\App\Http\Livewire\ChargementItem\ChargementItemExcel::class, $disparu),
                "La propriete {$disparu} doit avoir disparu de la fenetre d'export."
            );
        }
    }

    // ------------------------------------------------------------------------
    // LE PÉRIMÈTRE — CE QUE LES DATES MASQUAIENT
    // ------------------------------------------------------------------------

    public function test_sans_chargement_cible_rien_n_est_exporte(): void
    {
        // Le cas d'une session vide. Avant, le filtre disparaissait et le
        // fichier emportait toute la base.
        $this->assertNull(
            $this->scellesDuFichier($this->gerant, null),
            "Sans chargement ciblé, le job ne doit RIEN exporter."
        );

        $this->assertNull($this->scellesDuFichier($this->gerant, ''));
    }

    public function test_une_cooperative_n_exporte_pas_le_chargement_d_une_autre(): void
    {
        $gerantVoisin = $this->compte('COOPERATIVE', $this->coopVoisine);

        // null, et non un fichier vide : le chargement est hors du périmètre,
        // l'export est REFUSÉ — aucun mail ne part.
        $this->assertNull(
            $this->scellesDuFichier($gerantVoisin, $this->chargement->id),
            "Le chargement d'une autre coopérative ne doit pas être exporté."
        );
    }

    // ------------------------------------------------------------------------
    // LE PÉRIMÈTRE DE CHAQUE PROFIL — celui de l'écran des chargements
    // ------------------------------------------------------------------------
    //
    // Le job ne réécrit plus la règle : il la demande à ChargementListService.
    // Ces tests vérifient que le fichier suit bien le tableau des profils.

    /**
     * LE DÉFAUT CORRIGÉ : un compte DELEGATION n'était borné à RIEN.
     *
     * L'ancienne règle « filtrer sur la coopérative SI le compte en a une » ne
     * s'appliquait pas à lui (il n'a pas de coopérative) : il pouvait extraire
     * le chargement de n'importe quelle région.
     */
    public function test_une_delegation_exporte_les_chargements_de_sa_region(): void
    {
        $delegation = $this->compteSansCooperative('DELEGATION', ['delegation_id' => $this->coop->delegation_id]);

        $this->assertCount(3, $this->scellesDuFichier($delegation, $this->chargement->id));
    }

    public function test_une_delegation_n_exporte_pas_le_chargement_d_une_autre_region(): void
    {
        $autreRegion = \App\Models\Delegation::factory()->create();
        $delegation = $this->compteSansCooperative('DELEGATION', ['delegation_id' => $autreRegion->id]);

        $this->assertNull(
            $this->scellesDuFichier($delegation, $this->chargement->id),
            "Un compte régional ne doit pas exporter le chargement d'une autre délégation."
        );
    }

    /** Le Conseil est NATIONAL : il exporte le chargement de n'importe quelle coopérative. */
    public function test_le_conseil_exporte_n_importe_quel_chargement(): void
    {
        $conseil = $this->compteSansCooperative('CONSEIL');

        $this->assertCount(3, $this->scellesDuFichier($conseil, $this->chargement->id));
    }

    /** Demandeur inconnu : pas de périmètre calculable, donc rien — surtout pas « tout ». */
    public function test_sans_demandeur_rien_n_est_exporte(): void
    {
        $this->assertNull($this->scellesDuFichier(null, $this->chargement->id));
    }

    /** Un compte ni régional, ni national, ni rattaché à une coopérative. */
    private function compteSansCooperative(string $type, array $attributs = []): User
    {
        return User::factory()->create(array_merge([
            'type' => $type,
            'agribusiness_id' => null,
        ], $attributs))->fresh();
    }

    public function test_un_chargement_vide_ne_rend_aucune_ligne(): void
    {
        $vide = $this->chargementScanne([], 'En attente');

        $this->assertSame([], $this->scellesDuFichier($this->gerant, $vide->id));
    }

    // ------------------------------------------------------------------------
    // « JE N'AI JAMAIS REÇU LE FICHIER »
    // ------------------------------------------------------------------------
    //
    // Des coopératives ne recevaient rien, sans aucun message d'erreur. Les
    // tests qui suivent couvrent chacune des causes trouvées.

    /**
     * Un scellé chargé dont on ne retrouve pas l'achat.
     *
     * Avant, la ligne était fabriquée par une chaîne « ->purchaseItem->first()
     * ->purchase->farmer » sans filet : ce seul scellé levait « Attempt to read
     * property on null », et le fichier ENTIER était perdu — pour tout le monde,
     * à chaque tentative.
     */
    public function test_un_scelle_sans_achat_ne_fait_pas_tomber_le_fichier(): void
    {
        // '0724000009999' n'a jamais été acheté : chargementScanne() crée le
        // scellé, mais aucune ligne d'achat ne porte ce code. Le sac acheté est
        // NEUF : un scellé ne peut figurer que dans un seul chargement (clé
        // unique), et ceux du décor sont déjà pris.
        $this->acheter($this->delegueA, ['0724000000021' => 60]);
        $chargement = $this->chargementScanne(['0724000000021', '0724000009999']);

        $job = new ExportChargementItemDataJob(
            ['userId' => $this->gerant->id, 'chargement_id' => $chargement->id],
            'destinataire@example.test',
            'fichier-de-test'
        );

        $lignes = $job->donnees();

        $this->assertCount(2, $lignes, 'Les deux sacs doivent sortir, y compris le sac orphelin.');

        $orphelin = collect($lignes)->first(function ($ligne) {
            return trim($ligne['scellé']) === '0724000009999';
        });

        $this->assertNotNull($orphelin);
        $this->assertSame('', $orphelin['Producteur'], 'Le producteur introuvable laisse une cellule vide.');
        $this->assertSame('', $orphelin['Délégué']);
    }

    /**
     * LE NOMBRE DE REQUÊTES NE DOIT PAS GRANDIR AVEC LE CHARGEMENT.
     *
     * C'était la cause principale : quatre requêtes de plus PAR LIGNE (achats
     * du scellé, achat, producteur, délégué). Un gros chargement dépassait
     * alors la minute accordée par la file commune et le job était tué.
     *
     * On compare deux chargements de tailles différentes : avec le
     * préchargement, ils coûtent le même nombre de requêtes.
     */
    public function test_le_cout_en_requetes_ne_depend_pas_du_nombre_de_sacs(): void
    {
        $this->acheter($this->delegueA, [
            '0724000000011' => 60, '0724000000012' => 60, '0724000000013' => 60,
            '0724000000014' => 60, '0724000000015' => 60, '0724000000016' => 60,
        ]);

        $petit = $this->chargementScanne(['0724000000011']);
        $grand = $this->chargementScanne([
            '0724000000012', '0724000000013', '0724000000014', '0724000000015', '0724000000016',
        ]);

        $this->assertSame(
            $this->requetesPourExporter($petit->id),
            $this->requetesPourExporter($grand->id),
            'Un sac de plus ne doit coûter aucune requête de plus.'
        );
    }

    /** Le nombre de requêtes SQL que coûte la fabrication des lignes. */
    private function requetesPourExporter($chargementId): int
    {
        $job = new ExportChargementItemDataJob(
            ['userId' => $this->gerant->id, 'chargement_id' => $chargementId],
            'destinataire@example.test',
            'fichier-de-test'
        );

        DB::flushQueryLog();
        DB::enableQueryLog();

        $job->donnees();

        $nombre = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $nombre;
    }

    /**
     * Le réglage de la file.
     *
     * Sur la file commune (60 s, 3 tentatives), un export long était tué puis
     * rejoué deux fois à l'identique, pour rien. Ce test regarde un réglage et
     * non un résultat : c'est le réglage qui décidait du sort du fichier.
     */
    public function test_le_job_part_sur_la_file_des_exports(): void
    {
        $job = new ExportChargementItemDataJob(['chargement_id' => 'x'], 'a@example.test', 'f');

        $this->assertSame('exports', $job->queue, 'File dédiée « exports » (600 s), pas la file commune (60 s).');

        // Quatre essais ESPACÉS de 2, 10 et 30 minutes : la cause réelle du
        // 23/10 était une panne de mail passagère. Trois essais à la suite
        // tombaient tous dans la même panne.
        $this->assertSame(4, $job->tries);
        $this->assertSame([120, 600, 1800], $job->backoff);

        // Le délai doit rester sous le « retry_after » de redis, sinon un
        // second worker reprendrait le job pendant que le premier travaille,
        // et le demandeur recevrait deux fichiers.
        $this->assertLessThan(config('queue.connections.redis.retry_after'), $job->timeout);
        $this->assertLessThanOrEqual(600, $job->timeout, 'Le superviseur « exports » coupe à 600 s.');
    }

    /**
     * De bout en bout : un vrai classeur, joint à un vrai mail.
     *
     * Le mailer de test est « array » (phpunit.xml) : il garde les messages au
     * lieu de les envoyer, ce qui permet de vérifier la pièce jointe.
     */
    public function test_le_classeur_part_bien_par_mail(): void
    {
        $job = new ExportChargementItemDataJob(
            ['userId' => $this->gerant->id, 'chargement_id' => $this->chargement->id],
            'destinataire@example.test',
            'document-du-chargement'
        );

        $job->handle();

        $messages = $this->messagesEnvoyes();
        $this->assertCount(1, $messages);

        $message = $messages[0];
        $this->assertContains('destinataire@example.test', $this->adresses($message->getTo()));

        $pieces = array_values($message->getAttachments());

        $this->assertCount(1, $pieces);
        $this->assertSame('document-du-chargement.xlsx', $pieces[0]->getFilename());

        // Un .xlsx est une archive ZIP : elle commence par « PK ».
        $this->assertStringStartsWith('PK', $pieces[0]->getBody());

        // Le poids est un NOMBRE dans le classeur : sur du texte, la SOMME
        // d'Excel répondrait 0. On relit la pièce jointe avec PhpSpreadsheet,
        // un lecteur indépendant de celui qui l'a écrite.
        $copie = tempnam(sys_get_temp_dir(), 'piece') . '.xlsx';
        file_put_contents($copie, $pieces[0]->getBody());
        $feuille = \PhpOffice\PhpSpreadsheet\IOFactory::load($copie)->getActiveSheet();
        @unlink($copie);

        $this->assertSame(
            \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC,
            $feuille->getCell('A2')->getDataType(),
            'La quantité chargée doit être une cellule numérique.'
        );
        $this->assertEquals(60, $feuille->getCell('A2')->getValue());

        // Et le fichier temporaire n'est pas resté sur le disque. On ne regarde
        // que les fichiers de CET export : le dossier en contient d'autres.
        $restes = array_filter(
            \Illuminate\Support\Facades\Storage::disk('local')->files('exports'),
            function ($fichier) {
                return \Illuminate\Support\Str::startsWith($fichier, 'exports/document-du-chargement-');
            }
        );
        $this->assertSame([], array_values($restes));
    }

    /**
     * UN ÉCHEC DOIT ÊTRE ANNONCÉ AU DEMANDEUR.
     *
     * Sans failed(), l'utilisateur voyait « votre fichier est en cours de
     * préparation », puis plus rien. C'est exactement la plainte reçue.
     */
    public function test_un_echec_previent_le_demandeur(): void
    {
        $job = new ExportChargementItemDataJob(
            ['chargement_id' => $this->chargement->id],
            'destinataire@example.test',
            'document-du-chargement'
        );

        $job->failed(new \RuntimeException('délai dépassé'));

        $messages = $this->messagesEnvoyes();
        $this->assertCount(1, $messages);
        $this->assertContains('destinataire@example.test', $this->adresses($messages[0]->getTo()));
        $this->assertStringContainsString("n'a pas abouti", $messages[0]->getSubject());
    }

    /**
     * UN REFUS DOIT ÊTRE ANNONCÉ, LUI AUSSI.
     *
     * Le job refuse un chargement hors du périmètre du demandeur. Se taire
     * reproduisait exactement la plainte d'origine : « fichier en cours de
     * préparation », puis plus rien. Il écrit donc au demandeur — sans
     * classeur joint.
     */
    public function test_un_refus_previent_le_demandeur_sans_fichier(): void
    {
        $gerantVoisin = $this->compte('COOPERATIVE', $this->coopVoisine);

        $job = new ExportChargementItemDataJob(
            ['userId' => $gerantVoisin->id, 'chargement_id' => $this->chargement->id],
            'voisin@example.test',
            'document-du-chargement'
        );

        $job->handle();

        $messages = $this->messagesEnvoyes();
        $this->assertCount(1, $messages);
        $this->assertContains('voisin@example.test', $this->adresses($messages[0]->getTo()));
        $this->assertStringContainsString("n'a pas abouti", $messages[0]->getSubject());

        $pieces = $messages[0]->getAttachments();
        $this->assertSame([], $pieces, 'Un refus ne joint aucun classeur.');
    }

    /**
     * Les messages retenus par le mailer « array » de la suite de tests.
     * Laravel 9 : transport Symfony, qui garde des SentMessage ; on rend les
     * e-mails d'origine (Symfony\Component\Mime\Email).
     */
    private function messagesEnvoyes(): array
    {
        return \Illuminate\Support\Facades\Mail::getSymfonyTransport()->messages()
            ->map(function ($envoye) {
                return $envoye->getOriginalMessage();
            })
            ->values()
            ->all();
    }

    /** @param  \Symfony\Component\Mime\Address[]  $destinataires */
    private function adresses(array $destinataires): array
    {
        return array_map(function ($adresse) {
            return $adresse->getAddress();
        }, $destinataires);
    }

    // ------------------------------------------------------------------------
    // LA FENÊTRE D'EXPORT
    // ------------------------------------------------------------------------

    /**
     * Une adresse invalide est refusée DANS LA FENÊTRE.
     *
     * rules() existait mais n'était jamais appelée : l'adresse partait telle
     * quelle et le mail se perdait. L'utilisateur doit l'apprendre tant qu'il a
     * encore la fenêtre sous les yeux.
     */
    public function test_la_fenetre_refuse_une_adresse_invalide(): void
    {
        \Illuminate\Support\Facades\Queue::fake();

        \Livewire\Livewire::actingAs($this->gerant)
            ->test(\App\Http\Livewire\ChargementItem\ChargementItemExcel::class, [
                'queryChargementItem' => ['userId' => $this->gerant->id, 'chargement_id' => $this->chargement->id],
                'referenceChargement' => 'REF-TEST',
            ])
            ->set('email', 'coop.exemple.com')
            ->call('exportSelected')
            // Message commun à toutes les fenêtres d'export
            // (Concerns\ValidatesExportEmail).
            ->assertSet('emailError', 'Veuillez renseigner une adresse email valide');

        \Illuminate\Support\Facades\Queue::assertNothingPushed();
    }

    public function test_la_fenetre_n_annonce_pas_un_fichier_sans_chargement(): void
    {
        \Illuminate\Support\Facades\Queue::fake();

        \Livewire\Livewire::actingAs($this->gerant)
            ->test(\App\Http\Livewire\ChargementItem\ChargementItemExcel::class, [
                'queryChargementItem' => ['userId' => $this->gerant->id, 'chargement_id' => null],
                'referenceChargement' => 'REF-TEST',
            ])
            ->set('email', 'coop@example.test')
            ->call('exportSelected');

        \Illuminate\Support\Facades\Queue::assertNothingPushed();
    }

    /**
     * LA FENÊTRE VÉRIFIE LE PÉRIMÈTRE AVANT D'ANNONCER UN FICHIER.
     *
     * Le gérant d'une autre coopérative obtient une erreur TOUT DE SUITE, au
     * lieu de « votre fichier est en cours de préparation » suivi d'un refus
     * par mail. Aucun job ne part.
     */
    public function test_la_fenetre_refuse_un_chargement_hors_perimetre(): void
    {
        \Illuminate\Support\Facades\Queue::fake();

        $gerantVoisin = $this->compte('COOPERATIVE', $this->coopVoisine);

        \Livewire\Livewire::actingAs($gerantVoisin)
            ->test(\App\Http\Livewire\ChargementItem\ChargementItemExcel::class, [
                'queryChargementItem' => ['userId' => $gerantVoisin->id, 'chargement_id' => $this->chargement->id],
                'referenceChargement' => 'REF-TEST',
            ])
            ->set('email', 'voisin@example.test')
            ->call('exportSelected');

        \Illuminate\Support\Facades\Queue::assertNothingPushed();
    }

    public function test_la_fenetre_envoie_le_job_sur_la_file_des_exports(): void
    {
        \Illuminate\Support\Facades\Queue::fake();

        \Livewire\Livewire::actingAs($this->gerant)
            ->test(\App\Http\Livewire\ChargementItem\ChargementItemExcel::class, [
                'queryChargementItem' => ['userId' => $this->gerant->id, 'chargement_id' => $this->chargement->id],
                'referenceChargement' => 'REF-TEST',
            ])
            ->set('email', ' coop@example.test ')
            ->call('exportSelected');

        \Illuminate\Support\Facades\Queue::assertPushedOn('exports', ExportChargementItemDataJob::class, function ($job) {
            // L'espace saisie par mégarde autour de l'adresse a été retirée.
            return $job->email === 'coop@example.test';
        });
    }

    /**
     * UN userId FORGÉ DANS LE NAVIGATEUR EST IGNORÉ.
     *
     * Les critères de la fenêtre sont une propriété publique Livewire : le
     * navigateur peut les réécrire. Un gérant qui y plaçait l'identifiant d'un
     * compte national exportait avec les droits de ce compte. Le job doit
     * partir avec l'identité du compte CONNECTÉ, quoi que dise la charge.
     */
    public function test_la_fenetre_impose_l_identite_du_compte_connecte(): void
    {
        \Illuminate\Support\Facades\Queue::fake();

        $conseil = $this->compteSansCooperative('CONSEIL');

        \Livewire\Livewire::actingAs($this->gerant)
            ->test(\App\Http\Livewire\ChargementItem\ChargementItemExcel::class, [
                // Ce que le navigateur prétend : « je suis le Conseil ».
                'queryChargementItem' => ['userId' => $conseil->id, 'chargement_id' => $this->chargement->id],
                'referenceChargement' => 'REF-TEST',
            ])
            ->set('email', 'coop@example.test')
            ->call('exportSelected');

        \Illuminate\Support\Facades\Queue::assertPushed(ExportChargementItemDataJob::class, function ($job) {
            return $job->queryChargementItem['userId'] === $this->gerant->id;
        });
    }
}
