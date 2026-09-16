<?php

namespace Tests\Unit\Ccc;

use App\Services\Ccc\LinkedServerCccReader;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Mockery;
use Tests\TestCase;

/**
 * ============================================================================
 *  LA REQUÊTE ENVOYÉE AU SERVEUR LIÉ
 * ============================================================================
 *
 * Ce lecteur est le seul endroit du projet où une requête SQL voyage sous forme
 * de CHAÎNE DE CARACTÈRES. C'est imposé par OPENQUERY, qui expédie sa requête
 * telle quelle à la machine distante — et qui, en contrepartie, interdit les
 * paramètres liés, c'est-à-dire le mécanisme habituel de protection contre les
 * injections SQL.
 *
 * Ces tests vérifient donc ce que personne d'autre ne peut vérifier :
 *
 *   1. les apostrophes sont doublées EXACTEMENT une fois. Trop peu, la requête
 *      est cassée ; trop, SQL Server la refuse. Aucun test d'intégration ne
 *      pourrait le voir sans un vrai serveur lié derrière un VPN ;
 *   2. un code opérateur qui n'est pas strictement alphanumérique est REFUSÉ,
 *      et non échappé. C'est la liste blanche qui protège réellement.
 *
 * On se contente de capturer la requête produite : rien n'est exécuté, aucune
 * connexion n'est ouverte.
 */
class LinkedServerCccReaderTest extends TestCase
{
    /** @var array<int, string> Les requêtes que le lecteur a voulu exécuter. */
    private $requetes = [];

    /** @var LinkedServerCccReader */
    private $reader;

    protected function setUp(): void
    {
        parent::setUp();

        $this->requetes = [];

        $connexion = Mockery::mock(ConnectionInterface::class);
        $connexion->shouldReceive('select')->andReturnUsing(function ($sql) {
            $this->requetes[] = $sql;

            return [];
        });

        DB::shouldReceive('connection')->andReturn($connexion);

        $this->reader = new LinkedServerCccReader('sqlsrv_ccc', 'DATA-VM-2.CAFECACAO.CI');
    }

    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    /** Le nom du serveur lié contient des points : sans crochets, SQL Server le découperait. */
    public function test_le_serveur_lie_est_toujours_entre_crochets(): void
    {
        $this->reader->agrementsCampagne(2026);

        $this->assertStringContainsString("OPENQUERY([DATA-VM-2.CAFECACAO.CI], '", $this->requetes[0]);
    }

    /** La campagne est bien poussée dans la requête DISTANTE, donc filtrée là-bas. */
    public function test_le_filtre_de_campagne_part_sur_le_serveur_distant(): void
    {
        $this->reader->agrementsCampagne(2026);

        $this->assertStringContainsString('CAM_CODE = 2026', $this->requetes[0]);
        $this->assertStringContainsString('SYDORE.dbo.agrement_op', $this->requetes[0]);
    }

    /**
     * ⚠️ La colonne 18 d'OPERATEURS (PHOTO) est un LOB « image ». Un SELECT *
     * la ferait traverser le lien pour chaque opérateur, sans que personne ne
     * s'en serve.
     */
    public function test_on_ne_fait_jamais_select_etoile_sur_les_operateurs(): void
    {
        $this->reader->operateurs(['SC070965']);

        $requete = $this->requetes[0];

        $this->assertStringContainsString('SICOPS.dbo.OPERATEURS', $requete);
        $this->assertStringNotContainsString('SELECT * FROM SICOPS', $requete);
        $this->assertStringNotContainsString('PHOTO', $requete);
    }

    /**
     * Le doublement des apostrophes doit se produire EXACTEMENT une fois.
     *
     * Le code opérateur voyage dans un littéral SQL : il doit apparaître entouré
     * de deux apostrophes doublées (''SC070965''). Quatre signifieraient un
     * double échappement, et SQL Server refuserait la requête.
     */
    public function test_les_apostrophes_sont_doublees_exactement_une_fois(): void
    {
        $this->reader->operateurs(['SC070965']);

        $requete = $this->requetes[0];

        $this->assertStringContainsString("IN (''SC070965'')", $requete);
        $this->assertStringNotContainsString("''''SC070965", $requete);
    }

