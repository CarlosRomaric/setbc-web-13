<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  L'HISTORIQUE DES NUMÉROS MOBILE MONEY D'UN PRODUCTEUR
 * ============================================================================
 *
 * Un producteur ne se limite plus à UN numéro Mobile Money : il peut en changer
 * dans le temps (nouvelle SIM, nouvel opérateur, erreur corrigée). On garde donc
 * TOUS les numéros qu'il a désignés, et un champ « status » dit lequel est le bon
 * aujourd'hui.
 *
 *   status = 'ACTIVE'    -> le numéro courant, celui vers lequel l'argent part.
 *   status = 'INACTIVE'  -> un ancien numéro, conservé comme trace.
 *
 * Cette table remplace l'ancienne colonne farmers.phone_mobile_money (un seul
 * numéro, écrasé à chaque changement) : là on ne perdait plus rien, ici on garde
 * l'historique complet.
 *
 * ----------------------------------------------------------------------------
 *  RÈGLE MÉTIER : UN SEUL NUMÉRO ACTIF À LA FOIS PAR PRODUCTEUR
 * ----------------------------------------------------------------------------
 *
 * Et un même numéro actif ne peut appartenir qu'à UN producteur (sinon l'argent
 * de l'un partirait chez l'autre). Ces deux garanties se posent sur les seules
 * lignes ACTIVE — les INACTIVE, elles, peuvent se répéter tant qu'on veut.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ POURQUOI L'UNICITÉ N'EST GARANTIE EN BASE QUE SUR SQL SERVER
 * ----------------------------------------------------------------------------
 *
 * On voudrait un index unique « sur (farmer_id) là où status = ACTIVE » et un
 * autre « sur (phone) là où status = ACTIVE ». C'est un index unique FILTRÉ.
 *
 *   SQL Server -> sait le faire (CREATE UNIQUE INDEX ... WHERE ...).
 *   MySQL      -> ne connaît pas les index partiels : impossible de restreindre
 *                 l'unicité aux seules lignes ACTIVE.
 *
 * On pose donc l'index filtré sur SQL Server (qualité + production), et sur MySQL
 * (local) c'est le code qui tient la règle : OtpService bascule l'ancien actif en
 * INACTIVE dans une transaction avant d'activer le nouveau, et refuse un numéro
 * déjà actif ailleurs. Même stratégie que farmers.phone_mobile_money en son temps.
 */
class CreateFarmerMobileMoneyNumbersTable extends Migration
{
    private const ONE_ACTIVE_PER_FARMER = 'fmmn_one_active_per_farmer';
    private const ACTIVE_PHONE_UNIQUE = 'fmmn_active_phone_unique';

    public function up()
    {
        Schema::create('farmer_mobile_money_numbers', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuid('farmer_id');

            /** Le numéro Mobile Money, au même format à 10 chiffres que farmers.phone. */
            $table->string('phone', 20);

            /**
             * Le préfixe pays du numéro (« 225 » pour la Côte d'Ivoire). Le versement
             * Mobile Money l'exigera : le numéro seul (0576919999) ne suffit pas à
             * router un transfert international.
             */
            $table->string('receiver_prefix', 10)->nullable();

            /**
             * Le point de vente (terminal) associé au numéro. Le mobile nous le
             * transmet à l'achat ; il resservira au moment du versement Mobile Money.
             */
            $table->string('pos_id', 50)->nullable();

            /** 'ACTIVE' ou 'INACTIVE'. Valeurs tenues côté application (modèle FarmerMobileMoneyNumber). */
            $table->string('status', 20)->default('ACTIVE');

            /** Le délégué qui a fait confirmer le numéro. Nullable : les reprises de données n'en ont pas. */
            $table->uuid('created_by')->nullable();

            $table->timestamps();

            /** La recherche réelle : « le numéro actif de ce producteur ». */
            $table->index(['farmer_id', 'status']);
        });

        if ($this->isSqlServer()) {
            // Un seul ACTIVE par producteur.
            DB::statement(
                'CREATE UNIQUE INDEX ' . self::ONE_ACTIVE_PER_FARMER
                . ' ON farmer_mobile_money_numbers (farmer_id) WHERE status = \'ACTIVE\''
            );

            // Un numéro actif n'appartient qu'à un producteur.
            DB::statement(
                'CREATE UNIQUE INDEX ' . self::ACTIVE_PHONE_UNIQUE
                . ' ON farmer_mobile_money_numbers (phone) WHERE status = \'ACTIVE\''
            );
        }
    }

    public function down()
    {
        if ($this->isSqlServer()) {
            DB::statement('DROP INDEX ' . self::ONE_ACTIVE_PER_FARMER . ' ON farmer_mobile_money_numbers');
            DB::statement('DROP INDEX ' . self::ACTIVE_PHONE_UNIQUE . ' ON farmer_mobile_money_numbers');
        }

        Schema::dropIfExists('farmer_mobile_money_numbers');
    }

    /**
     * Le moteur RÉEL de la connexion. « dblib » autant que « sqlsrv » : c'est le
     * même SQL Server via FreeTDS. L'oublier ferait retomber la production dans la
     * branche MySQL, qui ne pose aucune unicité — le bug qu'on veut éviter.
     */
    private function isSqlServer(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['sqlsrv', 'dblib'], true);
    }
}
