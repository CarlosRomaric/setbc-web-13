<?php

namespace Tests\Feature\Chargement;

use App\Http\Controllers\API\ChargementController as ApiChargementController;
use App\Models\Certification;
use App\Models\Chargement;
use App\Models\ChargementItem;
use App\Models\Sealed;
use App\Models\Storage;
use App\Services\Chargement\ConstitutionDepuisAchats;
use App\Services\Chargement\ConstitutionImpossible;
use App\Services\Chargement\SacsChargeables;
use App\Services\Chargement\SacsIndisponibles;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ============================================================================
 *  CONSTITUER UN CHARGEMENT DEPUIS LES ACHATS — LES RÈGLES
 * ============================================================================
 *
 * Ce que l'écran propose (SacsChargeables) et ce que la validation accepte
 * (ConstitutionDepuisAchats), sans passer par l'écran :
 *
 *   - la disponibilité se lit AU SAC : un achat en partie chargé reste proposé ;
 *   - les filtres se combinent ;
 *   - un sac ne part jamais dans deux chargements, même quand deux validations
 *     ou un scan se croisent ;
 *   - le chargement produit est un chargement ordinaire, lu tel quel par l'API
 *     SYDORE (le connaissement).
 */
class ConstitutionDepuisAchatsTest extends TestCase
{
    use DatabaseTransactions, DecorDepuisAchats;

    protected function setUp(): void
    {
        parent::setUp();

        $this->monterLeDecor();
    }

    private function sacs(array $filtres = [], ?string $campagne = 'en_cours'): SacsChargeables
    {
        return new SacsChargeables(
            (string) $this->coop->id,
            (string) $this->cacao->id,
            $campagne === 'en_cours' ? (string) $this->campagne->id : $campagne,
            $filtres
        );
    }

    /** Les références d'achats que les filtres laissent passer. */
    private function references(array $filtres = [], ?string $campagne = 'en_cours'): array
    {
        return collect($this->sacs($filtres, $campagne)->achats(100)->items())
            ->pluck('reference')
            ->sort()
            ->values()
            ->all();
    }

    private function constitution(): ConstitutionDepuisAchats
    {
        return app(ConstitutionDepuisAchats::class);
    }

    /** Un chargement « En attente », vide, créé par le gestionnaire (certification Bio 301). */
    private function chargementEnAttenteDuGestionnaire(array $attributs = []): Chargement
    {
        $chargement = $this->chargementScanne([], 'En attente', $this->gestionnaire);
        $chargement->update($attributs);

        return $chargement->fresh();
    }

    // ------------------------------------------------------------------------
    // ÉLIGIBILITÉ
    // ------------------------------------------------------------------------

    public function test_un_achat_en_partie_charge_reste_propose_avec_ses_seuls_sacs_libres(): void
    {
        $this->acheter($this->delegueA, ['07242500000001' => 60, '07242500000002' => 62, '07242500000003' => 64], ['reference' => 'P-PARTIEL']);
        $this->acheter($this->delegueA, ['07242500000004' => 60], ['reference' => 'P-TOUT-CHARGE']);
        $this->chargementScanne(['07242500000001', '07242500000004']);

        $achats = collect($this->sacs()->achats(100)->items())->keyBy('reference');

        $this->assertArrayNotHasKey('P-TOUT-CHARGE', $achats->all(), 'Un achat entièrement chargé ne doit plus être proposé.');
        $this->assertSame(3, $achats['P-PARTIEL']['sacs_total']);
        $this->assertSame(2, $achats['P-PARTIEL']['sacs_disponibles']);
        $this->assertSame(1, $achats['P-PARTIEL']['sacs_indisponibles']);
        $this->assertEquals(126, $achats['P-PARTIEL']['poids_disponible']);
    }

    public function test_un_sac_d_un_chargement_scanne_non_termine_n_est_pas_disponible(): void
    {
        // Règle du scan : « Scellé déjà utilisé » quel que soit le statut.
        $this->acheter($this->delegueA, ['07242500000011' => 60, '07242500000012' => 60], ['reference' => 'P-EN-COURS']);
        $scan = $this->chargementScanne(['07242500000011'], 'Démarré');

        $detail = collect($this->sacs()->detailAchat(
            (string) \App\Models\Purchase::where('reference', 'P-EN-COURS')->value('id')
        ))->keyBy('code');

        $this->assertSame(SacsChargeables::EN_COURS, $detail['07242500000011']['etat']);
        $this->assertSame($scan->reference, $detail['07242500000011']['chargement']);
        $this->assertSame(SacsChargeables::DISPONIBLE, $detail['07242500000012']['etat']);
    }

