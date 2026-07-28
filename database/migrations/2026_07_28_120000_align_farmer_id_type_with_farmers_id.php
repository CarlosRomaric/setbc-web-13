<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * ============================================================================
 *  ALIGNER LE TYPE DE farmer_id SUR CELUI DE farmers.id
 * ============================================================================
 *
 * Les tables otp_verifications et farmer_mobile_money_numbers déclaraient
 * farmer_id (et created_by) en uuid(). Or, sur SQL Server, uuid() devient
 * « uniqueidentifier », un type STRICT qui n'accepte que des GUID.
 *
 * Problème : en production/qualité, farmers.id n'est PAS un GUID pour tout le
 * monde. Il contient aussi des identifiants historiques (matricules du type
 * « 001DJ00002 », « 00PG445 »…). farmers.id y est donc une CHAÎNE, pas un
 * uniqueidentifier.
 *
 * Dès qu'une requête compare notre farmer_id (uniqueidentifier) à ces ids
 * legacy — par exemple l'archive des producteurs qui charge le numéro Mobile
 * Money actif pour un lot de producteurs — SQL Server tente de convertir
 * « 001DJ00002 » en uniqueidentifier et échoue :
 *
 *   « Conversion failed when converting from a character string to uniqueidentifier ».
 *
 * On repasse donc farmer_id et created_by en type chaîne, comme farmers.id.
 *
 *   SQL Server : on retire les index portant farmer_id, on change le type en
 *                NVARCHAR(255), puis on recrée les index (dont l'unique filtré).
 *   MySQL      : les colonnes sont déjà des char(36) qui fonctionnent ; on les
 *                passe en VARCHAR(255) pour garder le même type des deux côtés.
 *
 * Les colonnes « id » (clés primaires) restent des uuid : elles ne contiennent,
 * elles, que de vrais GUID générés par l'application.
 */
class AlignFarmerIdTypeWithFarmersId extends Migration
{
    /** Le moteur RÉEL : « dblib » comme « sqlsrv » désignent SQL Server (FreeTDS). */
    private function isSqlServer(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['sqlsrv', 'dblib'], true);
    }

    public function up()
    {
        if ($this->isSqlServer()) {
            // --- farmer_mobile_money_numbers ---
            DB::statement('DROP INDEX IF EXISTS farmer_mobile_money_numbers_farmer_id_status_index ON farmer_mobile_money_numbers');
            DB::statement('DROP INDEX IF EXISTS fmmn_one_active_per_farmer ON farmer_mobile_money_numbers');

            DB::statement('ALTER TABLE farmer_mobile_money_numbers ALTER COLUMN farmer_id NVARCHAR(255) NOT NULL');
            DB::statement('ALTER TABLE farmer_mobile_money_numbers ALTER COLUMN created_by NVARCHAR(255) NULL');

            DB::statement('CREATE INDEX farmer_mobile_money_numbers_farmer_id_status_index ON farmer_mobile_money_numbers (farmer_id, status)');
            DB::statement("CREATE UNIQUE INDEX fmmn_one_active_per_farmer ON farmer_mobile_money_numbers (farmer_id) WHERE status = 'ACTIVE'");

            // --- otp_verifications ---
            DB::statement('DROP INDEX IF EXISTS otp_verifications_farmer_id_mobile_money_phone_index ON otp_verifications');

            DB::statement('ALTER TABLE otp_verifications ALTER COLUMN farmer_id NVARCHAR(255) NOT NULL');
            DB::statement('ALTER TABLE otp_verifications ALTER COLUMN created_by NVARCHAR(255) NOT NULL');

            DB::statement('CREATE INDEX otp_verifications_farmer_id_mobile_money_phone_index ON otp_verifications (farmer_id, mobile_money_phone)');

            return;
        }

        // MySQL : parité de type (char(36) -> varchar(255)). MySQL gère le
        // changement de type d'une colonne indexée sans qu'on retire l'index.
        DB::statement('ALTER TABLE farmer_mobile_money_numbers MODIFY farmer_id VARCHAR(255) NOT NULL');
        DB::statement('ALTER TABLE farmer_mobile_money_numbers MODIFY created_by VARCHAR(255) NULL');
        DB::statement('ALTER TABLE otp_verifications MODIFY farmer_id VARCHAR(255) NOT NULL');
        DB::statement('ALTER TABLE otp_verifications MODIFY created_by VARCHAR(255) NOT NULL');
    }

    public function down()
    {
        if ($this->isSqlServer()) {
            DB::statement('DROP INDEX IF EXISTS farmer_mobile_money_numbers_farmer_id_status_index ON farmer_mobile_money_numbers');
            DB::statement('DROP INDEX IF EXISTS fmmn_one_active_per_farmer ON farmer_mobile_money_numbers');

            DB::statement('ALTER TABLE farmer_mobile_money_numbers ALTER COLUMN farmer_id UNIQUEIDENTIFIER NOT NULL');
            DB::statement('ALTER TABLE farmer_mobile_money_numbers ALTER COLUMN created_by UNIQUEIDENTIFIER NULL');

            DB::statement('CREATE INDEX farmer_mobile_money_numbers_farmer_id_status_index ON farmer_mobile_money_numbers (farmer_id, status)');
            DB::statement("CREATE UNIQUE INDEX fmmn_one_active_per_farmer ON farmer_mobile_money_numbers (farmer_id) WHERE status = 'ACTIVE'");

            DB::statement('DROP INDEX IF EXISTS otp_verifications_farmer_id_mobile_money_phone_index ON otp_verifications');

            DB::statement('ALTER TABLE otp_verifications ALTER COLUMN farmer_id UNIQUEIDENTIFIER NOT NULL');
            DB::statement('ALTER TABLE otp_verifications ALTER COLUMN created_by UNIQUEIDENTIFIER NOT NULL');

            DB::statement('CREATE INDEX otp_verifications_farmer_id_mobile_money_phone_index ON otp_verifications (farmer_id, mobile_money_phone)');

            return;
        }

        DB::statement('ALTER TABLE farmer_mobile_money_numbers MODIFY farmer_id CHAR(36) NOT NULL');
        DB::statement('ALTER TABLE farmer_mobile_money_numbers MODIFY created_by CHAR(36) NULL');
        DB::statement('ALTER TABLE otp_verifications MODIFY farmer_id CHAR(36) NOT NULL');
        DB::statement('ALTER TABLE otp_verifications MODIFY created_by CHAR(36) NOT NULL');
    }
}