    /** Idem pour les littéraux écrits dans la requête distante elle-même. */
    public function test_les_litteraux_de_la_requete_distante_sont_echappes_une_fois(): void
    {
        $this->reader->gerants(['SC070965'], 2026);

        $requete = $this->requetes[0];

        // La requête distante écarte les liens dont l'identifiant de gérant est
        // vide ou à zéro : « NOT IN ('', '0') ». Une fois placée dans le
        // littéral d'OPENQUERY, chaque apostrophe est doublée UNE fois, ce qui
        // donne « NOT IN ('''', ''0'') ».
        //
        // Cette assertion visait auparavant « <> ''0'' ». Le test n'a pas suivi
        // quand la condition est devenue un NOT IN (commit 77bf8ca4, pour écarter
        // aussi l'identifiant vide) : il cherchait un opérateur qui n'existe plus.
        // Ce qu'il vérifie, lui, n'a pas changé d'un pouce.
        $this->assertStringContainsString("NOT IN ('''', ''0'')", $requete);

        // Doublées DEUX fois, les mêmes littéraux donneraient ceci. SQL Server
        // refuserait la requête, et aucun test d'intégration ne le verrait sans
        // un vrai serveur lié derrière un VPN.
        $this->assertStringNotContainsString("''''0''''", $requete);
        $this->assertStringNotContainsString("''''''''", $requete);
    }

    /**
     * ⚠️ LE test le plus important du fichier.
     *
     * Un code opérateur n'est jamais échappé « au mieux » : s'il ne correspond
     * pas à la liste blanche, il est REFUSÉ. Une valeur venue d'une base de
     * données n'est pas pour autant digne de confiance — elle a bien été saisie
     * par quelqu'un, quelque part.
     *
     * @dataProvider codesMalveillantsOuCorrompus
     */
    public function test_un_code_operateur_non_alphanumerique_est_refuse(string $code): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->reader->operateurs([$code]);
    }

    public function codesMalveillantsOuCorrompus(): array
    {
        return [
            'apostrophe' => ["SC07'96"],
            'fin de littéral et injection' => ["SC0709'); DROP TABLE OPERATEURS--"],
            'commentaire SQL' => ['SC0709--'],
            'point-virgule' => ['SC0709;'],
            'espace' => ['SC 070965'],
            'trop long' => ['SC0709651234567890'],
            'tiret' => ['SC-070965'],
            'pourcent' => ['SC0709%'],
        ];
    }

    /** Une liste vide ne doit produire aucune requête : rien à demander. */
    public function test_une_liste_de_codes_vide_ne_declenche_aucune_requete(): void
    {
        $this->reader->operateurs([]);
        $this->reader->gerants([], 2026);

        $this->assertSame([], $this->requetes);
    }

    /**
     * L'argument d'OPENQUERY est un littéral plafonné à 8 000 caractères : les
     * grandes listes de codes doivent être découpées en lots.
     */
    public function test_les_grandes_listes_sont_decoupees_en_lots(): void
    {
        $codes = [];

        for ($i = 0; $i < 450; $i++) {
            $codes[] = 'SC'.str_pad((string) $i, 6, '0', STR_PAD_LEFT);
        }

        $this->reader->operateurs($codes);

        $this->assertCount(3, $this->requetes, '450 codes = 3 lots de 200 au plus.');

        foreach ($this->requetes as $requete) {
            $this->assertLessThan(8000, strlen($requete), 'Un littéral OPENQUERY dépasse la limite.');
        }
    }

    /** Les doublons ne sont demandés qu'une fois. */
    public function test_les_codes_en_double_sont_dedoublonnes(): void
    {
        $this->reader->operateurs(['SC070965', 'SC070965', 'SC070966']);

        $this->assertSame(1, substr_count($this->requetes[0], "''SC070965''"));
    }
}