    public function test_seuls_les_achats_de_la_cooperative_et_du_produit_sont_proposes(): void
    {
        $this->acheter($this->delegueA, ['07242500000021' => 60], ['reference' => 'P-COOP']);
        $this->acheter($this->delegueVoisin, ['07242500000022' => 60], ['reference' => 'P-VOISINE']);
        $this->acheter($this->delegueA, ['07242500000023' => 60], ['reference' => 'P-CAFE', 'year' => $this->campagneCafe]);

        $this->assertSame(['P-COOP'], $this->references());
    }

    public function test_la_campagne_du_chargement_par_defaut_toutes_sur_demande(): void
    {
        $this->acheter($this->delegueA, ['07242500000031' => 60], ['reference' => 'P-EN-COURS']);
        $this->acheter($this->delegueA, ['07242500000032' => 60], ['reference' => 'P-PASSEE', 'year' => $this->campagnePassee]);

        $this->assertSame(['P-EN-COURS'], $this->references());
        $this->assertSame(['P-EN-COURS', 'P-PASSEE'], $this->references([], null));
    }

    // ------------------------------------------------------------------------
    // FILTRES
    // ------------------------------------------------------------------------

    public function test_filtrer_par_delegue(): void
    {
        $this->acheter($this->delegueA, ['07242500000041' => 60], ['reference' => 'P-A']);
        $this->acheter($this->delegueB, ['07242500000042' => 60], ['reference' => 'P-B']);

        $this->assertSame(['P-A'], $this->references(['delegue' => $this->delegueA->id]));
        $this->assertSame(['P-B'], $this->references(['delegue' => $this->delegueB->id]));

        $delegues = $this->sacs()->deleguesDisponibles()->pluck('id')->map(function ($id) {
            return (string) $id;
        })->all();
        $this->assertEqualsCanonicalizing([(string) $this->delegueA->id, (string) $this->delegueB->id], $delegues);
    }

    public function test_filtrer_par_certification(): void
    {
        $this->acheter($this->delegueA, ['07242500000051' => 60], ['reference' => 'P-BIO', 'certifications' => 'BIO 301']);
        $this->acheter($this->delegueA, ['07242500000052' => 60], ['reference' => 'P-UTZ', 'certifications' => 'UTZ']);

        $this->assertSame(['P-BIO'], $this->references(['certification' => 'BIO 301']));
        $this->assertSame(['P-UTZ'], $this->references(['certification' => 'UTZ']));
        $this->assertSame(['BIO 301', 'UTZ'], $this->sacs()->certificationsDisponibles());
    }

    public function test_seuls_les_achats_de_la_certification_du_chargement_sont_proposes(): void
    {
        $rainforest = Certification::create(['name' => 'Rainforest', 'code' => '204', 'speculation_id' => $this->cacao->id]);
        $this->acheter($this->delegueA, ['07242500000301' => 60], ['reference' => 'P-RA', 'certifications' => 'RAINFOREST']);
        $this->acheter($this->delegueA, ['07242500000302' => 60], ['reference' => 'P-RA-ESPACE', 'certifications' => ' rainforest ']);
        $this->acheter($this->delegueA, ['07242500000303' => 60], ['reference' => 'P-RA-304', 'certifications' => 'RAINFOREST 304']);
        $this->acheter($this->delegueA, ['07242500000304' => 60], ['reference' => 'P-ANCIEN-CODE', 'certifications' => 'RA 204']);
        $this->acheter($this->delegueA, ['07242500000305' => 60], ['reference' => 'P-BIO']);
        $this->acheter($this->delegueA, ['07242500000306' => 60], ['reference' => 'P-SANS', 'certifications' => null]);

        $sacs = $this->sacs()->pourLaCertification($rainforest);

        $references = collect($sacs->achats(100)->items())->pluck('reference')->sort()->values()->all();
        $this->assertSame(['P-ANCIEN-CODE', 'P-RA', 'P-RA-ESPACE'], $references, 'RAINFOREST 304 est une autre certification.');
        $this->assertSame(3, $sacs->totaux()['sacs']);
        $this->assertSame(['07242500000301', '07242500000302', '07242500000304'], array_map('strval', array_keys($sacs->sacsFiltres(100))));

        // L'ajout d'un achat d'une autre certification ne prend rien.
        $bio = \App\Models\Purchase::where('reference', 'P-BIO')->value('id');
        $this->assertSame([], $sacs->sacsDisponiblesDeLAchat((string) $bio));

        // La validation, elle, voit tous les sacs du périmètre : elle refuse avec son motif.
        $this->assertTrue($sacs->etatDesCodes(['07242500000305'])['07242500000305']['perimetre']);
    }

