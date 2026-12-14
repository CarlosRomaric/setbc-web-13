<?php

namespace Tests\Unit\Purchase;

use App\Models\Purchase;
use Carbon\Carbon;
use Tests\TestCase;

/**
 * date_paiement doit s'écrire dans un format que le moteur connecté lit sans
 * ambiguïté : « Y-m-d H:i:s » pour MySQL (qui refuse « 20261214 10:0:0 »),
 * « Ymd H:i:s » pour SQL Server (seul format lu pareil quelle que soit la
 * langue de la session ; « Y-m-d » y devient AAAA-JJ-MM en français).
 *
 * Aucune requête n'est exécutée : on lit la valeur préparée pour la base. La
 * connexion sqlsrv n'est jamais ouverte (Laravel ne crée le PDO qu'à la
 * première requête), ce test tourne donc sans serveur SQL Server.
 */
class DatePaiementFormatTest extends TestCase
{
    private function achatSur(string $driver): Purchase
    {
        config(["database.connections.test_{$driver}" => [
            'driver' => $driver,
            'host' => '127.0.0.1',
            'database' => 'inexistante',
            'username' => 'x',
            'password' => 'x',
            'prefix' => '',
        ]]);

        $purchase = new Purchase();
        $purchase->setConnection("test_{$driver}");

        return $purchase;
    }

    public function test_mysql_recoit_le_format_iso(): void
    {
        $purchase = $this->achatSur('mysql');
        $purchase->date_paiement = Carbon::create(2026, 12, 14, 10, 0, 0);

        $this->assertSame('2026-12-14 10:00:00', $purchase->getAttributes()['date_paiement']);
    }

    public function test_sql_server_recoit_le_format_compact_sans_ambiguite(): void
    {
        $purchase = $this->achatSur('sqlsrv');
        $purchase->date_paiement = Carbon::create(2026, 12, 14, 10, 0, 0);

        $this->assertSame('20261214 10:00:00', $purchase->getAttributes()['date_paiement']);
    }

    public function test_l_heure_tronquee_de_l_appelant_est_conservee(): void
    {
        $purchase = $this->achatSur('mysql');
        $purchase->date_paiement = Carbon::create(2026, 3, 5, 8, 47, 31)->startOfHour();

        $this->assertSame('2026-03-05 08:00:00', $purchase->getAttributes()['date_paiement']);
    }

    public function test_l_ancienne_chaine_sql_server_est_relue_et_reformatee(): void
    {
        // Une valeur venue d'un ancien chemin (« Ymd H:0:0 ») ne doit plus
        // partir telle quelle vers MySQL.
        $purchase = $this->achatSur('mysql');
        $purchase->date_paiement = '20261214 10:0:0';

        $this->assertSame('2026-12-14 10:00:00', $purchase->getAttributes()['date_paiement']);
    }

    public function test_null_et_vide_effacent_la_date(): void
    {
        $purchase = $this->achatSur('sqlsrv');

        $purchase->date_paiement = null;
        $this->assertNull($purchase->getAttributes()['date_paiement']);

        $purchase->date_paiement = '';
        $this->assertNull($purchase->getAttributes()['date_paiement']);
    }
}
