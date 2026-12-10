<?php

namespace Tests\Unit\Mcp;

use App\Services\Mcp\Sql\ReadGuard;
use App\Services\Mcp\Sql\SecretRedactor;
use App\Services\Mcp\Sql\SqlLexer;
use App\Services\Mcp\Sql\SqlRefused;
use App\Services\Mcp\Sql\WriteGuard;
use PHPUnit\Framework\TestCase;

/**
 * Les contrôles lexicaux des requêtes de Claude (seconde barrière, la première
 * étant les droits des comptes SQL). Cas repris des tests sqlcheck / writecheck
 * du serveur du Mac mini, plus les pièges propres à un découpage lexical.
 */
class SqlGuardsTest extends TestCase
{
    // ---------------------------------------------------------------- lexer

    public function test_le_lexer_ignore_commentaires_et_chaines()
    {
        $tokens = SqlLexer::tokenize("SELECT 'DELETE ''x''' /* DROP /* imbriqué */ TABLE */ -- EXEC\n, [a]]b], N'é' FROM t");
        $words = array_column(array_filter($tokens, function ($t) {
            return $t['type'] === SqlLexer::WORD;
        }), 'upper');

        $this->assertSame(['SELECT', 'FROM', 'T'], array_values($words));
        $this->assertSame("DELETE 'x'", $tokens[1]['value']);
        $this->assertSame('a]b', $tokens[3]['value']);
    }

    /** @dataProvider nonFermes */
    public function test_le_lexer_refuse_ce_qui_n_est_pas_ferme($sql)
    {
        $this->expectException(SqlRefused::class);
        SqlLexer::tokenize($sql);
    }

    public function nonFermes(): array
    {
        return [
            'chaîne' => ["SELECT 'abc"],
            'commentaire' => ['SELECT 1 /* abc'],
            'commentaire imbriqué' => ['SELECT 1 /* a /* b */'],
            'crochet' => ['SELECT [abc'],
        ];
    }

    // ---------------------------------------------------------------- lecture

    /** @dataProvider lecturesAcceptees */
    public function test_lectures_acceptees($sql, $personal = false)
    {
        $this->assertSame($sql, ReadGuard::check($sql, $personal));
    }

    public function lecturesAcceptees(): array
    {
        return [
            'simple' => ['SELECT COUNT(*) FROM purchases'],
            'point-virgule final' => ['SELECT id FROM purchases;'],
            'schéma setbc_ci' => ['SELECT p.id FROM setbc_ci.purchases p WITH (NOLOCK) WHERE p.created_at >= \'2026-11-01\''],
            'CTE' => ['WITH t AS (SELECT farmer_id, COUNT(*) n FROM purchases GROUP BY farmer_id) SELECT TOP 10 farmer_id, n FROM t ORDER BY n DESC'],
            'jointures et sous-requête' => ['SELECT a.name, (SELECT COUNT(*) FROM farmers f WHERE f.agribusiness_id = a.id) n FROM agribusinesses a'],
            'mot interdit dans une chaîne' => ["SELECT id FROM chargements WHERE reference = 'DELETE FROM x; EXEC y'"],
            'mot interdit en commentaire' => ["SELECT id FROM chargements -- DROP TABLE x\n"],
            'colonne deleted_at' => ['SELECT id FROM purchases WHERE deleted_at IS NULL'],
            'pagination OFFSET FETCH' => ['SELECT id FROM purchases ORDER BY id OFFSET 10 ROWS FETCH NEXT 10 ROWS ONLY'],
            'multiplication' => ['SELECT total_weight * price FROM purchases'],
            'structure' => ['SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = \'farmers\''],
            'données perso avec la permission' => ['SELECT lastname, phone FROM farmers', true],
            'SELECT * sans données perso' => ['SELECT * FROM chargements'],
            // Liste blanche (pentest V1) : ce qui doit continuer de passer
            'jointure par virgule' => ['SELECT p.id FROM purchases p, sealeds s WHERE s.purchase_id = p.id'],
            'CTE avec colonnes' => ['WITH t (f, n) AS (SELECT farmer_id, COUNT(*) FROM purchases GROUP BY farmer_id) SELECT f, n FROM t'],
            'deux CTE' => ['WITH a AS (SELECT id FROM chargements), b AS (SELECT id FROM sealeds) SELECT COUNT(*) FROM a JOIN b ON a.id = b.id'],
            'OPENJSON' => ["SELECT j.value FROM chargements c CROSS APPLY OPENJSON('[1,2]') j"],
            'TRIM FROM' => ["SELECT TRIM('x' FROM reference) FROM chargements"],
            'sys.tables' => ['SELECT name FROM sys.tables'],
            'sous-requête dans IN' => ['SELECT id FROM purchases WHERE farmer_id IN (SELECT id FROM quota_farmers)'],
            'table entre crochets avec schéma' => ['SELECT COUNT(*) FROM [setbc_ci].[purchases]'],
            'APPLY sur sous-requête' => ['SELECT c.id, x.n FROM chargements c OUTER APPLY (SELECT COUNT(*) n FROM chargement_items i WHERE i.chargement_id = c.id) x'],
            'table de droits' => ['SELECT r.name FROM roles r JOIN permission_role pr ON pr.role_id = r.id'],
            'jointure entre parenthèses autorisée' => ['SELECT p.id FROM (purchases p JOIN sealeds s ON s.purchase_id = p.id)'],
            'FOR JSON' => ['SELECT id FROM chargements FOR JSON PATH'],
            'sous-requête entre parenthèses' => ['SELECT x.n FROM (SELECT COUNT(*) n FROM purchases) x'],
        ];
    }

