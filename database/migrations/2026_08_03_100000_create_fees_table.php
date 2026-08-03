<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  LES FRAIS AFFICHÉS AU PRODUCTEUR
 * ============================================================================
 *
 * Une ligne = un BARÈME : ce que coûte un règlement selon le canal utilisé.
 *
 *   fees_mobile_money -> les frais d'un règlement par Mobile Money
 *   fees_push         -> les frais d'un règlement sur la carte push
 *
 * L'application mobile les affiche au délégué et au producteur avant de valider
 * un achat. Pour un règlement MIXTE (une partie sur la carte push, une partie sur
 * le compte Mobile Money), les deux frais s'additionnent — c'est un simple calcul
 * fait à l'affichage, il n'y a donc pas de troisième colonne à stocker.
 *
 * ⚠️ CES FRAIS SONT PUREMENT INFORMATIFS.
 * On ne retranche RIEN du montant versé au producteur, on ne facture rien : on
 * affiche. Le jour où ils seraient réellement prélevés, il faudra ajouter sur
 * « purchases » une copie figée du barème appliqué — sinon une mise à jour des
 * frais réécrirait le passé.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI UNE TABLE, ET PAS UN FICHIER DE CONFIG
 * ----------------------------------------------------------------------------
 *
 * Ces montants sont décidés par le métier, pas par les développeurs. En config,
 * chaque changement imposerait un commit, un déploiement et un
 * « php artisan config:cache ». Ici, un gestionnaire les met à jour lui-même
 * depuis l'écran « Frais » (permission FRAIS GESTION).
 *
 * ----------------------------------------------------------------------------
 *  UN SEUL BARÈME EN VIGUEUR À LA FOIS (is_active)
 * ----------------------------------------------------------------------------
 *
 * On ne modifie pas le barème sur place : on en crée un nouveau, et l'ancien
 * bascule en inactif. On garde ainsi la trace de ce qui a été affiché aux
 * producteurs à chaque période, ce qu'un simple UPDATE effacerait.
 *
 * La règle « un seul actif » est tenue par le code (voir le modèle Fee), comme
 * pour farmer_mobile_money_numbers : MySQL ne connaît pas les index uniques
 * filtrés, on ne peut donc pas la poser en base sur toutes nos cibles.
 */
class CreateFeesTable extends Migration
{
    public function up()
    {
        Schema::create('fees', function (Blueprint $table) {
            $table->uuid('id')->primary();

            /**
             * Les frais d'un règlement Mobile Money, en FCFA.
             *
             * Un entier : le franc CFA n'a pas de centimes. Le prendre en décimal
             * n'apporterait que des « 100,00 » à afficher et des arrondis à gérer.
             */
            $table->unsignedBigInteger('fees_mobile_money')->default(0);

            /** Les frais d'un règlement sur la carte push, en FCFA. */
            $table->unsignedBigInteger('fees_push')->default(0);

            /** Le barème en vigueur. Un seul à la fois — voir le modèle Fee. */
            $table->boolean('is_active')->default(true);

            /** Le gestionnaire qui a saisi le barème. Nullable : les seeders n'en ont pas. */
            $table->uuid('created_by')->nullable();

            $table->timestamps();

            /** La seule requête réelle : « le barème en vigueur ». */
            $table->index(['is_active', 'created_at'], 'fees_active_lookup');
        });

        if ($this->isSqlServer()) {
            // SQL Server, lui, sait poser la règle en base : on ne s'en prive pas.
            DB::statement(
                'CREATE UNIQUE INDEX fees_one_active ON fees (is_active) WHERE is_active = 1'
            );
        }
    }

    public function down()
    {
        if ($this->isSqlServer()) {
            DB::statement('DROP INDEX fees_one_active ON fees');
        }

        Schema::dropIfExists('fees');
    }

    /**
     * Le moteur RÉEL de la connexion. « dblib » autant que « sqlsrv » : c'est le
     * même SQL Server via FreeTDS. L'oublier ferait retomber la production dans la
     * branche MySQL, qui ne pose aucune contrainte.
     */
    private function isSqlServer(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['sqlsrv', 'dblib'], true);
    }
}
