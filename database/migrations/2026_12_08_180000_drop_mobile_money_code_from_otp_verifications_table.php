<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Retire les colonnes du second code OTP (celui du numéro Mobile Money).
 *
 * Décision du tech lead : un seul code, envoyé au producteur. Le numéro Mobile
 * Money est contrôlé par une double saisie à l'écran, côté mobile.
 *
 * Nouvelle migration plutôt que suppression de 2026_12_08_100000 et
 * 2026_12_08_150000 : elles sont déjà poussées et ont pu être jouées en QA. Les
 * hasColumn() rendent celle-ci sans effet là où les colonnes n'existent pas.
 *
 * ⚠️ À jouer APRÈS le déploiement du code : l'ancien code lit ces colonnes.
 *
 * Sous SQL Server, l'index et la contrainte DEFAULT partent avant les colonnes
 * (même procédé que 2026_11_30_200000_drop_interop_ouvert).
 */
class DropMobileMoneyCodeFromOtpVerificationsTable extends Migration
{
    public function up()
    {
        if (Schema::hasColumn('otp_verifications', 'mobile_money_code_sent_at')) {
            Schema::table('otp_verifications', function (Blueprint $table) {
                $table->dropIndex('otp_verifications_mm_sent_index');
            });

            Schema::table('otp_verifications', function (Blueprint $table) {
                $table->dropColumn(['mobile_money_code_hash', 'mobile_money_code_sent_at']);
            });
        }

        if (Schema::hasColumn('otp_verifications', 'mobile_money_attempts')) {
            if (DB::getDriverName() === 'sqlsrv') {
                $this->dropDefaultConstraint('otp_verifications', 'mobile_money_attempts');
            }

            Schema::table('otp_verifications', function (Blueprint $table) {
                $table->dropColumn(['farmer_code_verified_at', 'mobile_money_code_verified_at', 'mobile_money_attempts']);
            });
        }
    }

    public function down()
    {
        if (! Schema::hasColumn('otp_verifications', 'mobile_money_code_sent_at')) {
            Schema::table('otp_verifications', function (Blueprint $table) {
                $table->string('mobile_money_code_hash', 255)->nullable();
                $table->dateTime('mobile_money_code_sent_at')->nullable();
                $table->index(['mobile_money_phone', 'mobile_money_code_sent_at'], 'otp_verifications_mm_sent_index');
            });
        }

        if (! Schema::hasColumn('otp_verifications', 'mobile_money_attempts')) {
            Schema::table('otp_verifications', function (Blueprint $table) {
                $table->dateTime('farmer_code_verified_at')->nullable();
                $table->dateTime('mobile_money_code_verified_at')->nullable();
                $table->unsignedTinyInteger('mobile_money_attempts')->default(0);
            });
        }
    }

    private function dropDefaultConstraint(string $table, string $column): void
    {
        $table = DB::getTablePrefix() . $table;

        $constraint = DB::selectOne(
            "SELECT dc.name AS name, s.name AS schema_name
               FROM sys.default_constraints dc
               JOIN sys.columns c ON c.object_id = dc.parent_object_id AND c.column_id = dc.parent_column_id
               JOIN sys.tables t ON t.object_id = dc.parent_object_id
               JOIN sys.schemas s ON s.schema_id = t.schema_id
              WHERE dc.parent_object_id = OBJECT_ID(?) AND c.name = ?",
            [$table, $column]
        );

        if ($constraint) {
            DB::statement(sprintf(
                'ALTER TABLE [%s].[%s] DROP CONSTRAINT [%s]',
                $constraint->schema_name,
                $table,
                $constraint->name
            ));
        }
    }
}
