<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  LA DESTINATION MOBILE MONEY D'UN ACHAT
 * ============================================================================
 *
 * L'argent d'un achat arrive TOUJOURS d'abord sur le compte PUSH du producteur
 * (transfert par matricule, inchangé). Une seconde API, appelée ensuite, déplace
 * ces fonds du compte du producteur vers un compte Mobile Money. Cette colonne
 * dit à quel numéro.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI ICI, ET PAS SEULEMENT DANS otp_verifications
 * ----------------------------------------------------------------------------
 *
 * Parce que TOUT achat finit par un transfert Mobile Money : vers le numéro du
 * producteur quand c'est le sien, vers un autre numéro quand il en a désigné un
 * autre. Or une ligne otp_verifications n'existe que dans le SECOND cas — quand
 * un code a été nécessaire.
 *
 * Si l'API de transfert devait lire otp_verifications, elle raisonnerait ainsi :
 * « je trouve une ligne pour cet achat ? alors ce numéro. Sinon ? alors celui du
 * producteur. » Deux chemins, donc deux comportements à tester, et un jour un
 * oubli. Avec cette colonne TOUJOURS renseignée, elle n'a qu'une règle, sans
 * branche : pour cet achat, envoie à ce numéro.
 *
 * Ce n'est donc pas un doublon d'otp_verifications.mobile_money_phone. Les deux
 * colonnes disent des choses différentes :
 *
 *   otp_verifications.mobile_money_phone -> la PREUVE qu'à un instant donné, le
 *                                           producteur a confirmé ce numéro.
 *   purchases.mobile_money_phone         -> la DESTINATION des fonds de CET achat.
 *
 * La première est un fait historique, figé. La seconde est une donnée de
 * routage, propre à une transaction. Elles ne vieillissent pas ensemble.
 *
 * ----------------------------------------------------------------------------
 *  COMPATIBILITÉ MySQL / SQL SERVER
 * ----------------------------------------------------------------------------
 *
 * Colonne « nullable » et sans valeur par défaut : c'est ce qui rend l'ajout
 * anodin sur les deux moteurs, y compris sur une table volumineuse (SQL Server
 * l'ajoute en modifiant uniquement les métadonnées ; MySQL 8 fait de même avec
 * ALGORITHM=INSTANT). Aucune réécriture de la table, donc aucun verrou long en
 * production.
 *
 * Le NULL a un sens précis : « achat antérieur à cette fonctionnalité ». Les
 * lignes existantes ne sont pas rétro-remplies — on ne fabrique pas des données
 * de routage pour des transactions déjà payées.
 */
class AddMobileMoneyPhoneToPurchasesTable extends Migration
{
    public function up()
    {
        Schema::table('purchases', function (Blueprint $table) {
            // Pas de ->after('reference') : ce modificateur n'existe que sur MySQL.
            // SQL Server l'ignore en silence, et l'ordre des colonnes n'a de toute
            // façon aucune importance. On évite la dépendance au moteur.
            $table->string('mobile_money_phone', 20)->nullable();
        });
    }

    public function down()
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->dropColumn('mobile_money_phone');
        });
    }
}
