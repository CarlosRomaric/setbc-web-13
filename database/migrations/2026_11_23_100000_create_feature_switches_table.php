<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Interrupteurs d'exploitation pilotés depuis le portail développeur.
 *
 * Premier usage : « push_payments », qui coupe tous les paiements Push (voir
 * App\Services\Push\PushPaymentSwitch). L'état vit en base et non dans Redis :
 * un vidage du cache ne doit jamais rouvrir les paiements sans que personne
 * ne l'ait décidé.
 *
 * Une clé absente vaut « activé » : la table vide laisse l'application se
 * comporter comme avant.
 */
class CreateFeatureSwitchesTable extends Migration
{
    public function up()
    {
        Schema::create('feature_switches', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->boolean('enabled')->default(true);
            $table->string('reason', 500)->nullable();
            $table->string('updated_by', 36)->nullable(); // users.id est un UUID
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('feature_switches');
    }
}
