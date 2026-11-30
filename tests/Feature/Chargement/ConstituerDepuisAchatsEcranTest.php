<?php

namespace Tests\Feature\Chargement;

use App\Http\Livewire\Chargement\ChargementTable;
use App\Http\Livewire\Chargement\ConstituerDepuisAchats;
use App\Models\Certification;
use App\Models\Chargement;
use App\Services\Chargement\ConstitutionDepuisAchats;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  L'ÉCRAN « CONSTITUER DEPUIS LES ACHATS »
 * ============================================================================
 *
 * Qui y entre, et ce que le gestionnaire y fait : sélectionner un achat entier
 * ou quelques sacs, retirer par sac, par achat ou par délégué, valider. Le
 * résumé (sacs, poids, écart) doit suivre chaque geste.
 *
 * Les règles de fond (disponibilité, concurrence, tolérance) sont couvertes par
 * ConstitutionDepuisAchatsTest ; ici on vérifie que l'écran les relaie.
 */
class ConstituerDepuisAchatsEcranTest extends TestCase
{
    use DatabaseTransactions, DecorDepuisAchats;

    protected function setUp(): void
    {
        parent::setUp();

        $this->monterLeDecor();
    }

    private function ecran(array $parametres = [])
    {
        return Livewire::actingAs($this->gestionnaire)->test(ConstituerDepuisAchats::class, $parametres);
    }

    /** Un nouvel écran avec l'en-tête du chargement déjà rempli. */
    private function ecranPret(float $quantite = 5000)
    {
        return $this->ecran()
            ->set('speculation', (string) $this->cacao->id)
            ->set('certification', (string) $this->bio->id)
            ->set('storage_id', (string) $this->magasin->id)
            ->set('quantity', $quantite);
    }

    // ------------------------------------------------------------------------
    // ACCÈS
    // ------------------------------------------------------------------------

    public function test_le_gestionnaire_de_chargement_ouvre_la_page(): void
    {
        $this->actingAs($this->gestionnaire)
            ->get(route('backend.chargements.depuis-achats'))
            ->assertOk()
            ->assertSee('Constituer un chargement depuis les achats');
    }

    public function test_les_profils_sans_la_permission_sont_refuses(): void
    {
        foreach (['ADMIN. COOPERATIVE', 'MAGASINIER', 'DELEGUE'] as $role) {
            $compte = $this->compteAvecRole($role, $this->coop);

            $this->actingAs($compte)
                ->get(route('backend.chargements.depuis-achats'))
                ->assertForbidden();

            Livewire::actingAs($compte)->test(ConstituerDepuisAchats::class)->assertForbidden();
        }
    }

    public function test_le_seeder_donne_la_permission_au_seul_role_adg_et_peut_etre_rejoue(): void
    {
        \App\Models\Role::firstOrCreate(['name' => 'ADMIN. COOPERATIVE']);

        $this->seed(\Database\Seeders\ChargementDepuisAchatsPermissionSeeder::class);
        $this->seed(\Database\Seeders\ChargementDepuisAchatsPermissionSeeder::class);

        $permissions = \App\Models\Permission::with('roles')
            ->where('name', \App\Support\ChargementDepuisAchatsAccess::PERMISSION)
            ->get();

        $this->assertCount(1, $permissions);
        $this->assertSame(['ADG'], $permissions->first()->roles->pluck('name')->unique()->values()->all());
    }

    public function test_un_compte_sans_cooperative_est_refuse_meme_avec_la_permission(): void
    {
        $sansCoop = $this->gestionnaireDeChargement();
        $sansCoop->update(['agribusiness_id' => null]);

        Livewire::actingAs($sansCoop->fresh())->test(ConstituerDepuisAchats::class)->assertForbidden();
    }

    public function test_une_cooperative_non_ouverte_est_refusee_meme_avec_la_permission(): void
    {
        $this->ouvrirAuChargementDepuisAchats($this->coop, false);
        $vide = $this->chargementScanne([], 'En attente', $this->gestionnaire);

        $this->actingAs($this->gestionnaire)
            ->get(route('backend.chargements.depuis-achats'))
            ->assertForbidden();

        Livewire::actingAs($this->gestionnaire)->test(ConstituerDepuisAchats::class)->assertForbidden();

        $this->actingAs($this->gestionnaire);
        $table = new ChargementTable();
        $actions = collect($table->columns())->first(fn ($colonne) => $colonne->text() === 'Actions');
        $ligne = $table->query()->whereKey($vide->id)->first();

        $this->assertStringNotContainsString('Compléter depuis les achats', (string) $actions->formatted($ligne, $actions));
    }

