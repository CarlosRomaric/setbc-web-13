<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * pending_payments_count ne peut pas être négatif, quel que soit le moteur.
 *
 * ⚠️ POURQUOI UNE CONTRAINTE CHECK EN PLUS DE unsignedInteger
 *
 * En local (MySQL/MariaDB), unsignedInteger suffit. Mais SQL Server, en
 * qualité et en production, n'a PAS d'entier non signé : Laravel y crée un
 * simple « int », qui accepterait -5 venant d'une requête SQL directe. Nova
 * et les modales valident « min:0 », mais seule la base protège de tout.
 *
 * CHECK s'écrit pareil sur les deux moteurs (MySQL >= 8.0.16, MariaDB >= 10.2,
 * SQL Server toutes versions). La contrainte porte un nom fixe pour que le
 * down() puisse la retirer : sur SQL Server, une colonne ne peut pas être
 * supprimée tant qu'une contrainte nommée la référence.
 */
class AddCheckPendingPaymentsCountToYearsTable extends Migration
{
    private const CONTRAINTE = 'years_pending_payments_count_positif';

    public function up()
    {
        DB::statement('ALTER TABLE years ADD CONSTRAINT ' . self::CONTRAINTE . ' CHECK (pending_payments_count >= 0)');
    }

    public function down()
    {
        DB::statement('ALTER TABLE years DROP CONSTRAINT ' . self::CONTRAINTE);
    }
}