    /** @dataProvider lecturesRefusees */
    public function test_lectures_refusees($sql, $personal = false)
    {
        $this->expectException(SqlRefused::class);
        ReadGuard::check($sql, $personal);
    }

    public function lecturesRefusees(): array
    {
        return [
            'UPDATE' => ['UPDATE purchases SET status = 1 WHERE id = 1'],
            'deux instructions' => ['SELECT 1; SELECT 2'],
            'écriture après lecture sans ;' => ['SELECT 1 DELETE FROM purchases WHERE id = 1'],
            'EXEC' => ['SELECT 1 EXEC sp_who'],
            'SELECT INTO' => ['SELECT * INTO copie FROM purchases'],
            'linked server' => ['SELECT * FROM [DATA-VM-2].SICOPS.dbo.T'],
            'autre base' => ['SELECT * FROM master.dbo.sysdatabases'],
            'a..b' => ['SELECT * FROM master..sysdatabases'],
            'OPENQUERY' => ["SELECT * FROM OPENQUERY(X, 'SELECT 1')"],
            'OPENROWSET' => ["SELECT * FROM OPENROWSET('SQLNCLI', 'x', 'SELECT 1')"],
            'WAITFOR' => ["SELECT 1 WAITFOR DELAY '00:01'"],
            'verrou exclusif' => ['SELECT id FROM purchases WITH (TABLOCKX)'],
            'UPDLOCK' => ['SELECT id FROM purchases WITH (UPDLOCK, ROWLOCK)'],
            'xp_' => ['SELECT * FROM xp_cmdshell'],
            'table temporaire' => ['SELECT * FROM #t'],
            'table bloquée' => ['SELECT * FROM oauth_access_tokens'],
            'journal MCP' => ['SELECT request FROM mcp_logs'],
            'table bloquée entre crochets' => ['SELECT * FROM [password_resets]'],
            'mot de passe' => ['SELECT username, password FROM users'],
            'mot de passe même avec perso' => ['SELECT password FROM users', true],
            'colonne perso' => ['SELECT lastname FROM farmers'],
            'colonne perso entre crochets' => ['SELECT f.[phone] FROM farmers f'],
            'SELECT * sur table perso' => ['SELECT * FROM farmers'],
            'alias.* sur table perso' => ['SELECT f.* FROM farmers f'],
            'TOP n * sur table perso' => ['SELECT TOP 5 * FROM purchases'],
            'GPS' => ['SELECT latitude, longitude FROM purchases'],
            'souche dbo' => ['SELECT COUNT(*) FROM dbo.purchases'],
            'DECLARE' => ['DECLARE @x int SELECT @x'],
            // Prudence lexicale : on ne sait pas ce que la CTE expose, purchases y figure.
            'SELECT * sur une CTE de table perso' => ['WITH t AS (SELECT id FROM purchases) SELECT * FROM t'],
            'pas un SELECT' => ['sp_who'],
            // Liste blanche (pentest V1)
            'table hors liste' => ['SELECT COUNT(*) FROM table_inconnue'],
            'historique Nova' => ['SELECT original, changes FROM action_events'],
            'codes SMS' => ['SELECT code FROM phone_codes'],
            'migrations' => ['SELECT migration FROM migrations'],
            'hors liste en jointure' => ['SELECT p.id FROM purchases p JOIN export_files e ON e.user_id = p.user_id'],
            'hors liste après une virgule' => ['SELECT p.id FROM purchases p, backups b'],
            'hors liste en sous-requête' => ['SELECT id FROM purchases WHERE user_id IN (SELECT user_id FROM action_events)'],
            'hors liste dans une CTE' => ['WITH t AS (SELECT * FROM table_inconnue) SELECT COUNT(*) FROM t'],
            'schéma setbc_ci hors liste' => ['SELECT COUNT(*) FROM setbc_ci.table_inconnue'],
            'vue système' => ['SELECT name, password_hash FROM sys.sql_logins'],
            'vue de structure non listée' => ['SELECT ROUTINE_DEFINITION FROM INFORMATION_SCHEMA.ROUTINES'],
            'fonction comme table' => ['SELECT * FROM fn_quelconque(1)'],
            'secret 2FA' => ['SELECT two_factor_secret FROM users'],
            'entrées journalisées' => ['SELECT activity_input FROM monitoring_activities'],
            // Contournements relevés par la revue appsec
            'jointure entre parenthèses' => ['SELECT o.id FROM (notifications o CROSS JOIN purchases p)'],
            'jointure entre parenthèses après JOIN' => ['SELECT p.id FROM purchases p JOIN (notifications o JOIN purchases q ON 1=1) ON 1=1'],
            'parenthèses imbriquées' => ['SELECT p.id FROM ((notifications o JOIN purchases p ON 1=1))'],
            'WINDOW homonyme' => ['WITH c AS (SELECT 1 a) SELECT o.id FROM c, notifications o WINDOW notifications AS (ORDER BY a)'],
            'FOR SYSTEM_TIME puis virgule' => ['SELECT o.id FROM purchases FOR SYSTEM_TIME ALL, notifications o'],
            'espaces de fin' => ['SELECT [two_factor_secret ] FROM users'],
            'vide' => [' ; '],
        ];
    }

