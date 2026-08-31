<?php

namespace Tests\Feature\Ccc;

use App\Models\CccAgrementState;
use App\Services\Ccc\CccReader;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeCccReader;
use Tests\TestCase;

/**
 * ============================================================================
 *  « À BLANC » DOIT VOULOIR DIRE À BLANC
 * ============================================================================
 *
 * La commande annonce « n'écrire nulle part ». Ce test vérifie qu'elle tient
 * parole — et il existe parce qu'elle ne la tenait PAS.
 *
 * Le rafraîchissement du miroir écrit : c'est sa raison d'être. Sauter la seule
 * création des demandes ne suffisait donc pas à rendre le passage inoffensif. Un
 * « --dry-run » laissait derrière lui des milliers de lignes de miroir, et
 * surtout des DÉCISIONS DÉFINITIVES — un doublon écarté pour de bon, `traite_le`
 * posé — prises au cours d'une exécution censée ne rien changer.
 *
 * En production, cela aurait retiré des agréments de la file sans que personne
 * ne l'ait demandé, au cours d'un passage réputé sans effet. C'est le genre de
 * promesse qu'on ne peut pas se permettre d'à-peu-près : si « à blanc » n'est
 * pas fiable, plus personne n'ose l'utiliser pour observer la production.
 */
class MarcheABlancTest extends TestCase
{
    use DatabaseTransactions;

    /** @var FakeCccReader */
    private $reader;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        config(['ccc.verifier_push' => false]);

        $this->reader = new FakeCccReader();
        $this->app->instance(CccReader::class, $this->reader);
    }

    public function test_la_marche_a_blanc_n_ecrit_aucune_ligne_de_miroir(): void
    {
        $this->reader->ajouterAgrementAccorde('SC070965')
            ->ajouterOperateur('SC070965')
            ->ajouterGerant('SC070965');

        $this->artisan('ccc:import-agrements', ['--dry-run' => true, '--campaign' => 2026]);

        $this->assertSame(0, CccAgrementState::count(), 'Une marche à blanc ne doit rien laisser dans le miroir.');
    }

    /**
     * Le cas qui faisait le plus de dégâts : un redépôt écarté DÉFINITIVEMENT
     * (`traite_le` posé) au cours d'un passage censé ne rien changer.
     */
    public function test_la_marche_a_blanc_ne_prend_aucune_decision_definitive(): void
    {
        $this->reader->ajouterOperateur('SC070965')->ajouterGerant('SC070965');
        $this->reader->ajouterAgrementAccorde('SC070965', [
            'Agrement_id' => '2026-SC070965-2024', 'camp_encours' => 2024,
            'DATE_demande' => '2026-01-01 10:00:00',
        ]);
        $this->reader->ajouterAgrementAccorde('SC070965', [
            'Agrement_id' => '2026-SC070965-2025', 'camp_encours' => 2025,
            'DATE_demande' => '2026-08-01 10:00:00',
        ]);

        $this->artisan('ccc:import-agrements', ['--dry-run' => true, '--campaign' => 2026]);

        $this->assertSame(0, CccAgrementState::whereNotNull('traite_le')->count());
        $this->assertSame(0, CccAgrementState::count());
    }

    /** L'amorçage à blanc non plus ne doit rien laisser. */
    public function test_un_amorcage_a_blanc_n_ecrit_rien(): void
    {
        $this->reader->ajouterAgrementAccorde('SC070965')->ajouterAgrementAccorde('SC070966');

        $this->artisan('ccc:import-agrements', [
            '--dry-run' => true, '--bootstrap' => true, '--campaign' => 2026,
        ]);

        $this->assertSame(0, CccAgrementState::count());
    }

    /**
     * Le contre-test, sans lequel le précédent ne prouve rien : hors marche à
     * blanc, l'amorçage DOIT bel et bien écrire.
     */
    public function test_hors_marche_a_blanc_l_amorcage_ecrit_bien(): void
    {
        $this->reader->ajouterAgrementAccorde('SC070965')->ajouterAgrementAccorde('SC070966');

        $this->artisan('ccc:import-agrements', ['--bootstrap' => true, '--campaign' => 2026]);

        $this->assertSame(2, CccAgrementState::count());
    }
}
