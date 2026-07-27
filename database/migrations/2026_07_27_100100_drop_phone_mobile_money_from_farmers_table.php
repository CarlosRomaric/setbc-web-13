<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * ============================================================================
 *  RETRAIT DE farmers.phone_mobile_money (REMPLACÉE PAR LA TABLE D'HISTORIQUE)
 * ============================================================================
 *
 * Le numéro Mobile Money du producteur ne vit plus dans une colonne unique,
 * écrasée à chaque changement : il vit désormais dans farmer_mobile_money_numbers,
 * qui en garde l'historique complet avec un statut ACTIVE/INACTIVE.
 *
 * Avant de laisser tomber la colonne, on RECOPIE les numéros déjà renseignés dans
 * la nouvelle table, en ACTIVE. Sans cette étape, tous les producteurs qui avaient
 * confirmé un numéro le perdraient — une régression silencieuse sur des données
 * qui commandent des mouvements d'argent.
 *
 * Cette migration s'exécute APRÈS la création de farmer_mobile_money_numbers
 * (horodatage 100000 < 100100), sinon la table cible n'existerait pas encore.
 */
class DropPhoneMobileMoneyFromFarmersTable extends Migration
{
    private const OLD_INDEX = 'farmers_phone_mobile_money_unique';

    public function up()
    {
        // 1. Reprise des numéros existants vers la table d'historique, en ACTIVE.
        //    On lit par lots pour ne pas charger des centaines de milliers de
        //    lignes en mémoire d'un coup.
        DB::table('farmers')
            ->whereNotNull('phone_mobile_money')
            ->select('id', 'phone_mobile_money')
            ->orderBy('id')
            ->chunk(500, function ($farmers) {
                $now = now();
                $rows = [];

                foreach ($farmers as $farmer) {
                    $rows[] = [
                        'id' => (string) Str::uuid(),
                        'farmer_id' => $farmer->id,
                        'phone' => $farmer->phone_mobile_money,
                        'status' => 'ACTIVE',
                        'created_by' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                if (! empty($rows)) {
                    DB::table('farmer_mobile_money_numbers')->insert($rows);
                }
            });

        // 2. L'index unique se supprime AVANT la colonne : une colonne indexée ne
        //    peut pas être retirée tant que son index existe.
        if ($this->isSqlServer()) {
            DB::statement('DROP INDEX ' . self::OLD_INDEX . ' ON farmers');
        } else {
            Schema::table('farmers', function (Blueprint $table) {
                $table->dropUnique(self::OLD_INDEX);
            });
        }

        Schema::table('farmers', function (Blueprint $table) {
            $table->dropColumn('phone_mobile_money');
        });
    }

    public function down()
    {
        // On recrée la colonne et son index filtré, puis on rétablit le numéro
        // ACTIVE de chaque producteur. Symétrique de up().
        Schema::table('farmers', function (Blueprint $table) {
            $table->string('phone_mobile_money', 20)->nullable();
        });

        if ($this->isSqlServer()) {
            DB::statement(
                'CREATE UNIQUE INDEX ' . self::OLD_INDEX . ' ON farmers (phone_mobile_money) '
                . 'WHERE phone_mobile_money IS NOT NULL'
            );
        } else {
            Schema::table('farmers', function (Blueprint $table) {
                $table->unique('phone_mobile_money', self::OLD_INDEX);
            });
        }

        DB::table('farmer_mobile_money_numbers')
            ->where('status', 'ACTIVE')
            ->orderBy('farmer_id')
            ->chunk(500, function ($numbers) {
                foreach ($numbers as $number) {
                    DB::table('farmers')
                        ->where('id', $number->farmer_id)
                        ->update(['phone_mobile_money' => $number->phone]);
                }
            });
    }

    private function isSqlServer(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['sqlsrv', 'dblib'], true);
    }
}