    // ---------------------------------------------------------------- écriture

    /** @dataProvider ecrituresAcceptees */
    public function test_ecritures_acceptees_avec_output_a_la_bonne_place($sql, $table, $rehearsal)
    {
        $checked = WriteGuard::check($sql, false);

        $this->assertSame($table, $checked['table']);
        $this->assertSame($rehearsal, $checked['rehearsal_sql']);
    }

    public function ecrituresAcceptees(): array
    {
        return [
            'DELETE FROM' => [
                "DELETE FROM chargement_items WHERE code = 'SC1'",
                'chargement_items',
                "DELETE FROM chargement_items OUTPUT deleted.* WHERE code = 'SC1'",
            ],
            'DELETE sans FROM' => [
                'DELETE chargement_items WHERE id = 3',
                'chargement_items',
                'DELETE chargement_items OUTPUT deleted.* WHERE id = 3',
            ],
            'DELETE alias FROM … JOIN' => [
                "DELETE ci FROM chargement_items ci JOIN chargements c ON c.id = ci.chargement_id WHERE c.reference = 'X'",
                'chargement_items',
                "DELETE ci OUTPUT deleted.* FROM chargement_items ci JOIN chargements c ON c.id = ci.chargement_id WHERE c.reference = 'X'",
            ],
            'UPDATE simple' => [
                "UPDATE sealeds SET status = 'NO USED' WHERE code IN ('A', 'B');",
                'sealeds',
                "UPDATE sealeds SET status = 'NO USED' OUTPUT deleted.*, inserted.* WHERE code IN ('A', 'B');",
            ],
            'UPDATE avec sous-requête dans SET' => [
                'UPDATE purchases SET total_weight = (SELECT SUM(weight) FROM purchase_items pi WHERE pi.purchase_id = purchases.id) WHERE id = 5',
                'purchases',
                'UPDATE purchases SET total_weight = (SELECT SUM(weight) FROM purchase_items pi WHERE pi.purchase_id = purchases.id) OUTPUT deleted.*, inserted.* WHERE id = 5',
            ],
            'UPDATE alias FROM' => [
                "UPDATE p SET p.farmer_id = 'x' FROM setbc_ci.purchases AS p WHERE p.reference = 'R'",
                'purchases',
                "UPDATE p SET p.farmer_id = 'x' OUTPUT deleted.*, inserted.* FROM setbc_ci.purchases AS p WHERE p.reference = 'R'",
            ],
            'INSERT VALUES' => [
                "INSERT INTO chargement_items (chargement_id, code) VALUES (1, 'SC1')",
                'chargement_items',
                "INSERT INTO chargement_items (chargement_id, code) OUTPUT inserted.* VALUES (1, 'SC1')",
            ],
            'INSERT SELECT' => [
                'INSERT INTO storage_chargement (storage_id, chargement_id) SELECT 4, id FROM chargements WHERE id = 9',
                'storage_chargement',
                'INSERT INTO storage_chargement (storage_id, chargement_id) OUTPUT inserted.* SELECT 4, id FROM chargements WHERE id = 9',
            ],
            'schéma setbc_ci' => [
                'DELETE FROM setbc_ci.depotventes WHERE id = 1',
                'depotventes',
                'DELETE FROM setbc_ci.depotventes OUTPUT deleted.* WHERE id = 1',
            ],
        ];
    }