    /**
     * ========================================================================
     *  ⚠️ LA PAGE /chargements NE PROPOSE PLUS « CONSTITUER DEPUIS LES ACHATS »
     * ========================================================================
     *
     * Ce bouton ouvrait l'ecran SANS chargement, c'est-a-dire en mode creation :
     * on saisissait l'en-tete et on choisissait les sacs d'un seul geste. Le
     * parcours retenu passe desormais par « Nouveau chargement », puis par
     * l'action « Completer depuis les achats » proposee sur la ligne du
     * chargement encore vide — celle que garde le test suivant.
     *
     * ⚠️ CE TEST NE PROUVE PAS QUE LE MODE CREATION EST FERME. La route accepte
     * toujours d'etre appelee sans chargement et reste joignable par son URL
     * pour qui detient la permission. Retirer le bouton est un choix de
     * parcours, pas une fermeture d'acces : les deux ne doivent pas etre
     * confondus, sans quoi on croira le chemin verrouille alors qu'il ne l'est
     * pas.
     */
    public function test_la_page_des_chargements_ne_propose_plus_de_constituer_depuis_les_achats(): void
    {
        $html = Livewire::actingAs($this->gestionnaire)
            ->test(\App\Http\Livewire\Chargement\Index::class)
            ->lastRenderedDom;

        $this->assertStringNotContainsString('Constituer depuis les achats', $html);

        // ⚠️ ON NE VERIFIE PAS ICI LA PRESENCE DE « Nouveau chargement ». Ce
        // bouton depend de la permission CHARGEMENT AJOUT, qui vit EN BASE et
        // n'est pas accordee au decor de ce test : l'affirmer rendrait ce test
        // rouge pour une raison qui n'a rien a voir avec ce qu'il mesure.
    }

    public function test_le_bouton_completer_n_apparait_que_sur_un_chargement_en_attente_vide_de_son_auteur(): void
    {
        $this->acheter($this->delegueA, ['07242500000301' => 60]);
        $vide = $this->chargementScanne([], 'En attente', $this->gestionnaire);
        $demarre = $this->chargementScanne(['07242500000301'], 'En attente', $this->gestionnaire);
        $dAutrui = $this->chargementScanne([], 'En attente');

        $this->actingAs($this->gestionnaire);
        $table = new ChargementTable();
        $actions = collect($table->columns())->first(function ($colonne) {
            return $colonne->text() === 'Actions';
        });

        $boutons = function (Chargement $chargement) use ($table, $actions) {
            $ligne = $table->query()->whereKey($chargement->id)->first();

            return (string) $actions->formatted($ligne, $actions);
        };

        $this->assertStringContainsString('Compléter depuis les achats', $boutons($vide));
        $this->assertStringNotContainsString('Compléter depuis les achats', $boutons($demarre));
        $this->assertStringNotContainsString('Compléter depuis les achats', $boutons($dAutrui));
    }

    public function test_ouvrir_un_chargement_non_completable_est_refuse(): void
    {
        $termine = $this->chargementScanne([], 'Terminé', $this->gestionnaire);

        $this->ecran(['chargement' => (string) $termine->id])->assertForbidden();
    }

    // ------------------------------------------------------------------------
    // SÉLECTIONNER, RETIRER
    // ------------------------------------------------------------------------

    public function test_selectionner_un_achat_complet_met_a_jour_le_resume(): void
    {
        $achat = $this->acheter($this->delegueA, ['07242500000311' => 60, '07242500000312' => 62, '07242500000313' => 64]);
        $this->chargementScanne(['07242500000313']);

        $ecran = $this->ecranPret(200)->call('ajouterAchat', (string) $achat->id);

        $resume = $ecran->viewData('resume');
        $this->assertSame(2, $resume['sacs'], 'Seuls les sacs encore disponibles de l\'achat sont ajoutés.');
        $this->assertEquals(122, $resume['poids']);
        $this->assertEquals(78, $resume['ecart']);
        $this->assertCount(1, $resume['achats']);
        $this->assertCount(1, $resume['delegues']);
    }

