<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  PAR QUEL CANAL CET ACHAT A-T-IL ÉTÉ PAYÉ ?
 * ============================================================================
 *
 * L'argent d'un achat arrive toujours d'abord sur le compte PUSH du producteur
 * (transfert par matricule). De là, il peut RESTER sur ce compte, ou être
 * transféré vers le compte Mobile Money que le producteur a confirmé.
 *
 * Cette colonne dit lequel des deux s'est produit :
 *
 *   'PUSH'          -> l'argent est resté sur le compte push du producteur.
 *   'MOBILE_MONEY'  -> il a été transféré vers son compte Mobile Money.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI UNE COLONNE EXPLICITE, ET PAS « mobile_money_phone IS NULL » ?
 * ----------------------------------------------------------------------------
 *
 * Parce qu'une règle métier déduite du VIDE d'une autre colonne est fragile :
 * le jour où l'on renseigne le numéro sans faire le transfert (ou l'inverse),
 * la statistique ment sans prévenir, et personne ne s'en aperçoit. Une colonne
 * qui dit ce qu'elle veut dire se lit, se compte et se filtre sans commentaire.
 *
 * Les deux colonnes sont complémentaires, pas redondantes :
 *   payment_method      -> le CANAL emprunté (ce qu'on veut compter).
 *   mobile_money_phone  -> la DESTINATION réelle, figée au moment de l'achat.
 *
 * On garde la seconde comme photo historique : le producteur peut changer de
 * numéro Mobile Money plus tard, et sans cette photo on ne saurait plus vers
 * quel compte un achat ancien est réellement parti — une perte de traçabilité
 * inacceptable sur des mouvements d'argent.
 *
 * ----------------------------------------------------------------------------
 *  COMPATIBILITÉ MySQL / SQL SERVER
 * ----------------------------------------------------------------------------
 *
 * Colonne « nullable », sans valeur par défaut et sans contrainte CHECK : l'ajout
 * ne réécrit pas la table (métadonnées seules sur SQL Server, ALGORITHM=INSTANT
 * sur MySQL 8), donc aucun verrou long en production. Les valeurs autorisées sont
 * tenues côté application (voir les constantes du modèle Purchase) plutôt que par
 * un CHECK, dont la syntaxe et le nommage diffèrent d'un moteur à l'autre.
 *
 * Le NULL signifie « achat antérieur à cette fonctionnalité » : on ne rétro-remplit
 * pas des transactions déjà payées avec un canal qu'on n'a pas observé.
 */
class AddPaymentMethodToPurchasesTable extends Migration
{
    public function up()
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->string('payment_method', 20)->nullable();
        });
    }

    public function down()
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->dropColumn('payment_method');
        });
    }
}