    /** @dataProvider ecrituresRefusees */
    public function test_ecritures_refusees($sql, $personal = false)
    {
        $this->expectException(SqlRefused::class);
        WriteGuard::check($sql, $personal);
    }

    public function ecrituresRefusees(): array
    {
        return [
            'SELECT' => ['SELECT 1'],
            'UPDATE sans WHERE' => ["UPDATE sealeds SET status = 'X'"],
            'DELETE sans WHERE' => ['DELETE FROM chargement_items'],
            'WHERE seulement dans une sous-requête' => ['UPDATE sealeds SET status = (SELECT MAX(status) FROM sealeds s WHERE s.id = 2)'],
            'table non autorisée' => ["UPDATE users SET username = 'x' WHERE id = 1"],
            'permissions' => ['DELETE FROM permission_role WHERE role_id = 1'],
            'alias vers une table non autorisée' => ["UPDATE farmers SET status = 1 FROM users farmers WHERE farmers.id = 'x'"],
            'deux instructions' => ['DELETE FROM sealeds WHERE id = 1; DELETE FROM sealeds WHERE id = 2'],
            'deux instructions sans ;' => ['DELETE FROM sealeds WHERE id = 1 DELETE FROM sealeds WHERE id = 2'],
            'OUTPUT du modèle' => ['DELETE FROM sealeds OUTPUT deleted.* WHERE id = 1'],
            'OUTPUT INTO' => ['UPDATE sealeds SET status = 1 OUTPUT inserted.id INTO x WHERE id = 1'],
            'TOP' => ['DELETE TOP (10) FROM sealeds WHERE id > 1'],
            'indicateur de table' => ['UPDATE sealeds WITH (TABLOCKX) SET status = 1 WHERE id = 1'],
            'CTE' => ['WITH x AS (SELECT id FROM sealeds) DELETE FROM x WHERE id = 1'],
            'MERGE' => ['MERGE sealeds AS t USING x ON 1 = 1 WHEN MATCHED THEN DELETE'],
            'TRUNCATE' => ['TRUNCATE TABLE sealeds'],
            'EXEC' => ["EXEC sp_executesql N'DELETE FROM sealeds'"],
            'autre base' => ['DELETE FROM autre.setbc_ci.sealeds WHERE id = 1'],
            'souche dbo' => ['DELETE FROM dbo.sealeds WHERE id = 1'],
            'table bloquée dans la sous-requête' => ['DELETE FROM sealeds WHERE code IN (SELECT id FROM oauth_access_tokens)'],
            'colonne perso sans la permission' => ["UPDATE farmers SET phone = '0700000000' WHERE id = 'x'"],
            'SET de session après' => ["UPDATE sealeds SET status = 1 WHERE id = 1 SET ROWCOUNT 0"],
            'SELECT INTO' => ['INSERT INTO sealeds SELECT * INTO x FROM sealeds WHERE id = 1'],
        ];
    }