    public function test_selectionner_quelques_sacs_depuis_le_detail(): void
    {
        $codes = [];
        for ($i = 1; $i <= 12; $i++) {
            $codes[sprintf('072425000032%02d', $i)] = 50;
        }
        $achat = $this->acheter($this->delegueA, $codes);

        $ecran = $this->ecranPret()
            ->call('ouvrirAchat', (string) $achat->id)
            ->set('coches', ['07242500003201', '07242500003202', '07242500003203'])
            ->call('ajouterCoches');

        $this->assertSame(3, $ecran->viewData('resume')['sacs']);
        $this->assertEquals(150, $ecran->viewData('resume')['poids']);
        $this->assertSame([], $ecran->get('coches'));

        // « Tout cocher » ne propose que les 9 sacs encore libres.
        $ecran->call('cocherTout');
        $this->assertCount(9, $ecran->get('coches'));
        $this->assertNotContains('07242500003201', $ecran->get('coches'));
    }

    public function test_retirer_un_sac_un_achat_ou_un_delegue(): void
    {
        $achatA1 = $this->acheter($this->delegueA, ['07242500000331' => 60, '07242500000332' => 60]);
        $achatA2 = $this->acheter($this->delegueA, ['07242500000333' => 60]);
        $achatB = $this->acheter($this->delegueB, ['07242500000334' => 70]);

        $ecran = $this->ecranPret()
            ->call('ajouterAchat', (string) $achatA1->id)
            ->call('ajouterAchat', (string) $achatA2->id)
            ->call('ajouterAchat', (string) $achatB->id);
        $this->assertSame(4, $ecran->viewData('resume')['sacs']);
        $this->assertEquals(250, $ecran->viewData('resume')['poids']);

        $ecran->call('retirerSac', '07242500000331');
        $this->assertSame(3, $ecran->viewData('resume')['sacs']);
        $this->assertEquals(190, $ecran->viewData('resume')['poids']);

        $ecran->call('retirerAchat', (string) $achatA2->id);
        $this->assertSame(2, $ecran->viewData('resume')['sacs']);

        $ecran->call('retirerDelegue', (string) $this->delegueB->id);
        $this->assertSame(1, $ecran->viewData('resume')['sacs']);
        $this->assertEquals(60, $ecran->viewData('resume')['poids']);
        $this->assertSame([(string) $this->delegueA->id], array_map('strval', array_keys($ecran->viewData('resume')['delegues'])));
    }

    public function test_selectionner_tous_les_resultats_filtres(): void
    {
        $this->acheter($this->delegueA, ['07242500000341' => 60, '07242500000342' => 60]);
        $this->acheter($this->delegueB, ['07242500000343' => 60]);

        $ecran = $this->ecranPret()
            ->set('delegue', (string) $this->delegueA->id)
            ->call('selectionnerTousLesResultats');

        $this->assertEqualsCanonicalizing(
            ['07242500000341', '07242500000342'],
            array_map('strval', array_keys($ecran->viewData('selection')))
        );
    }

    public function test_la_case_d_en_tete_coche_les_achats_filtres_puis_on_les_ajoute(): void
    {
        $achatA1 = $this->acheter($this->delegueA, ['07242500000401' => 60, '07242500000402' => 60]);
        $achatA2 = $this->acheter($this->delegueA, ['07242500000403' => 60]);
        $this->acheter($this->delegueB, ['07242500000404' => 60]);

        $ecran = $this->ecranPret()
            ->set('delegue', (string) $this->delegueA->id)
            ->set('tousCoches', true);

        $this->assertEqualsCanonicalizing([(string) $achatA1->id, (string) $achatA2->id], $ecran->get('achatsCoches'));
        $this->assertSame([], $ecran->viewData('selection'), 'Cocher n\'ajoute rien tant qu\'on n\'a pas cliqué sur « Ajouter ».');

        $ecran->call('ajouterAchatsCoches');

        $this->assertEqualsCanonicalizing(
            ['07242500000401', '07242500000402', '07242500000403'],
            array_map('strval', array_keys($ecran->viewData('selection')))
        );
        $this->assertSame([], $ecran->get('achatsCoches'));
        $this->assertFalse($ecran->get('tousCoches'));
    }