    public function test_un_nom_de_certification_n_est_pas_un_motif_like(): void
    {
        $joker = Certification::create(['name' => 'C_C%', 'code' => '', 'speculation_id' => $this->cacao->id]);
        $this->acheter($this->delegueA, ['07242500000311' => 60], ['reference' => 'P-JOKER', 'certifications' => 'C_C%']);
        $this->acheter($this->delegueA, ['07242500000312' => 60], ['reference' => 'P-AUTRE', 'certifications' => 'CACAO TRACABLE']);

        $references = collect($this->sacs()->pourLaCertification($joker)->achats(100)->items())->pluck('reference')->all();

        $this->assertSame(['P-JOKER'], $references);
    }

    public function test_les_filtres_se_combinent(): void
    {
        $this->acheter($this->delegueA, ['07242500000061' => 60], ['reference' => 'P-VISE', 'certifications' => 'BIO 301', 'created_at' => '2026-09-10 10:00:00']);
        $this->acheter($this->delegueA, ['07242500000062' => 60], ['reference' => 'P-MAUVAISE-DATE', 'certifications' => 'BIO 301', 'created_at' => '2026-08-01 10:00:00']);
        $this->acheter($this->delegueA, ['07242500000063' => 60], ['reference' => 'P-MAUVAISE-CERTIF', 'certifications' => 'UTZ', 'created_at' => '2026-09-10 10:00:00']);
        $this->acheter($this->delegueB, ['07242500000064' => 60], ['reference' => 'P-AUTRE-DELEGUE', 'certifications' => 'BIO 301', 'created_at' => '2026-09-10 10:00:00']);

        $filtres = [
            'delegue' => $this->delegueA->id,
            'certification' => 'BIO 301',
            'date_debut' => '2026-09-01',
            'date_fin' => '2026-09-15',
        ];

        $this->assertSame(['P-VISE'], $this->references($filtres));
        $this->assertSame(['P-VISE'], $this->references($filtres + ['reference' => 'VISE']));
        $this->assertSame([], $this->references($filtres + ['reference' => 'INTROUVABLE']));
    }

