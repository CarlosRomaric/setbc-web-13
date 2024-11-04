<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use App\Mail\ExpiringDepotVentesMail;
use App\Models\Agribusiness;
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
    protected $description = 'Récupère la liste des coopératives ayant des achats en dépôt vente qui expirent dans 2 semaines ou qui ont déjà expiré';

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
        // Date d'expiration dans 2 semaines
        $futureDueDate = Carbon::now()->addWeeks(2);
        // Date d'aujourd'hui
        $currentDate = Carbon::now();
        

        // Requête pour récupérer les coopératives avec des dépôts vente expirant dans 2 semaines ou déjà expirés
        // $agribusinesses = DB::table('agribusinesses')
        //     ->join('depotventes', 'agribusinesses.id', '=', 'depotventes.agribusiness_id')
        //     ->where('depotventes.due_date', '<=', $futureDueDate)
        //     ->select(
        //         'agribusinesses.id',
        //         'agribusinesses.name',
        //         'agribusinesses.reference',
        //         'agribusinesses.sigle',
        //         'agribusinesses.departement',
        //         'agribusinesses.city',
        //         'agribusinesses.phone',
        //         'agribusinesses.manager',
        //         'depotventes.due_date'
        //     )
        //     ->get();
        $agribusinesses = Agribusiness::with(['depotventes.farmer','farmers'])
                                 ->whereHas('depotventes',function($query) use ($futureDueDate){
                                    $query->where('due_date','<=',$futureDueDate);
                                 })
                                 ->get();

       

       

        Log::info($futureDueDate);
        Log::info($currentDate);
        Log::info($agribusinesses);
        
         // Afficher les résultats
         if ($agribusinesses->isEmpty()) {
            $this->info('Aucune coopérative n\'a de dépôt vente arrivant à expiration dans 2 semaines ou déjà expiré.');
        } else {
            $this->info('Liste des coopératives avec des dépôts vente qui expirent bientôt ou sont expirés :');
            
            foreach ($agribusinesses as $agribusiness) {
                
                foreach ($agribusiness->depotventes as $depotvente) {
                    $status = ($depotvente->due_date < $currentDate) ? 'Expiré' : 'Expirant bientôt';
                    $producteur = $depotvente->farmer ? $depotvente->farmer : 'N/A'; // Assurez-vous que le producteur est récupéré
                    
                    $montant = $depotvente->purchase->purchaseItems->reduce(function ($total, $item) {
                        return $total + $item->amount;
                    }, 0);
                    $montant = format_amount($montant);
                    
                    // Récupérer les utilisateurs de la coopérative avec le type "COOPERATIVE"
                    $users = DB::table('users')
                        ->where('agribusiness_id', $agribusiness->id)
                        ->where('type', 'COOPERATIVE')
                        ->where('is_active', true)
                        ->select('email', 'firstname', 'lastname')
                        ->get();

                                                                                                                     
            
                    // Envoi d'un email à chaque utilisateur trouvé
                    foreach ($users as $user) {
                        if ($user->email) {
                            $this->info("Envoi de l'email à : " . $user->firstname . " " . $user->lastname . " - " . $user->email);
            
                            // Inclure le nom du producteur et le montant dans l'email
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

        return 0;
    }
}
