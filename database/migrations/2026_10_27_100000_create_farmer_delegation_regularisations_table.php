<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  LE JOURNAL DES DÉLÉGATIONS RÉGIONALES ATTRIBUÉES AUX PRODUCTEURS
 * ============================================================================
 *
 * Une ligne par producteur dont la commande `farmers:completer-delegations` a
 * réellement rempli `farmers.delegation` (jamais en simulation). C'est ce
 * journal que la page /developer/delegations-producteurs affiche et exporte en
 * Excel : sans lui, la seule trace serait un CSV oublié sur le serveur.
 *
 * Les colonnes « avant » et « après » permettent de revenir en arrière ligne à
 * ligne. La colonne « lot » regroupe les lignes d'une même exécution, pour
 * pouvoir dire « voici ce qu'a fait le passage de mardi 10 h ».
 *
 * Pas de clé étrangère : le journal doit survivre à la suppression du
 * producteur ou du compte qu'il mentionne (même choix que sealed_removals).
 * `farmer_id` est une simple chaîne de 36 caractères pour la même raison.
 */
class CreateFarmerDelegationRegularisationsTable extends Migration
{
    public function up()
    {
        Schema::create('farmer_delegation_regularisations', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->uuid('lot')->index();                        // une exécution = un lot
            $table->string('farmer_id', 36)->index();
            $table->string('identifier', 50)->index();           // matricule du producteur
            $table->string('farmer_name')->nullable();           // copié : le nom peut changer ensuite
            $table->string('kyc', 10)->nullable();               // TEXTE en prod, comme farmers.kyc
            $table->string('delegation_avant')->nullable();
            $table->string('delegation_apres');
            $table->string('regle', 20);                         // departement | matricule | cooperative
            $table->string('user_id', 36)->nullable();           // NULL = lancé en ligne de commande
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('farmer_delegation_regularisations');
    }
}
