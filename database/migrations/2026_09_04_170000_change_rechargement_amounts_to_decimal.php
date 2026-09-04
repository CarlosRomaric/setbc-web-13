<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  LES MONTANTS DE RECHARGEMENT PASSENT DE FLOAT À DECIMAL
 * ============================================================================
 *
 * ⚠️ FLOAT ARRONDIT L'ARGENT, ET SANS RIEN DIRE.
 *
 * « float » est un flottant SIMPLE PRÉCISION : environ 7 chiffres significatifs.
 * Au-delà, il ne peut plus représenter chaque entier, et arrondit au plus proche
 * qu'il sait écrire. Mesuré sur la base de développement, avant cette migration :
 *
 *     saisi 16 777 216  ->  enregistré 16 777 200     (-16 F)
 *     saisi 40 000 001  ->  enregistré 40 000 000      (-1 F)
 *     saisi 45 123 456  ->  enregistré 45 123 500     (+44 F)
 *     saisi 99 999 999  ->  enregistré 100 000 000     (+1 F)
 *
 * Aucune erreur n'est levée, aucun message n'apparaît, et l'écran réaffiche la
 * valeur arrondie comme si c'était celle qui avait été saisie. Une demande de
 * rechargement fausse de 44 F est indétectable.
 *
 * Le plafond de saisie du formulaire masquait le problème en pratique : on ne
 * pouvait pas dépasser 40 000 000. Ce plafond est retiré dans le même lot — d'où
 * l'urgence de cette migration, qui doit la PRÉCÉDER. Sans elle, lever la limite
 * revient à autoriser des montants plus grands, donc plus faux.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI decimal(15, 2)
 * ----------------------------------------------------------------------------
 *
 * C'est le type déjà retenu pour la monnaie ailleurs dans le projet — et en
 * particulier pour « total_rechargement » dans daily_statistics_cache, qui
 * agrège précisément ces montants. Deux types différents de part et d'autre
 * d'une somme, c'est un écart qui finit par apparaître.
 *
 * decimal est EXACT : il stocke des chiffres décimaux, pas une approximation
 * binaire. 15 chiffres dont 2 décimales portent jusqu'à 9 999 999 999 999,99 —
 * il n'y a donc plus de plafond au sens pratique du terme.
 *
 * ⚠️ CETTE MIGRATION NE RÉPARE PAS LE PASSÉ. Les demandes déjà enregistrées
 * au-dessus de ~16,7 millions portent une valeur déjà arrondie : la conversion
 * la recopie telle quelle. La valeur d'origine n'existe plus nulle part. Un
 * contrôle des lignes concernées est à faire à part, sur les pièces jointes.
 */
class ChangeRechargementAmountsToDecimal extends Migration
{
    public function up()
    {
        Schema::table('rechargements', function (Blueprint $table) {
            $table->decimal('amount', 15, 2)->change();
            $table->decimal('supply_amount', 15, 2)->nullable()->change();
        });
    }

    /**
     * Le retour arrière RÉINTRODUIT la perte de précision : repasser en float,
     * c'est ré-arrondir les montants au-delà de 16,7 millions. À n'utiliser que
     * si la migration elle-même pose problème, jamais par confort.
     */
    public function down()
    {
        Schema::table('rechargements', function (Blueprint $table) {
            $table->float('amount')->change();
            $table->float('supply_amount')->nullable()->change();
        });
    }
}
