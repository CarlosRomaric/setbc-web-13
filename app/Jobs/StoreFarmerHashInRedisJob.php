<?php


namespace App\Jobs;


use App\Models\Departement;
use App\Models\Farmer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

/**
 * ============================================================================
 *  RÉGÉNÉRATION DE L'ARCHIVE ZIP DES PRODUCTEURS
 * ============================================================================
 *
 * Relance `zip:farmer` (App\Console\Commands\CreateFarmersZipByDepartment) en
 * arrière-plan. C'est le fichier que l'application mobile télécharge via
 * /api/v1/farmers-archive.
 *
 * ⚠️ NE JAMAIS APPELER CETTE COMMANDE DANS UNE REQUÊTE WEB. Elle parcourt TOUS
 * les producteurs de la délégation par lots de 1000, écrit un JSON complet puis
 * un ZIP. Sur une grosse délégation, l'écran resterait figé jusqu'au délai
 * d'expiration.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ L'UNICITÉ PORTE SUR LA DÉLÉGATION, PAS SUR LE DÉPARTEMENT
 * ----------------------------------------------------------------------------
 *
 * La commande reçoit un DÉPARTEMENT, mais elle remonte aussitôt à sa DÉLÉGATION
 * régionale et produit un seul fichier pour toute la délégation. Deux
 * départements différents d'une même délégation déclenchent donc exactement le
 * même travail.
 *
 * Sans cette unicité, une séance de nettoyage de dix numéros Mobile Money
 * lancerait dix régénérations intégrales du même fichier. Avec, les dispatches
 * suivants sont ignorés tant que le premier n'a pas fini.
 *
 * ⚠️ LIMITE ASSUMÉE : un changement survenu pendant qu'une régénération TOURNE
 * déjà n'entrera pas dans le fichier en cours, et son dispatch sera ignoré. Le
 * délai posé au dispatch absorbe les rafales de clics, pas ce cas-là.
 * L'archive est un instantané périodique, pas un miroir temps réel.
 */
class StoreFarmerHashInRedisJob implements ShouldQueue, ShouldBeUnique
{

    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $department;

    /**
     * ⚠️ CES DEUX RÉGLAGES NE SONT PAS DÉCORATIFS.
     *
     * Le superviseur Horizon de ce projet impose `timeout: 60` et `tries: 3` à
     * TOUTES les files (config/horizon.php). Une régénération de grosse
     * délégation dépasse largement une minute : sans redéfinition ici, elle
     * serait TUÉE à 60 secondes puis relancée deux fois — trois traitements
     * lourds pour rien, et toujours aucun fichier produit.
     *
     * Un `timeout` déclaré sur le travail l'emporte sur celui du worker. Il doit
     * rester SOUS le `retry_after` de la connexion redis (1250 s, voir
     * config/queue.php) : au-delà, la file relâcherait le travail alors qu'il
     * tourne encore, et deux exemplaires écriraient le même fichier ensemble.
     *
     * `tries = 1` : on ne relance pas un traitement aussi lourd à l'aveugle. Un
     * échec est journalisé, et la prochaine modification le redéclenchera.
     */
    public $timeout = 1200;
    public $tries = 1;

    /** Filet de sécurité : le verrou d'unicité se libère au bout de 20 minutes. */
    public $uniqueFor = 1200;

    /**
     * StoreFarmerHashInRedisJob constructor.
     * @param $department
     */
    public function __construct($department)
    {
        $this->department = $department;
    }

    /**
     * La clé d'unicité : la DÉLÉGATION, pas le département — c'est l'unité de
     * travail réelle de `zip:farmer` (voir l'en-tête de cette classe).
     *
     * Le repli sur le nom du département couvre le cas où la délégation ne se
     * résout pas : on déduplique alors moins finement, plutôt que pas du tout.
     */
    public function uniqueId(): string
    {
        $departement = Departement::whereName($this->department)->first();

        return (string) ($departement->delegation_id ?? $this->department);
    }

    public function handle()
    {
        Artisan::call("zip:farmer", [
            '--departement' => $this->department
        ]);

        // $hashValue = "";
        // Farmer::query()
        //     ->where('departement', '=', $this->department)
        //     ->chunk(5000, function ($records) use (&$hashValue) {
        //         $tempHashValue = hash('sha256', $records);
        //         $hashValue = hash('sha256', $hashValue.$tempHashValue);
        //         return $hashValue;
        //     });

        // $redis = Redis::connection();
        // $redis->set(Str::upper("FARMER_HASH_$this->department"), $hashValue);
    }

}