    public function test_tout_cocher_couvre_toutes_les_pages_sauf_les_achats_deja_selectionnes(): void
    {
        $achats = [];
        for ($i = 1; $i <= ConstituerDepuisAchats::PAR_PAGE + 2; $i++) {
            $achats[] = $this->acheter($this->delegueA, [sprintf('072425000042%02d', $i) => 10]);
        }

        $ecran = $this->ecranPret()
            ->call('ajouterAchat', (string) $achats[0]->id)
            ->set('tousCoches', true);

        $this->assertCount(ConstituerDepuisAchats::PAR_PAGE + 1, $ecran->get('achatsCoches'));
        $this->assertNotContains((string) $achats[0]->id, $ecran->get('achatsCoches'));
    }

    public function test_decocher_une_ligne_n_ajoute_que_les_achats_restes_coches(): void
    {
        $garde = $this->acheter($this->delegueA, ['07242500000411' => 60]);
        $this->acheter($this->delegueA, ['07242500000412' => 60]);

        $ecran = $this->ecranPret()->set('tousCoches', true);
        $this->assertCount(2, $ecran->get('achatsCoches'));

        $ecran->set('achatsCoches', [(string) $garde->id]);
        $this->assertFalse($ecran->get('tousCoches'), 'Une ligne décochée : la liste n\'est plus « tout cochée ».');

        $ecran->call('ajouterAchatsCoches');

        $this->assertSame(['07242500000411'], array_map('strval', array_keys($ecran->viewData('selection'))));
    }

    public function test_changer_un_filtre_decoche_les_achats(): void
    {
        $this->acheter($this->delegueA, ['07242500000421' => 60]);

        $ecran = $this->ecranPret()->set('tousCoches', true);
        $this->assertCount(1, $ecran->get('achatsCoches'));

        $ecran->set('delegue', (string) $this->delegueB->id);

        $this->assertSame([], $ecran->get('achatsCoches'));
        $this->assertFalse($ecran->get('tousCoches'));
    }

    public function test_un_achat_hors_perimetre_coche_a_la_main_n_ajoute_rien(): void
    {
        $voisin = $this->acheter($this->delegueVoisin, ['07242500000431' => 60]);

        $ecran = $this->ecranPret()
            ->set('achatsCoches', [(string) $voisin->id])
            ->call('ajouterAchatsCoches');

        $this->assertSame([], $ecran->viewData('selection'));
    }

    public function test_un_sac_au_scelle_non_recreable_est_ecarte_a_l_ajout_et_signale_dans_le_detail(): void
    {
        $achat = $this->acheter($this->delegueA, ['07242500000441' => 60, '99242500000442' => 60]);

        $ecran = $this->ecranPret()->call('ajouterAchat', (string) $achat->id);

        $this->assertSame(['07242500000441'], array_map('strval', array_keys($ecran->viewData('selection'))));

        $ecran->call('ouvrirAchat', (string) $achat->id)
            ->assertSee('code non conforme')
            ->call('cocherTout');
        $this->assertSame([], $ecran->get('coches'), '« Tout cocher » ne propose pas un sac qui ne peut pas être chargé.');
    }

    public function test_le_resume_liste_chaque_scelle_avec_son_poids(): void
    {
        $achat = $this->acheter($this->delegueA, ['07242500000451' => 61.5, '07242500000452' => 58]);

        $ecran = $this->ecranPret()->call('ajouterAchat', (string) $achat->id);

        $scelles = collect($ecran->viewData('scellesSelectionnes'))->pluck('poids', 'code')->mapWithKeys(function ($poids, $code) {
            return [(string) $code => $poids];
        })->all();
        $this->assertEquals(['07242500000451' => 61.5, '07242500000452' => 58], $scelles);
        $ecran->assertSeeInOrder(['07242500000451', '61,50', '07242500000452', '58,00']);
    }

    public function test_le_brouillon_survit_au_rechargement_de_la_page(): void
    {
        $achat = $this->acheter($this->delegueA, ['07242500000351' => 60]);
        $this->ecranPret(60)->call('ajouterAchat', (string) $achat->id);

        $recharge = $this->ecran();

        $this->assertSame((string) $this->cacao->id, (string) $recharge->get('speculation'));
        $this->assertSame(1, $recharge->viewData('resume')['sacs']);
    }

    public function test_seuls_les_achats_de_la_certification_du_chargement_sont_proposes(): void
    {
        $this->acheter($this->delegueA, ['07242500000362' => 60], ['reference' => 'P-BIO']);
        $utz = $this->acheter($this->delegueA, ['07242500000361' => 60], ['reference' => 'P-UTZ', 'certifications' => 'UTZ']);

        $ecran = $this->ecranPret(60);
        $this->assertSame(['P-BIO'], collect($ecran->viewData('achats')->items())->pluck('reference')->all());

        // Même forcé à la main, l'achat UTZ n'entre pas dans un chargement Bio 301.
        $ecran->call('ajouterAchat', (string) $utz->id);
        $this->assertSame(0, $ecran->viewData('resume')['sacs']);
    }

