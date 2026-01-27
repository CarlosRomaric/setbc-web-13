<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use App\Mail\ExpiringDepotVentesMail;
use App\Models\Agribusiness;
use App\Models\Depotvente;
use Carbon\Carbon;
use Log;

class ExpiringDepotVentes extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'depotventes:expiring';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Envoie des rappels pour les dépôts vente expirant dans 5 jours ou en retard de 1 semaine';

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
        $currentDate = Carbon::now()->startOfDay();

        // 1. Dépôts vente expirant dans 5 jours (entre aujourd'hui et J+5)
        $futureDueDate = Carbon::now()->addDays(5)->endOfDay();

        // 2. Dépôts vente en retard d'une semaine (date d'échéance = il y a 7 jours)
        $oneWeekOverdueStart = Carbon::now()->subDays(7)->startOfDay();
        $oneWeekOverdueEnd = Carbon::now()->subDays(7)->endOfDay();

        $this->info('=== Traitement des dépôts vente ===');

        // Traiter les dépôts vente expirant dans 5 jours
        $this->info('');
        $this->info('>> Dépôts vente expirant dans les 5 prochains jours :');
        $this->processDepotVentes(
            $currentDate,
            $futureDueDate,
            'Expirant bientôt',
            function($query) use ($currentDate, $futureDueDate) {
                $query->where('due_date', '>=', $currentDate)
                      ->where('due_date', '<=', $futureDueDate)
                      ->where('status', 0);
            }
        );

        // Traiter les dépôts vente en retard d'une semaine
        $this->info('');
        $this->info('>> Dépôts vente en retard de 1 semaine :');
        $this->processDepotVentes(
            $currentDate,
            $futureDueDate,
            'En retard de 1 semaine',
            function($query) use ($oneWeekOverdueStart, $oneWeekOverdueEnd) {
                $query->where('due_date', '>=', $oneWeekOverdueStart)
                      ->where('due_date', '<=', $oneWeekOverdueEnd)
                      ->where('status', 0);
            }
        );

        return 0;
    }

    /**
     * Traite et envoie les emails pour les dépôts vente correspondant aux critères.
     */
    private function processDepotVentes($currentDate, $futureDueDate, $status, $queryCallback)
    {
        // Utiliser le constrained eager loading pour charger uniquement les depotventes qui correspondent
        $agribusinesses = Agribusiness::with([
                'depotventes' => function($query) use ($queryCallback) {
                    $queryCallback($query);
                    $query->with(['farmer', 'purchase.purchaseItems']);
                }
            ])
            ->whereHas('depotventes', $queryCallback)
            ->get();

        if ($agribusinesses->isEmpty()) {
            $this->info('Aucun dépôt vente trouvé.');
            return;
        }

        foreach ($agribusinesses as $agribusiness) {
            // Les depotventes sont déjà filtrés grâce au constrained eager loading
            foreach ($agribusiness->depotventes as $depotvente) {
                $producteur = $depotvente->farmer ?: null;

                $montant = $depotvente->purchase && $depotvente->purchase->purchaseItems
                    ? $depotvente->purchase->purchaseItems->sum('amount')
                    : 0;
                $montant = format_amount($montant);

                // TODO: Remettre la récupération des utilisateurs de la coopérative après les tests
                // $users = DB::table('users')
                //     ->where('agribusiness_id', $agribusiness->id)
                //     ->where('type', 'COOPERATIVE')
                //     ->where('is_active', true)
                //     ->select('email', 'firstname', 'lastname')
                //     ->get();

                // Emails de test
                $testEmails = [
                    'i.fleifel@push-ci.com',
                    'a.nadou@push-ci.com',
                    'r.gnaba@push-ci.com',
                    's.ehui@push-ci.com',
                ];

                $users = collect($testEmails)->map(function($email) {
                    return (object) [
                        'email' => $email,
                        'firstname' => 'Test',
                        'lastname' => 'User',
                    ];
                });

                // Envoi d'un email à chaque utilisateur trouvé
                foreach ($users as $user) {
                    if ($user->email) {
                        $this->info("Envoi de l'email à : " . $user->firstname . " " . $user->lastname . " - " . $user->email . " [" . $status . "]");

                        Mail::to($user->email)->send(new ExpiringDepotVentesMail(
                            $user,
                            $agribusiness,
                            $depotvente->due_date,
                            $status,
                            $producteur,
                            $montant
                        ));
                    } else {
                        $this->warn('L\'utilisateur ' . $user->firstname . ' ' . $user->lastname . ' n\'a pas d\'adresse email.');
                    }
                }
            }
        }
    }
}
