<?php

namespace App\Console\Commands;

use App\Support\Interblocage;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ChangeStatusChargements extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'chargement:statut';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Change le statut des chargements après 3min d\'inactivité';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $limite = $this->pourLaBase(now()->subMinutes(3));

        // Pourquoi deux temps, et un UPDATE par chargement.
        //
        // 18/11/2026 : l'auto-jointure sur tout chargement_items (2,3 milliards
        // de paires) a été remplacée par MAX(created_at) : 2 s de calcul.
        // 19/11/2026 : certains passages duraient pourtant encore 3 à 5 min
        // (07:45, 08:27, 08:33) et gelaient tout ce qui touche chargements
        // (scans, pauses, création au BO), relâché à la seconde où la commande
        // finissait, avec trois deadlocks à la clé. Faute d'index sur status,
        // un UPDATE global pose un verrou U sur chacune des 16 000 lignes : la
        // moindre ligne tenue par une autre transaction l'arrête, et pendant
        // qu'il attend il garde en X les chargements déjà passés « En attente »,
        // justement ceux que les TPE reviennent scanner ou mettre en pause.
        //
        // Désormais : 1) lecture des candidats, sans verrou (RCSI) ;
        // 2) un UPDATE par id, sur la clé primaire, qui revérifie la règle (un
        // scan a pu arriver entre-temps) et n'attend pas un verrou plus de 2 s.
        // Une ligne occupée est laissée au passage suivant, 3 min plus tard.
        $this->limiterLAttenteDesVerrous();

        try {
            $candidats = $this->inactifs(DB::table('chargements'), $limite)->pluck('id');
        } catch (QueryException $e) {
            if (! Interblocage::estCause($e)) {
                throw $e;
            }
            $this->warn('Chargements verrouillés : passage reporté au suivant.');

            return 0;
        }

        $bascules = 0;
        $occupes = [];
        foreach ($candidats as $id) {
            try {
                $bascules += $this->basculer((string) $id, $limite);
            } catch (QueryException $e) {
                if (! Interblocage::estCause($e)) {
                    throw $e;
                }
                $occupes[] = (string) $id;
            }
        }

        if ($occupes) {
            Log::info('chargement:statut : chargements verrouillés laissés au passage suivant', ['ids' => $occupes]);
        }

        $this->info("$bascules chargement(s) mis en attente après 3 minutes d'inactivité"
            . ($occupes ? ', ' . count($occupes) . ' verrouillé(s) laissé(s) au passage suivant' : ''));

        return 0;
    }

    /**
     * Passe un chargement « En attente » si la règle tient toujours. Requête
     * autonome (sans transaction ouverte) : le verrou ne dure que l'UPDATE.
     */
    protected function basculer(string $id, string $limite): int
    {
        return $this->inactifs(DB::table('chargements')->where('id', $id), $limite)
            ->update(['status' => 'En attente']);
    }

    /**
     * « Démarré » et dernier scan avant $limite. Un chargement sans aucun sac
     * (MAX = NULL) n'est pas concerné.
     */
    private function inactifs(Builder $chargements, string $limite): Builder
    {
        return $chargements
            ->where('status', 'Démarré')
            ->where(
                DB::raw('(SELECT MAX(ci.created_at) FROM chargement_items ci WHERE ci.chargement_id = chargements.id)'),
                '<',
                $limite
            );
    }

    /**
     * Session de la commande seulement (un processus PHP neuf à chaque
     * passage) : au-delà de 2 s, l'UPDATE échoue au lieu d'attendre.
     */
    private function limiterLAttenteDesVerrous(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlsrv') {
            DB::statement('SET LOCK_TIMEOUT 2000');
        } elseif ($driver === 'mysql') {
            DB::statement('SET SESSION innodb_lock_wait_timeout = 2');
        }
    }

    /**
     * Sur SQL Server, une date « Y-m-d H:i:s » est lue selon la langue de la
     * connexion : format sans séparateurs, comme App\Services\Chargement\ClotureChargement.
     */
    private function pourLaBase(Carbon $date): string
    {
        return DB::connection()->getDriverName() === 'mysql'
            ? $date->format('Y-m-d H:i:s')
            : $date->format('Ymd H:i:s');
    }
}
