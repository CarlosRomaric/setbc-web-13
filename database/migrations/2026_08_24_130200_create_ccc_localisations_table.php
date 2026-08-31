<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  TRADUIRE UN CODE DÉPARTEMENT DU CONSEIL EN DÉPARTEMENT SETBC
 * ============================================================================
 *
 * Le Conseil situe une coopérative avec `OPERATEURS.CODE_DEPART`, un code à cinq
 * ou six caractères comme « 08002 ». SETBC, lui, a sa propre table
 * `departements`, dont la clé métier `code_ccc` tient sur deux caractères.
 *
 * ----------------------------------------------------------------------------
 *  LES DEUX NUMÉROTATIONS NE COÏNCIDENT PAS
 * ----------------------------------------------------------------------------
 *
 * On serait tenté de lire « 08002 » comme « délégation 08, département 002 » et
 * d'en déduire le `code_ccc` « 02 ». Cela ne marche pas : la délégation 08
 * (DUEKOUE) porte chez nous les codes 04, 12, 16, 32, 33, 40, 46, 69 et 75 — il
 * n'y a pas de « 02 ». Ce sont deux systèmes de numérotation différents, et le
 * référentiel qui les relie n'est pas lisible par notre compte sur DATA-VM-2
 * (voir docs/linked-servers/SICOPS.md § 8).
 *
 * ----------------------------------------------------------------------------
 *  ALORS ON NE DEVINE PAS : ON DÉDUIT DES DONNÉES EXISTANTES
 * ----------------------------------------------------------------------------
 *
 * SETBC connaît déjà quelque 2 673 coopératives qui ont un équivalent chez le
 * Conseil, appariées par leur matricule. Pour chacune, on connaît DÉJÀ les deux
 * bouts : son `CODE_DEPART` chez le Conseil, et son département chez nous.
 *
 * La commande « ccc:calibrate-departements » exploite ce recouvrement pour
 * construire la correspondance à partir de faits observés, et non d'une théorie.
 * Elle ne retient un code que si l'association est franche, et LAISSE DE CÔTÉ,
 * en les signalant, ceux qui pointent vers plusieurs départements.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI UN CODE ABSENT DOIT BLOQUER LA REPRISE
 * ----------------------------------------------------------------------------
 *
 * ⚠️ Ce n'est pas un champ de confort qu'on pourrait laisser vide.
 *
 * À la validation, App\Nova\Actions\ValidateCooperative fait :
 *
 *      $departement = Departement::find($sign->departement);
 *      $agribusiness->departement = $departement->name;      // aucun garde
 *
 * Un département non résolu ne produit donc pas un message d'erreur poli : il
 * produit une ERREUR FATALE dans l'action Nova, au nez de l'agent qui valide.
 * Le même défaut existe dans l'API (AgribusinessController).
 *
 * Une coopérative dont le code n'est pas dans cette table est donc écartée avec
 * le motif « departement_inconnu », et apparaît au rapport. C'est ce compteur
 * qui indique le travail de calibration restant.
 */
class CreateCccLocalisationsTable extends Migration
{
    public function up()
    {
        Schema::create('ccc_localisations', function (Blueprint $table) {
            $table->id();

            /** Le code du Conseil, ex. « 08002 ». */
            $table->string('code_depart', 6)->unique();

            /** Le département SETBC correspondant. */
            $table->unsignedBigInteger('departement_id');

            /** L'identifiant de délégation SETBC (« 01 ».. « 13 »), pour contrôle. */
            $table->string('delegation_identifier', 2)->nullable();

            /**
             * Sur combien de coopératives déjà appariées cette correspondance
             * a-t-elle été observée, et dans quelle proportion.
             *
             * Une correspondance vue sur 40 coopératives à 100 % ne se relit pas
             * comme une correspondance vue une seule fois : ces deux colonnes
             * permettent à un humain de trier ce qui mérite un contrôle.
             */
            $table->unsignedInteger('occurrences')->default(0);
            $table->unsignedTinyInteger('confiance')->default(0);

            /** Posée à la main plutôt que déduite : ne pas écraser à la calibration. */
            $table->boolean('verrouillee')->default(false);

            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('ccc_localisations');
    }
}