    public function test_sans_certification_aucun_achat_n_est_propose(): void
    {
        $this->acheter($this->delegueA, ['07242500000363' => 60]);

        $ecran = $this->ecran()->set('speculation', (string) $this->cacao->id);

        $this->assertNull($ecran->viewData('achats'));
        $ecran->assertSee('Choisissez un produit et une certification');
    }

    public function test_changer_la_certification_apres_la_selection_avertit_du_refus(): void
    {
        $utz = Certification::create(['name' => 'UTZ', 'code' => '203', 'speculation_id' => $this->cacao->id]);
        $achat = $this->acheter($this->delegueA, ['07242500000361' => 60]);

        $ecran = $this->ecranPret(60)
            ->call('ajouterAchat', (string) $achat->id)
            ->set('certification', (string) $utz->id);

        $this->assertSame(1, $ecran->viewData('resume')['sacs'], 'Le brouillon est gardé.');
        $this->assertSame([], $ecran->viewData('achats')->items(), 'Plus aucun achat Bio proposé.');
        $this->assertStringContainsString('certification différente', implode(' ', $ecran->viewData('resume')['avertissements']));
        $this->assertStringContainsString('la validation sera refusée', implode(' ', $ecran->viewData('resume')['avertissements']));
    }

    // ------------------------------------------------------------------------
    // VALIDER
    // ------------------------------------------------------------------------

    public function test_valider_cree_le_chargement_et_vide_le_brouillon(): void
    {
        $achat = $this->acheter($this->delegueA, ['07242500000371' => 60, '07242500000372' => 62]);

        $this->ecranPret(122)
            ->call('ajouterAchat', (string) $achat->id)
            ->call('valider')
            ->assertRedirect(route('backend.chargements.index'));

        $chargement = Chargement::where('user_id', $this->gestionnaire->id)->firstOrFail();
        $this->assertSame(ConstitutionDepuisAchats::STATUT_VALIDE, $chargement->status);
        $this->assertSame(['07242500000371', '07242500000372'], $this->codesDuChargement($chargement));

        $this->assertSame(0, $this->ecran()->viewData('resume')['sacs'], 'Le brouillon est vidé après validation.');
    }

    public function test_un_sac_pris_entre_temps_est_nomme_et_retire_du_brouillon(): void
    {
        $achat = $this->acheter($this->delegueA, ['07242500000381' => 60, '07242500000382' => 60]);

        $ecran = $this->ecranPret(120)->call('ajouterAchat', (string) $achat->id);
        $scan = $this->chargementScanne(['07242500000382'], 'Démarré');

        $ecran->call('valider')->assertNoRedirect();

        $this->assertSame(["déjà dans le chargement {$scan->reference}"], array_values($ecran->get('refuses')));
        $this->assertSame(['07242500000382'], array_map('strval', array_keys($ecran->get('refuses'))));
        $this->assertSame(['07242500000381'], array_map('strval', array_keys($ecran->viewData('selection'))));
        $this->assertSame(0, Chargement::where('user_id', $this->gestionnaire->id)->count());
    }

    public function test_valider_sans_sac_est_refuse(): void
    {
        $this->ecranPret()->call('valider')->assertNoRedirect();

        $this->assertSame(0, Chargement::where('user_id', $this->gestionnaire->id)->count());
    }

    public function test_completer_un_chargement_en_attente_depuis_l_ecran(): void
    {
        $achat = $this->acheter($this->delegueA, ['07242500000391' => 60]);
        $enAttente = $this->chargementScanne([], 'En attente', $this->gestionnaire);
        $enAttente->update(['quantity' => 60]);

        $this->ecran(['chargement' => (string) $enAttente->id])
            ->call('ajouterAchat', (string) $achat->id)
            ->call('valider')
            ->assertRedirect(route('backend.chargements.index'));

        $this->assertSame(ConstitutionDepuisAchats::STATUT_VALIDE, $enAttente->fresh()->status);
        $this->assertSame(['07242500000391'], $this->codesDuChargement($enAttente));
    }
}
