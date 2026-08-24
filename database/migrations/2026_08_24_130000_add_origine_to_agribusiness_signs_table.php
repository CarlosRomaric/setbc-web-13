<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  D'OÙ VIENT CETTE DEMANDE DE CRÉATION DE COOPÉRATIVE ?
 * ============================================================================
 *
 * Jusqu'ici, toutes les lignes de `agribusiness_signs` venaient du même endroit :
 * une coopérative avait rempli le formulaire public en deux étapes. La question
 * « qui a saisi ça ? » n'avait donc qu'une seule réponse possible, et personne
 * n'avait besoin de la poser.
 *
 * Ce n'est plus vrai. SETBC sait désormais fabriquer une demande tout seul, à
 * partir du référentiel du Conseil (SICOPS / SYDORE), quand une coopérative
 * obtient son agrément de campagne. Les deux sortes de demandes se retrouvent
 * dans la MÊME table et suivent EXACTEMENT le même circuit de validation.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI L'AGENT DU BACK-OFFICE DOIT POUVOIR LES DISTINGUER
 * ----------------------------------------------------------------------------
 *
 * Parce qu'elles ne se relisent pas de la même façon :
 *
 *   - une demande « formulaire » a été saisie par un humain qui connaît sa
 *     coopérative : ses données valent ce que vaut sa saisie ;
 *   - une demande « ccc » a été recopiée d'un référentiel. Certaines de ses
 *     valeurs sont DÉDUITES et méritent un coup d'œil avant validation :
 *     le découpage nom/prénoms du PCA (le Conseil ne stocke qu'un seul champ
 *     « REPRESENTANT »), et surtout les ADRESSES EMAIL, que le Conseil ne
 *     détient pas du tout et que nous fabriquons — elles ne reçoivent rien.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI PAS DE COLONNE « STATUT » AU PASSAGE
 * ----------------------------------------------------------------------------
 *
 * On pourrait être tenté d'en profiter. Non : dans SETBC l'état d'une demande
 * est DÉDUIT — elle est en attente tant que son matricule n'a pas d'équivalent
 * dans `agribusinesses.reference`, et un rejet est une suppression de la ligne
 * (voir App\Http\Livewire\AgribusinessSign\Table). Ajouter un statut ici
 * créerait une SECONDE vérité, qui finirait fatalement par contredire la
 * première. Cette migration ne fait qu'ajouter une provenance, pas un état.
 */
class AddOrigineToAgribusinessSignsTable extends Migration
{
    public function up()
    {
        Schema::table('agribusiness_signs', function (Blueprint $table) {
            /**
             * « formulaire » (saisie humaine) ou « ccc » (recopié du Conseil).
             *
             * La valeur par défaut fait que TOUTES les lignes existantes, ainsi
             * que toutes celles que le formulaire public écrira, sont marquées
             * « formulaire » sans qu'on ait à toucher au code du formulaire.
             */
            $table->string('origine', 16)->default('formulaire');

            /**
             * L'agrément SYDORE qui a déclenché la création, ex. « 2026-SC110345-2025 ».
             *
             * Toujours nul pour une demande saisie à la main. C'est le fil qui
             * permet, en cas de doute sur une valeur, de remonter à la ligne
             * `agrement_op` d'origine — et à la ligne correspondante de notre
             * table miroir `ccc_agrement_states`.
             */
            $table->string('ccc_agrement_id', 22)->nullable()->index();
        });
    }

    public function down()
    {
        Schema::table('agribusiness_signs', function (Blueprint $table) {
            $table->dropIndex(['ccc_agrement_id']);
            $table->dropColumn(['origine', 'ccc_agrement_id']);
        });
    }
}
