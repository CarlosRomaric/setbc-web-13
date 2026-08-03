<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  LA GRILLE DES FRAIS MOBILE MONEY
 * ============================================================================
 *
 * Une ligne = UNE RÈGLE TARIFAIRE : « chez tel opérateur, pour un montant compris
 * entre X et Y, les frais valent tant ». L'application mobile télécharge cette
 * grille et l'affiche au délégué et au producteur AVANT de valider un achat, pour
 * qu'ils sachent ce que le transfert va coûter.
 *
 * ⚠️ CES FRAIS SONT PUREMENT INFORMATIFS.
 * On ne retranche RIEN du montant versé au producteur, on ne facture rien : on
 * affiche. C'est pour cela qu'il n'y a ici aucune colonne « qui paie » et aucune
 * écriture correspondante sur les achats. Le jour où les frais seront réellement
 * prélevés, il faudra ajouter sur « purchases » une copie figée du montant des
 * frais et de la règle appliquée — sinon un changement de grille réécrirait le
 * passé.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI UNE TABLE, ET PAS UN FICHIER DE CONFIG
 * ----------------------------------------------------------------------------
 *
 * Les tarifs sont décidés par les opérateurs, pas par les développeurs. En
 * config, chaque changement de tarif imposerait un commit, un déploiement et un
 * « php artisan config:cache ». Ici, un gestionnaire les met à jour lui-même
 * depuis l'écran « Frais Mobile Money » (permission FRAIS MOBILE MONEY GESTION).
 *
 * Le fichier config/mobile-money.php ne garde donc que ce qui ne change jamais :
 * la liste des opérateurs, la devise, et la durée de mise en cache de la grille.
 *
 * ----------------------------------------------------------------------------
 *  LES TROIS FORMES DE TARIF (colonne « kind »)
 * ----------------------------------------------------------------------------
 *
 *   FIXED   -> frais = fixed_amount                       (ex. 100 F)
 *   PERCENT -> frais = montant × percent_rate %           (ex. 1,5 %)
 *   MIXED   -> frais = fixed_amount + montant × percent_rate %  (les deux)
 *
 * Et comme les opérateurs publient presque toujours leurs frais PAR TRANCHE DE
 * MONTANT, chaque règle porte sa tranche (min_amount / max_amount). Une grille
 * « 0-5 000 F → 25 F ; 5 001-10 000 F → 50 F » s'écrit donc en deux lignes FIXED.
 */
class CreateMobileMoneyFeesTable extends Migration
{
    public function up()
    {
        Schema::create('mobile_money_fees', function (Blueprint $table) {
            $table->uuid('id')->primary();

            /**
             * L'opérateur visé : 'ORANGE', 'MTN', 'MOOV'… ou NULL pour « tous ».
             *
             * NULL sert de règle de repli : on peut saisir une grille générale et
             * ne détailler que l'opérateur qui s'en écarte. Le résolveur préfère
             * toujours la règle nommée à la règle NULL (voir FeeCalculator).
             */
            $table->string('operator', 30)->nullable();

            /** 'FIXED', 'PERCENT' ou 'MIXED'. Valeurs tenues par le modèle MobileMoneyFee. */
            $table->string('kind', 20)->default('FIXED');

            /**
             * La tranche de montant, bornes INCLUSES, en FCFA.
             * max_amount à NULL = « et au-delà », pour la dernière tranche.
             */
            $table->unsignedBigInteger('min_amount')->default(0);
            $table->unsignedBigInteger('max_amount')->nullable();

            /** La part fixe des frais, en FCFA. Ignorée si kind = PERCENT. */
            $table->unsignedBigInteger('fixed_amount')->default(0);

            /**
             * Le taux, EN POURCENTAGE et non en fraction : 1.500 signifie 1,5 %.
             *
             * C'est ce que le gestionnaire lit sur la grille de l'opérateur, donc
             * ce qu'il saisit tel quel — une conversion mentale de moins, une
             * erreur de saisie en moins. Ignoré si kind = FIXED.
             */
            $table->decimal('percent_rate', 6, 3)->default(0);

            /**
             * Plancher et plafond de frais, en FCFA (facultatifs).
             * Les opérateurs plafonnent souvent les frais en pourcentage : « 1 %,
             * au maximum 2 000 F ». Sans ces bornes, un gros achat afficherait un
             * montant de frais que personne ne paie réellement.
             */
            $table->unsignedBigInteger('min_fee')->nullable();
            $table->unsignedBigInteger('max_fee')->nullable();

            /**
             * Un libellé court montré dans l'application mobile, à côté du montant
             * (« Frais Orange Money »). Facultatif : à défaut, le mobile affiche
             * simplement « Frais ».
             */
            $table->string('label', 120)->nullable();

            /**
             * Interrupteur. Désactiver plutôt que supprimer permet de retirer une
             * règle de la grille sans perdre sa trace, et de la remettre en un clic.
             */
            $table->boolean('is_active')->default(true);

            /** Le gestionnaire qui a saisi la règle. Nullable : les seeders n'en ont pas. */
            $table->uuid('created_by')->nullable();

            $table->timestamps();

            /**
             * La requête réelle du résolveur : « les règles actives de cet
             * opérateur dont la tranche commence avant ce montant ».
             */
            $table->index(['is_active', 'operator', 'min_amount'], 'mmf_lookup');
        });
    }

    public function down()
    {
        Schema::dropIfExists('mobile_money_fees');
    }
}
