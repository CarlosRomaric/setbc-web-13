<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  LA TABLE DES VÉRIFICATIONS DE NUMÉRO MOBILE MONEY
 * ============================================================================
 *
 * Quand un délégué saisit un numéro Mobile Money qui n'est PAS celui enregistré
 * pour le producteur, on doit s'assurer que le producteur contrôle bien ce
 * numéro : on lui y envoie un code, qu'il dicte au délégué. Une ligne de cette
 * table = une demande de code, et la preuve de ce qui s'est passé ensuite.
 *
 * ----------------------------------------------------------------------------
 *  CE QU'ON A APPRIS DE LA TABLE phone_codes, ET QU'ON NE REFAIT PAS
 * ----------------------------------------------------------------------------
 *
 * L'application a déjà une table de codes par SMS (phone_codes, pour la
 * réinitialisation de mot de passe). Elle porte quatre défauts, et chacun a
 * dicté une colonne ici :
 *
 *   1. Elle n'a AUCUNE colonne d'expiration. Le SMS promet « valide 24h » et
 *      rien ne le vérifie : un code de l'an dernier fonctionne encore. D'où
 *      « expires_at » — l'expiration existe dans le schéma, pas dans un texte.
 *
 *   2. Le code n'y est jamais consommé : il reste rejouable indéfiniment. D'où
 *      « purchase_reference » : une fois renseignée, l'OTP a servi et ne peut
 *      plus resservir.
 *
 *   3. Sa colonne « code » est UNIQUE globalement, sur 90 000 valeurs possibles.
 *      Deux producteurs ne peuvent donc pas tirer le même code — ce qui n'a aucun
 *      sens et finit mathématiquement en collision. Ici, « code_hash » n'est ni
 *      unique ni indexé : on retrouve la ligne par (producteur, numéro).
 *
 *   4. Elle stocke le code EN CLAIR. Ici il est haché : une fuite de la base ne
 *      donne aucun code utilisable.
 *
 * ----------------------------------------------------------------------------
 *  COMPATIBILITÉ MySQL (local) / SQL SERVER (qualité + production)
 * ----------------------------------------------------------------------------
 *
 * Cette base tourne sur deux moteurs. Trois précautions, toutes délibérées :
 *
 *   • dateTime() et NON timestamp(). Sur MySQL, « timestamp » convertit
 *     automatiquement les fuseaux horaires à l'écriture et à la lecture, et
 *     s'arrête en 2038 ; sur SQL Server, le même appel produit un « datetime »
 *     qui ne convertit rien. Une expiration qui se décale d'un fuseau selon le
 *     moteur serait un trou de sécurité invisible. dateTime() donne DATETIME des
 *     deux côtés : même comportement partout.
 *
 *   • Chaînes indexées COURTES (20 et 100). MySQL/InnoDB plafonne la taille des
 *     index, et en utf8mb4 chaque caractère compte pour 4 octets. Un index sur
 *     un string(255) par défaut passe sur MySQL récent mais casse sur les
 *     versions plus anciennes.
 *
 *   • « unsigned » n'existe pas sur SQL Server et y est ignoré. Sans conséquence
 *     pour attempts (le tinyint SQL Server va déjà de 0 à 255), mais à savoir :
 *     un unsignedInteger y devient un int SIGNÉ.
 *
 * Enfin, la collation ne peut pas nous mordre : le code n'est JAMAIS comparé en
 * SQL. On lit la ligne, puis Hash::check() compare en PHP. Que SQL Server soit
 * configuré sensible ou insensible à la casse n'a donc aucun effet sur la
 * sécurité.
 */
class CreateOtpVerificationsTable extends Migration
{
    public function up()
    {
        Schema::create('otp_verifications', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuid('farmer_id');

            /**
             * Le numéro enregistré du producteur, FIGÉ au moment de la demande.
             *
             * On le recopie au lieu de le relire plus tard sur la fiche : si le
             * numéro du producteur change entre-temps, la preuve doit refléter ce
             * qui était vrai à l'instant du consentement, pas ce qui est vrai
             * aujourd'hui. Une preuve qui bouge n'est pas une preuve.
             */
            $table->string('farmer_phone', 20)->nullable();

            /** Le numéro Mobile Money saisi par le délégué : la cible du SMS. */
            $table->string('mobile_money_phone', 20);

            /** Le code haché. Ni unique, ni indexé : voir l'en-tête, défauts 3 et 4. */
            $table->string('code_hash', 255);

            $table->dateTime('expires_at');

            /** Essais de vérification consommés. Au-delà de la limite, le code est mort. */
            $table->unsignedTinyInteger('attempts')->default(0);

            /** Posé quand le producteur a dicté le bon code : la preuve du consentement. */
            $table->dateTime('verified_at')->nullable();

            /**
             * La référence de l'achat qui a utilisé cet OTP.
             *
             * Renseignée APRÈS coup, car l'achat n'existe pas encore au moment de
             * l'envoi du code : PurchaseController::store crée l'achat et génère sa
             * référence dans le même appel. C'est aussi ce qui rend l'OTP à usage
             * unique — on n'accepte de l'inscrire que si la colonne est nulle.
             */
            $table->string('purchase_reference', 100)->nullable();

            /** Le délégué à l'origine de la demande : la traçabilité. */
            $table->uuid('created_by');

            $table->timestamps();

            /** La recherche réelle : « l'OTP en cours pour ce producteur et ce numéro ». */
            $table->index(['farmer_id', 'mobile_money_phone']);

            /** Purge des lignes périmées. */
            $table->index('expires_at');

            /** Lecture par l'API de transfert : « à quel numéro pour cet achat ? ». */
            $table->index('purchase_reference');
        });
    }

    public function down()
    {
        Schema::dropIfExists('otp_verifications');
    }
}