    public function test_colonne_perso_permise_avec_la_permission()
    {
        $checked = WriteGuard::check("UPDATE farmers SET phone = '0700000000' WHERE id = 'x'", true);

        $this->assertSame('farmers', $checked['table']);
    }

    public function test_plafond_du_nombre_d_instructions()
    {
        $this->expectException(SqlRefused::class);
        WriteGuard::checkAll(array_fill(0, WriteGuard::MAX_STATEMENTS + 1, 'DELETE FROM sealeds WHERE id = 1'), false);
    }

    // ---------------------------------------------------------------- Telescope

    /** @dataProvider telescopeAccepte */
    public function test_telescope_avec_la_permission($sql)
    {
        $this->assertSame($sql, ReadGuard::check($sql, false, true));
    }

    public function telescopeAccepte(): array
    {
        return [
            'contenu, borne basse' => ["SELECT TOP 20 uuid, type, content FROM telescope_entries WHERE created_at >= '2026-11-04 08:00' AND type = 'request'"],
            'BETWEEN' => ["SELECT COUNT(*) FROM telescope_entries e WHERE e.created_at BETWEEN '2026-11-04' AND '2026-11-05'"],
            'borne à gauche' => ["SELECT e.content FROM telescope_entries e WHERE '2026-11-04' <= e.created_at"],
            'étiquettes' => ["SELECT t.tag, e.content FROM telescope_entries_tags t JOIN telescope_entries e ON e.uuid = t.entry_uuid WHERE e.created_at > '2026-11-04' AND t.tag = 'Auth:12'"],
            'monitoring sans date' => ['SELECT tag FROM telescope_monitoring'],
            'SELECT *' => ["SELECT TOP 5 * FROM telescope_entries WHERE created_at >= '2026-11-04'"],
        ];
    }

    /** @dataProvider telescopeRefuse */
    public function test_telescope_refuse($sql, $telescope = true)
    {
        $this->expectException(SqlRefused::class);
        ReadGuard::check($sql, true, $telescope);
    }

    public function telescopeRefuse(): array
    {
        return [
            'sans la permission' => ["SELECT content FROM telescope_entries WHERE created_at >= '2026-11-04'", false],
            'monitoring sans la permission' => ['SELECT tag FROM telescope_monitoring', false],
            'sans date' => ["SELECT TOP 10 content FROM telescope_entries WHERE type = 'request'"],
            'borne haute seulement' => ["SELECT TOP 10 content FROM telescope_entries WHERE created_at < '2026-11-04'"],
            'date en ORDER BY seulement' => ['SELECT TOP 10 content FROM telescope_entries ORDER BY created_at DESC'],
            'étiquettes sans date' => ["SELECT entry_uuid FROM telescope_entries_tags WHERE tag = 'Auth:12'"],
        ];
    }

    public function test_telescope_jamais_en_ecriture()
    {
        $this->expectException(SqlRefused::class);
        WriteGuard::check("DELETE FROM sealeds WHERE code IN (SELECT tag FROM telescope_entries_tags WHERE tag = 'x')", true);
    }

    public function test_les_secrets_du_contenu_telescope_sont_masques()
    {
        $content = '{"payload":{"phone":"0700","password":"x","otp":1234},"headers":{"authorization":["Bearer eyJhbGciOiJSUzI1NiJ9.abc"]},'
            . '"response":{"access_token":"eyJabc.def","refresh_token":"def502","user":{"id":7}},"note":"\\"token\\": \\"zzz\\""}';

        $masked = SecretRedactor::text($content);

        foreach (['eyJ', 'def502', '1234', 'zzz'] as $secret) {
            $this->assertStringNotContainsString($secret, $masked);
        }
        $this->assertStringContainsString('"phone":"0700"', $masked);
        $this->assertStringContainsString('"user":{"id":7}', $masked);
        $this->assertSame([['ok', 'Bearer ' . SecretRedactor::MASK]], SecretRedactor::rows([['ok', 'Bearer abcdefghijklmnop']]));
    }
}
