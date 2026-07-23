<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  LE NUMÉRO MOBILE MONEY DU PRODUCTEUR
 * ============================================================================
 *
 * Le producteur désigne UN compte Mobile Money vers lequel son argent pourra
 * être transféré. Ce numéro n'est plus une donnée d'achat : c'est une propriété
 * du producteur, enregistrée une fois qu'il l'a confirmée par code SMS.
 *
 * Le NULL a un sens précis : « ce producteur n'a pas (encore) désigné de compte
 * Mobile Money ». C'est le cas de l'immense majorité des lignes existantes, et
 * elles ne sont pas rétro-remplies.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ LE PIÈGE : « UNIQUE » NE VEUT PAS DIRE LA MÊME CHOSE SUR LES DEUX MOTEURS
 * ----------------------------------------------------------------------------
 *
 * On veut qu'un même compte Mobile Money ne puisse pas être rattaché à deux
 * producteurs (sinon l'argent de l'un partirait chez l'autre). Mais un simple
 * « unique() » ne se comporte PAS pareil selon le moteur :
 *
 *   MySQL      -> autorise AUTANT de NULL qu'on veut dans un index unique.
 *   SQL Server -> n'en autorise QU'UN SEUL.
 *
 * Ce projet tourne sur MySQL en local et sur SQL Server en qualité et en
 * production. Un « unique() » classique passerait donc chez nous, et casserait
 * en production dès le DEUXIÈME producteur sans numéro Mobile Money — c'est-à-dire
 * immédiatement, sur une table qui en compte des centaines de milliers.
 *
 * La parade est l'index unique FILTRÉ : on n'indexe que les lignes réellement
 * renseignées. Les NULL sortent de l'index, donc ne se gênent plus entre eux,
 * et l'unicité reste garantie sur les vrais numéros. Laravel ne sait pas écrire
 * ça de façon portable : on choisit donc la syntaxe d'après le moteur RÉEL de la
 * connexion, jamais d'après une supposition.
 */
class AddPhoneMobileMoneyToFarmersTable extends Migration
{
    /** Un nom explicite, identique sur les deux moteurs (pour pouvoir le supprimer). */
    private const INDEX = 'farmers_phone_mobile_money_unique';

    public function up()
    {
        Schema::table('farmers', function (Blueprint $table) {
            // Pas de ->after() : ce modificateur n'existe que sur MySQL, et l'ordre
            // des colonnes n'a de toute façon aucune importance.
            $table->string('phone_mobile_money', 20)->nullable();
        });

        if ($this->isSqlServer()) {
            DB::statement(
                'CREATE UNIQUE INDEX ' . self::INDEX . ' ON farmers (phone_mobile_money) '
                . 'WHERE phone_mobile_money IS NOT NULL'
            );

            return;
        }

        Schema::table('farmers', function (Blueprint $table) {
            $table->unique('phone_mobile_money', self::INDEX);
        });
    }

    public function down()
    {
        // L'index se supprime AVANT la colonne : l'inverse échoue, une colonne
        // indexée ne pouvant pas être retirée tant que son index existe.
        if ($this->isSqlServer()) {
            DB::statement('DROP INDEX ' . self::INDEX . ' ON farmers');
        } else {
            Schema::table('farmers', function (Blueprint $table) {
                $table->dropUnique(self::INDEX);
            });
        }

        Schema::table('farmers', function (Blueprint $table) {
            $table->dropColumn('phone_mobile_money');
        });
    }

    /**
     * Le moteur RÉEL de la connexion en cours.
     *
     * « dblib » autant que « sqlsrv » : c'est le même SQL Server, atteint par le
     * pilote FreeTDS. Oublier dblib ferait retomber la production dans la branche
     * MySQL — exactement le bug qu'on cherche à éviter.
     */
    private function isSqlServer(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['sqlsrv', 'dblib'], true);
    }
}
