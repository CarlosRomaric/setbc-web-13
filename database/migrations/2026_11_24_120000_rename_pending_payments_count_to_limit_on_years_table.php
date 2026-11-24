<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * ============================================================================
 *  « NOMBRE DE PAIEMENTS EN ATTENTE » DEVIENT « LIMITE DE PAIEMENTS EN ATTENTE »
 * ============================================================================
 *
 * La colonne years.pending_payments_count a été livrée comme un compteur. Le
 * besoin réel est une LIMITE fixée par l'administrateur pour chaque campagne
 * en cours, que l'application mobile ne doit pas dépasser.
 *
 *   pending_payments_count  INT NOT NULL DEFAULT 0
 *     -> pending_payments_limit  INT NULL (pas de valeur par défaut)
 *
 *   NULL  = pas de limite pour cette campagne ;
 *   0     = aucun paiement en attente autorisé ;
 *   N > 0 = au plus N paiements en attente.
 *
 * Les 0 existants deviennent NULL : avec le sens de limite, 0 bloquerait tout
 * le monde, alors qu'il ne voulait dire que « rien de saisi ».
 *
 * ⚠️ NOUVELLE MIGRATION, ET NON MODIFICATION DES DEUX PRÉCÉDENTES : elles sont
 * déjà fusionnées dans quality_assurance (PR #824) et ont pu tourner sur la
 * base de qualité.
 *
 * ⚠️ DEUX MOTEURS. MySQL en local, SQL Server en qualité et en production :
 * le renommage et la contrainte par défaut ne s'écrivent pas pareil, d'où les
 * deux branches ci-dessous. La contrainte CHECK porte sur l'ancien nom de
 * colonne : on la retire avant et on la recrée après, sous un nouveau nom.
 */
class RenamePendingPaymentsCountToLimitOnYearsTable extends Migration
{
    private const ANCIENNE_CONTRAINTE = 'years_pending_payments_count_positif';
    private const CONTRAINTE = 'years_pending_payments_limit_positif';

    public function up()
    {
        DB::statement('ALTER TABLE years DROP CONSTRAINT ' . self::ANCIENNE_CONTRAINTE);

        if ($this->sqlServer()) {
            $this->supprimerValeurParDefautSqlServer('pending_payments_count');
            DB::statement("EXEC sp_rename 'years.pending_payments_count', 'pending_payments_limit', 'COLUMN'");
            DB::statement('ALTER TABLE years ALTER COLUMN pending_payments_limit INT NULL');
        } else {
            DB::statement('ALTER TABLE years CHANGE pending_payments_count pending_payments_limit INT UNSIGNED NULL DEFAULT NULL');
        }

        DB::table('years')->where('pending_payments_limit', 0)->update(['pending_payments_limit' => null]);

        // NULL passe toujours un CHECK : seule une valeur négative est refusée.
        DB::statement('ALTER TABLE years ADD CONSTRAINT ' . self::CONTRAINTE . ' CHECK (pending_payments_limit >= 0)');
    }

    public function down()
    {
        DB::statement('ALTER TABLE years DROP CONSTRAINT ' . self::CONTRAINTE);
        DB::table('years')->whereNull('pending_payments_limit')->update(['pending_payments_limit' => 0]);

        if ($this->sqlServer()) {
            DB::statement("EXEC sp_rename 'years.pending_payments_limit', 'pending_payments_count', 'COLUMN'");
            DB::statement('ALTER TABLE years ALTER COLUMN pending_payments_count INT NOT NULL');
            DB::statement("ALTER TABLE years ADD DEFAULT '0' FOR pending_payments_count");
        } else {
            DB::statement('ALTER TABLE years CHANGE pending_payments_limit pending_payments_count INT UNSIGNED NOT NULL DEFAULT 0');
        }

        DB::statement('ALTER TABLE years ADD CONSTRAINT ' . self::ANCIENNE_CONTRAINTE . ' CHECK (pending_payments_count >= 0)');
    }

    private function sqlServer(): bool
    {
        return DB::connection()->getDriverName() === 'sqlsrv';
    }

    /**
     * La valeur par défaut posée par Laravel sur SQL Server est une contrainte
     * au nom généré (DF__years__pendi__…) : on la retrouve par le catalogue,
     * comme le fait Laravel lui-même pour supprimer une colonne.
     */
    private function supprimerValeurParDefautSqlServer(string $colonne): void
    {
        $nom = DB::selectOne(
            "SELECT dc.name FROM sys.default_constraints dc
             JOIN sys.columns c ON c.object_id = dc.parent_object_id AND c.column_id = dc.parent_column_id
             WHERE dc.parent_object_id = OBJECT_ID('years') AND c.name = ?",
            [$colonne]
        );

        if ($nom) {
            DB::statement('ALTER TABLE years DROP CONSTRAINT [' . $nom->name . ']');
        }
    }
}