    public function test_filtrer_par_producteur_et_par_reception_au_magasin(): void
    {
        $producteur = \App\Models\Farmer::factory()->create(['identifier' => 'PRD-UNIQUE-1', 'lastname' => 'DIALLO']);
        $recu = $this->acheter($this->delegueA, ['07242500000071' => 60], ['reference' => 'P-RECU', 'farmer' => $producteur]);
        $this->acheter($this->delegueA, ['07242500000072' => 60], ['reference' => 'P-NON-RECU']);

        DB::table('verified_purchases')->insert([
            'id' => (string) Str::uuid(),
            'reference' => 'VP-1',
            'storage_id' => $this->magasin->id,
            'purchase_id' => $recu->id,
            'user_id' => $this->compte('MAGASINIER', $this->coop)->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame(['P-RECU'], $this->references(['producteur' => 'DIALLO']));
        $this->assertSame(['P-RECU'], $this->references(['producteur' => 'PRD-UNIQUE']));
        $this->assertSame(['P-RECU'], $this->references(['magasin' => $this->magasin->id]));
        $this->assertSame([], $this->references(['magasin' => $this->autreMagasin->id]));
        $this->assertSame(['P-NON-RECU'], $this->references(['magasin' => SacsChargeables::NON_RECEPTIONNE]));
    }

    public function test_les_totaux_et_tout_selectionner_ne_prennent_que_les_sacs_disponibles_filtres(): void
    {
        $this->acheter($this->delegueA, ['07242500000081' => 60, '07242500000082' => 62], ['reference' => 'P-A1']);
        $this->acheter($this->delegueA, ['07242500000083' => 64], ['reference' => 'P-A2']);
        $this->acheter($this->delegueB, ['07242500000084' => 66], ['reference' => 'P-B']);
        $this->chargementScanne(['07242500000082']);

        $service = $this->sacs(['delegue' => $this->delegueA->id]);

        $this->assertSame(['achats' => 2, 'sacs' => 2, 'poids' => 124.0], $service->totaux());
        $this->assertSame(['07242500000081', '07242500000083'], array_map('strval', array_keys($service->sacsFiltres(100))));
        $this->assertNull($service->sacsFiltres(1), 'Au-delà du plafond, rien n\'est sélectionné.');
    }

    // ------------------------------------------------------------------------
    // VALIDATION
    // ------------------------------------------------------------------------

    public function test_selectionner_un_achat_complet_cree_un_chargement_termine(): void
    {
        $achat = $this->acheter($this->delegueA, ['07242500000101' => 60, '07242500000102' => 62.5, '10242500000103' => 64], ['reference' => 'P-COMPLET']);
        $this->chargementScanne(['07242500000101']);

        $sacs = $this->sacs()->sacsDisponiblesDeLAchat((string) $achat->id);
        $this->assertSame(['07242500000102', '10242500000103'], array_map('strval', array_keys($sacs)), 'L\'achat complet = ses sacs encore disponibles.');

        $chargement = $this->constitution()->creer($this->gestionnaire, $this->entete(['quantity' => 130]), array_keys($sacs));

        $this->assertSame(ConstitutionDepuisAchats::STATUT_VALIDE, $chargement->status);
        $this->assertEquals(126.5, $chargement->load_quantity);
        $this->assertNotNull($chargement->end_chargement);
        $this->assertMatchesRegularExpression('/^CHRG-07-\d{8}-\d{2}-\d{2}$/', $chargement->reference);
        $this->assertSame((string) $this->gestionnaire->id, (string) $chargement->user_id);
        $this->assertSame((string) $this->campagne->id, (string) $chargement->year_id);
        $this->assertSame((string) $this->bio->id, (string) $chargement->certification_id);
        $this->assertSame((string) $this->magasin->id, (string) $chargement->storages()->value('storages.id'));
        $this->assertSame(['07242500000102', '10242500000103'], $this->codesDuChargement($chargement));

        $lignes = ChargementItem::where('chargement_id', $chargement->id)->get();
        $this->assertCount(2, $lignes);
        foreach ($lignes as $ligne) {
            $this->assertSame((string) $this->magasin->id, (string) $ligne->storage_id);
            $this->assertSame((string) $this->gestionnaire->id, (string) $ligne->user_id, 'Les lignes portent l\'auteur de la constitution.');
        }
    }

    public function test_un_scelle_absent_au_code_conforme_est_recree_a_la_validation(): void
    {
        $this->acheter($this->delegueA, ['07242500000111' => 60]);
        $this->assertFalse(Sealed::where('code', '07242500000111')->exists());

        $chargement = $this->constitution()->creer($this->gestionnaire, $this->entete(['quantity' => 60]), ['07242500000111']);

        $scelle = Sealed::where('code', '07242500000111')->first();
        $this->assertNotNull($scelle);
        $this->assertSame('USED', $scelle->statut);
        $this->assertNotNull($scelle->auto_created_at);
        $this->assertSame(['07242500000111'], $this->codesDuChargement($chargement));
    }

    public function test_un_scelle_absent_au_code_non_conforme_est_refuse_et_rien_n_est_ecrit(): void
    {
        // DR 99 : aucune délégation. Même règle qu'à l'achat.
        $this->acheter($this->delegueA, ['07242500000112' => 60, '99242500000113' => 60]);

        try {
            $this->constitution()->creer($this->gestionnaire, $this->entete(['quantity' => 120]), ['07242500000112', '99242500000113']);
            $this->fail('Le sac dont le scellé ne peut être recréé aurait dû être refusé.');
        } catch (SacsIndisponibles $e) {
            $this->assertSame(['99242500000113' => ConstitutionDepuisAchats::MOTIF_NON_CONFORME], $e->motifs());
        }

        $this->assertSame(0, Chargement::where('user_id', $this->gestionnaire->id)->count());
        $this->assertFalse(Sealed::where('code', '99242500000113')->exists());
        $this->assertFalse(Sealed::where('code', '07242500000112')->exists(), 'Refus avant toute écriture : pas même le scellé conforme.');
    }

    public function test_un_scelle_non_conforme_deja_en_base_se_charge(): void
    {
        // La règle ne porte que sur la RECRÉATION : un scellé présent passe.
        $this->acheter($this->delegueA, ['99242500000114' => 60]);
        Sealed::create(['code' => '99242500000114', 'statut' => 'USED']);

        $chargement = $this->constitution()->creer($this->gestionnaire, $this->entete(['quantity' => 60]), ['99242500000114']);

        $this->assertSame(['99242500000114'], $this->codesDuChargement($chargement));
    }

    public function test_selectionner_une_partie_d_un_achat_laisse_le_reste_disponible(): void
    {
        $codes = [];
        for ($i = 1; $i <= 30; $i++) {
            $codes[sprintf('072425001002%02d', $i)] = 62;
        }
        $achat = $this->acheter($this->delegueA, $codes, ['reference' => 'P-TRENTE']);

        $dix = array_slice(array_keys($codes), 0, 10);
        $sacs = $this->sacs()->sacsDisponiblesDeLAchat((string) $achat->id, $dix);
        $this->assertCount(10, $sacs);

        $chargement = $this->constitution()->creer($this->gestionnaire, $this->entete(['quantity' => 620]), array_keys($sacs));

        $this->assertCount(10, $this->codesDuChargement($chargement));
        $this->assertEquals(620, $chargement->load_quantity);

        // Les 20 autres restent proposés, pour un futur chargement.
        $ligne = collect($this->sacs()->achats(100)->items())->firstWhere('reference', 'P-TRENTE');
        $this->assertSame(20, $ligne['sacs_disponibles']);
        $this->assertSame(10, $ligne['sacs_indisponibles']);
        $this->assertEquals(1240, $ligne['poids_disponible']);
    }

    public function test_le_poids_d_un_demi_sac_est_celui_du_sac_entier(): void
    {
        // Même code dans deux achats (demi-sacs) : un seul sac, poids cumulé,
        // comme ChargementController::refresh.
        $premier = $this->acheter($this->delegueA, ['07242500000111' => 31]);
        $this->acheter($this->delegueA, ['07242500000111' => 30]);

        $sacs = $this->sacs()->sacsDisponiblesDeLAchat((string) $premier->id);
        $chargement = $this->constitution()->creer($this->gestionnaire, $this->entete(['quantity' => 61]), array_keys($sacs));

        $this->assertEquals(61, $chargement->load_quantity);
        $this->assertSame(1, ChargementItem::where('chargement_id', $chargement->id)->count());
    }

    public function test_un_sac_ne_peut_pas_etre_affecte_deux_fois(): void
    {
        $this->acheter($this->delegueA, ['07242500000121' => 60, '07242500000122' => 60]);

        $premier = $this->constitution()->creer($this->gestionnaire, $this->entete(['quantity' => 60]), ['07242500000121']);
        $avant = Chargement::count();

        try {
            $this->constitution()->creer($this->gestionnaire, $this->entete(), ['07242500000121', '07242500000122']);
            $this->fail('Un sac déjà chargé a été accepté une seconde fois.');
        } catch (SacsIndisponibles $e) {
            $this->assertSame(['07242500000121'], array_map('strval', array_keys($e->motifs())));
            $this->assertStringContainsString($premier->reference, $e->motifs()['07242500000121']);
            $this->assertStringContainsString('07242500000121', $e->getMessage());
        }

        // Tout ou rien : le sac libre n'est pas parti seul.
        $this->assertSame($avant, Chargement::count());
        $this->assertSame(1, ChargementItem::whereIn('sealed_id', Sealed::whereIn('code', ['07242500000121', '07242500000122'])->pluck('id'))->count());
    }

    public function test_un_sac_scanne_apres_l_affichage_fait_echouer_la_validation_sans_rien_ecrire(): void
    {
        $this->acheter($this->delegueA, ['07242500000131' => 60, '07242500000132' => 60]);

        // L'écran a proposé les deux sacs...
        $proposes = array_keys($this->sacs()->sacsFiltres(100));
        // ...puis le magasinier en scanne un dans un autre chargement.
        $scan = $this->chargementScanne(['07242500000132'], 'Démarré');

        try {
            $this->constitution()->creer($this->gestionnaire, $this->entete(), $proposes);
            $this->fail('La validation aurait dû être refusée.');
        } catch (SacsIndisponibles $e) {
            $this->assertSame(["déjà dans le chargement {$scan->reference}"], array_values($e->motifs()));
        }

        $this->assertSame(0, Chargement::where('user_id', $this->gestionnaire->id)->count());
    }

    public function test_une_insertion_concurrente_du_meme_scelle_annule_toute_la_validation(): void
    {
        // Le cas que la relecture ne voit pas : un scan qui insère le MÊME
        // scellé entre la relecture et l'écriture. L'index unique le refuse,
        // la validation est annulée en entier.
        $this->acheter($this->delegueA, ['07242500000141' => 60, '07242500000142' => 60]);
        $autre = $this->chargementScanne([], 'Démarré');
        $concurrent = false;

        Event::listen('eloquent.creating: ' . ChargementItem::class, function (ChargementItem $item) use ($autre, &$concurrent) {
            if ($concurrent) {
                return;
            }
            $concurrent = true;

            DB::table('chargement_items')->insert([
                'id' => (string) Str::uuid(),
                'chargement_id' => $autre->id,
                'storage_id' => $item->storage_id,
                'user_id' => $autre->user_id,
                'sealed_id' => $item->sealed_id,
                'weight' => 60,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        try {
            $this->constitution()->creer($this->gestionnaire, $this->entete(['quantity' => 120]), ['07242500000141', '07242500000142']);
            $this->fail('La violation de l\'index unique aurait dû être traduite en refus.');
        } catch (SacsIndisponibles $e) {
            $this->assertStringContainsString('entre-temps', array_values($e->motifs())[0]);
        }

        $this->assertSame(0, Chargement::where('user_id', $this->gestionnaire->id)->count(), 'Aucun chargement à moitié écrit.');
    }

    public function test_un_chargement_vide_est_refuse(): void
    {
        $this->expectException(ConstitutionImpossible::class);
        $this->expectExceptionMessage('Aucun sac sélectionné');

        $this->constitution()->creer($this->gestionnaire, $this->entete(), []);
    }

    public function test_la_tolerance_de_poids_du_scan_s_applique(): void
    {
        $this->acheter($this->delegueA, ['07242500000151' => 60, '07242500000152' => 60]);

        // 120 kg pour 110 demandés : +9 %, accepté.
        $this->assertEquals(120, $this->constitution()->creer($this->gestionnaire, $this->entete(['quantity' => 110]), ['07242500000151', '07242500000152'])->load_quantity);

        $this->acheter($this->delegueA, ['07242500000153' => 60, '07242500000154' => 60]);

        // 120 kg pour 100 demandés : +20 %, refusé.
        $this->expectException(ConstitutionImpossible::class);
        $this->expectExceptionMessage('dépasse de plus de 10 %');
        $this->constitution()->creer($this->gestionnaire, $this->entete(['quantity' => 100]), ['07242500000153', '07242500000154']);
    }

    /** Recette TC03 : 110 % pile passe, au-delà est refusé. */
    public function test_le_poids_peut_atteindre_110_pourcent_pile_pas_au_dela(): void
    {
        $this->acheter($this->delegueA, ['07242500000951' => 55, '07242500000952' => 55]);
        $this->assertEquals(110, $this->constitution()->creer($this->gestionnaire, $this->entete(['quantity' => 100]), ['07242500000951', '07242500000952'])->load_quantity);

        $this->acheter($this->delegueA, ['07242500000953' => 55, '07242500000954' => 55.5]);
        $this->expectException(ConstitutionImpossible::class);
        $this->expectExceptionMessage('au plus 110,00 kg');
        $this->constitution()->creer($this->gestionnaire, $this->entete(['quantity' => 100]), ['07242500000953', '07242500000954']);
    }

    /** Recette TC02 : 90 % pile passe, en dessous est refusé, et rien n'est écrit. */
    public function test_le_poids_doit_atteindre_90_pourcent_de_la_quantite(): void
    {
        $this->acheter($this->delegueA, ['07242500000961' => 45, '07242500000962' => 45]);
        $this->assertEquals(90, $this->constitution()->creer($this->gestionnaire, $this->entete(['quantity' => 100]), ['07242500000961', '07242500000962'])->load_quantity);

        $this->acheter($this->delegueA, ['07242500000963' => 45, '07242500000964' => 44.5]);
        $avant = Chargement::count();

        try {
            $this->constitution()->creer($this->gestionnaire, $this->entete(['quantity' => 100]), ['07242500000963', '07242500000964']);
            $this->fail('Un poids de 89,5 kg pour 100 kg demandés a été accepté.');
        } catch (ConstitutionImpossible $e) {
            $this->assertStringContainsString('inférieur de plus de 10 %', $e->getMessage());
            $this->assertStringContainsString('au moins 90,00 kg', $e->getMessage());
        }

        $this->assertSame($avant, Chargement::count());
    }

    public function test_completer_applique_aussi_le_plancher_de_poids(): void
    {
        $this->acheter($this->delegueA, ['07242500000971' => 60]);
        $enAttente = $this->chargementEnAttenteDuGestionnaire(['quantity' => 100]);

        $this->expectException(ConstitutionImpossible::class);
        $this->expectExceptionMessage('inférieur de plus de 10 %');
        $this->constitution()->completer($this->gestionnaire, $enAttente, ['07242500000971']);
    }

    /** Recette TC04 : un achat d'une autre certification bloque toute la validation. */
    public function test_une_certification_differente_bloque_la_validation(): void
    {
        $this->acheter($this->delegueA, ['07242500000981' => 60], ['reference' => 'P-BIO']);
        $this->acheter($this->delegueA, ['07242500000982' => 60], ['reference' => 'P-UTZ', 'certifications' => 'UTZ']);
        $this->acheter($this->delegueA, ['07242500000983' => 60], ['reference' => 'P-SANS', 'certifications' => null]);
        $avant = Chargement::count();

        try {
            $this->constitution()->creer($this->gestionnaire, $this->entete(['quantity' => 180]), ['07242500000981', '07242500000982', '07242500000983']);
            $this->fail('Des achats d\'une autre certification ont été chargés.');
        } catch (ConstitutionImpossible $e) {
            $this->assertStringContainsString('2 achat(s) n\'ont pas la certification du chargement (Bio 301)', $e->getMessage());
            $this->assertStringContainsString('P-SANS (sans certification), P-UTZ (UTZ)', $e->getMessage());
            $this->assertStringContainsString('Choisissez la certification du chargement', $e->getMessage());
            $this->assertStringNotContainsString('P-BIO', $e->getMessage());
        }

        $this->assertSame($avant, Chargement::count(), 'Rien n\'est écrit.');
    }

    public function test_la_certification_se_compare_sans_casse(): void
    {
        // Le mobile écrit le nom en majuscules ; la table certifications, non.
        $this->acheter($this->delegueA, ['07242500000991' => 60], ['certifications' => 'BIO 301']);
        $this->acheter($this->delegueA, ['07242500000992' => 60], ['certifications' => 'bio 301 ']);

        $chargement = $this->constitution()->creer($this->gestionnaire, $this->entete(['quantity' => 120]), ['07242500000991', '07242500000992']);

        $this->assertSame(ConstitutionDepuisAchats::STATUT_VALIDE, $chargement->status);
    }

    public function test_completer_bloque_aussi_une_certification_differente(): void
    {
        $this->acheter($this->delegueA, ['07242500000993' => 60], ['reference' => 'P-UTZ-2', 'certifications' => 'UTZ']);
        $enAttente = $this->chargementEnAttenteDuGestionnaire(['quantity' => 60]);

        $this->expectException(ConstitutionImpossible::class);
        $this->expectExceptionMessage('P-UTZ-2 (UTZ)');
        $this->constitution()->completer($this->gestionnaire, $enAttente, ['07242500000993']);
    }

    public function test_un_sac_hors_perimetre_est_refuse(): void
    {
        $this->acheter($this->delegueVoisin, ['07242500000161' => 60]);

        $this->expectException(SacsIndisponibles::class);
        $this->constitution()->creer($this->gestionnaire, $this->entete(), ['07242500000161']);
    }

    public function test_le_magasin_doit_appartenir_a_la_cooperative(): void
    {
        $this->acheter($this->delegueA, ['07242500000171' => 60]);
        $magasinVoisin = Storage::factory()->forAgribusiness($this->coopVoisine)->create();

        $this->expectException(ValidationException::class);
        $this->constitution()->creer($this->gestionnaire, $this->entete(['storage_id' => $magasinVoisin->id]), ['07242500000171']);
    }

    public function test_un_compte_sans_la_permission_est_refuse_par_le_service(): void
    {
        $this->acheter($this->delegueA, ['07242500000181' => 60]);
        $admin = $this->compteAvecRole('ADMIN. COOPERATIVE', $this->coop);

        $this->expectException(AuthorizationException::class);
        $this->constitution()->creer($admin, $this->entete(), ['07242500000181']);
    }

    public function test_une_cooperative_non_ouverte_est_refusee_par_le_service(): void
    {
        $this->acheter($this->delegueA, ['07242500000182' => 60]);
        $this->ouvrirAuChargementDepuisAchats($this->coop, false);

        $this->expectException(AuthorizationException::class);
        $this->constitution()->creer($this->gestionnaire, $this->entete(), ['07242500000182']);
    }

    // ------------------------------------------------------------------------
    // COMPLÉTER UN CHARGEMENT « EN ATTENTE »
    // ------------------------------------------------------------------------

    public function test_completer_un_chargement_en_attente_vide(): void
    {
        $this->acheter($this->delegueA, ['07242500000191' => 60, '07242500000192' => 60]);
        $enAttente = $this->chargementScanne([], 'En attente', $this->gestionnaire);
        $enAttente->update(['quantity' => 120]);

        $chargement = $this->constitution()->completer($this->gestionnaire, $enAttente, ['07242500000191', '07242500000192']);

        $this->assertSame($enAttente->reference, $chargement->reference);
        $this->assertSame(ConstitutionDepuisAchats::STATUT_VALIDE, $chargement->status);
        $this->assertEquals(120, $chargement->load_quantity);
        $this->assertSame(['07242500000191', '07242500000192'], $this->codesDuChargement($chargement));
    }

    public function test_un_chargement_demarre_termine_ou_d_un_autre_auteur_ne_se_complete_pas(): void
    {
        $this->acheter($this->delegueA, ['07242500000201' => 60]);
        $service = $this->constitution();

        $demarre = $this->chargementScanne([], 'Démarré', $this->gestionnaire);
        $termine = $this->chargementScanne([], 'Terminé', $this->gestionnaire);
        $dAutrui = $this->chargementScanne([], 'En attente');

        $this->assertStringContainsString('Démarré', $service->motifNonCompletable($this->gestionnaire, $demarre));
        $this->assertStringContainsString('Terminé', $service->motifNonCompletable($this->gestionnaire, $termine));
        $this->assertStringContainsString('Seul le gestionnaire', $service->motifNonCompletable($this->gestionnaire, $dAutrui));

        foreach ([$demarre, $termine, $dAutrui] as $chargement) {
            try {
                $service->completer($this->gestionnaire, $chargement, ['07242500000201']);
                $this->fail("Le chargement « {$chargement->status} » a été complété.");
            } catch (ConstitutionImpossible $e) {
                $this->assertSame(0, ChargementItem::where('chargement_id', $chargement->id)->count());
            }
        }
    }

    // ------------------------------------------------------------------------
    // CONNAISSEMENT ET HISTORIQUE
    // ------------------------------------------------------------------------

    /**
     * Le connaissement est établi hors de SETBC, à partir de ce que l'API
     * SYDORE expose : les chargements « Terminé » (chargements-sidore) et leurs
     * sacs (chargements-items-sidore). Les chargements constitués depuis les
     * achats doivent y figurer, au même format, et pouvoir être choisis
     * ensemble.
     */
    public function test_les_chargements_constitues_sont_exposes_a_sydore_pour_le_connaissement(): void
    {
        $achat = $this->acheter($this->delegueA, ['07242500000211' => 60, '07242500000212' => 62], ['reference' => 'P-SYDORE', 'certifications' => 'UTZ']);
        $this->acheter($this->delegueB, ['07242500000213' => 64]);

        // Achat UTZ : le chargement doit être UTZ (certification bloquante).
        $utz = Certification::create(['name' => 'UTZ', 'code' => '203', 'speculation_id' => $this->cacao->id]);
        $premier = $this->constitution()->creer($this->gestionnaire, $this->entete(['quantity' => 122, 'certification_id' => $utz->id]), ['07242500000211', '07242500000212']);
        $second = $this->constitution()->creer($this->gestionnaire, $this->entete(['quantity' => 64]), ['07242500000213']);

        $partenaire = $this->compteAvecRole('PARTNER', $this->coop);
        $api = new ApiChargementController();

        foreach ([$premier, $second] as $chargement) {
            $reponse = $api->sidore($this->requeteDe($partenaire, ['reference' => $chargement->reference]))->getData(true);

            $this->assertCount(1, $reponse['chargements'], "{$chargement->reference} n'est pas exposé à SYDORE.");
            $this->assertEquals($chargement->load_quantity, $reponse['chargements'][0]['quantite_chargee']);
            $this->assertSame(ChargementItem::where('chargement_id', $chargement->id)->count(), $reponse['chargements'][0]['nombre_sacs']);
            $this->assertSame($this->coop->reference, $reponse['chargements'][0]['fournisseur_id']);
        }

        $sacs = $api->items($this->requeteDe($partenaire, ['code_chargement' => $premier->reference]))->getData(true)['chargements_items'];
        $sacs = collect($sacs)->keyBy('code_scelle');

        $this->assertEqualsCanonicalizing(['07242500000211', '07242500000212'], $sacs->keys()->map(function ($code) {
            return (string) $code;
        })->all());
        $this->assertSame('P-SYDORE', $sacs['07242500000211']['reference_setbc']);
        $this->assertSame($achat->farmer->identifier, $sacs['07242500000211']['producteur_id']);
        $this->assertSame('203', $sacs['07242500000211']['certification_id']);
        $this->assertEquals(62, $sacs['07242500000212']['poids_sac']);
    }

    public function test_les_chargements_existants_ne_sont_pas_modifies(): void
    {
        $this->acheter($this->delegueA, ['07242500000221' => 60, '07242500000222' => 62, '07242500000223' => 64]);
        $historique = $this->chargementScanne(['07242500000221', '07242500000222']);
        $avant = [
            'chargement' => DB::table('chargements')->where('id', $historique->id)->first(),
            'lignes' => DB::table('chargement_items')->where('chargement_id', $historique->id)->orderBy('id')->get(),
        ];

        $this->constitution()->creer($this->gestionnaire, $this->entete(['quantity' => 64]), ['07242500000223']);

        try {
            $this->constitution()->creer($this->gestionnaire, $this->entete(), ['07242500000221']);
        } catch (SacsIndisponibles $e) {
            // attendu : le sac appartient au chargement historique
        }

        $this->assertEquals($avant['chargement'], DB::table('chargements')->where('id', $historique->id)->first());
        $this->assertEquals($avant['lignes'], DB::table('chargement_items')->where('chargement_id', $historique->id)->orderBy('id')->get());
    }

    private function requeteDe($user, array $parametres): Request
    {
        $requete = Request::create('/api/v1/chargements-sidore', 'GET', $parametres);
        $requete->setUserResolver(function () use ($user) {
            return $user;
        });

        return $requete;
    }
}
