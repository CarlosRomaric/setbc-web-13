<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Farmer;
use App\Models\User;
use App\Models\Agribusiness;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class ExportExcelProducteurPreregistre extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'excel:producteur-preregistre {--start= : Starting date (YYYY-MM-DD)} {--end= : Ending date (YYYY-MM-DD)} {--email= : Email address to send the report}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Export pre-registered farmers (KYC = -2) data to a CSV file.';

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
        $startDate = $this->option('start');
        $endDate = $this->option('end');
        $email = $this->option('email');
        
        // Use provided dates or default values
        $starting_date = $startDate ? $startDate . " 00:00:00" : date('Y-m-01 00:00:00');
        $ending_date = $endDate ? $endDate . " 23:59:59" : date('Y-m-t 23:59:59');

        // Get farmers with KYC = -2 within the date range
        //
        // ⚠️ Le -2 est compare en CHAINE, jamais en entier. `farmers.kyc` est une
        // colonne texte (varchar en local, nvarchar en prod) et la prod contient
        // des lignes valant litteralement '(NULL)'. Comparer a l'entier -2 fait
        // convertir TOUTE la colonne en int cote SQL Server (l'int l'emporte sur
        // le nvarchar) et la commande tombe avant d'avoir lu une seule ligne :
        //   SQLSTATE[22018] Conversion failed when converting the nvarchar value
        //   '(NULL)' to data type int.
        // C'etait le dernier endroit du code a comparer en entier ; tous les
        // autres (FarmerPreRegisterTable, FarmerPreRegisterExcelJob,
        // DeveloperFarmerExtractionController, MobileStatisticsController,
        // StatsService) utilisent deja la chaine.
        $farmers = Farmer::where('kyc', '-2')
            ->whereBetween('created_at', [$starting_date, $ending_date])
            ->get();

        // Fichier temporaire au nom unique, supprime apres l'envoi du mail.
        //
        // ⚠️ Ne pas revenir a un nom fixe dans storage/. L'ancien chemin
        // (storage/producteurs_preregistres_<debut>_to_<fin>.csv) n'etait jamais
        // supprime : un lancement manuel en setbc.ci laissait un fichier en 644
        // que le worker (www-data) ne pouvait plus ecraser pour la meme periode —
        // "fopen(...): Failed to open stream: Permission non accordee". Et les
        // CSV, pleins de noms et de telephones de producteurs, s'accumulaient.
        // tempnam() cree le fichier en 0600 au nom de l'utilisateur courant ; le
        // nom joint au mail est fixe plus bas par setFilename(), pas par ce chemin.
        $csvFilePath = tempnam(sys_get_temp_dir(), 'producteurs_preregistres_');

        // Open the file for writing
        $file = fopen($csvFilePath, 'w');

        // Add UTF-8 BOM for Excel compatibility with French characters
        fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));

        // Write the header row
        fputcsv($file, [
            'ID Producteur',
            'Nom',
            'Prénom',
            'Téléphone',
            'Date Enregistrement',
            'Statut KYC',
            'Délégation',
            'Département',
            'Sous-préfecture',
            'Nom Utilisateur Créateur',
            'Prénom Utilisateur Créateur',
            'Téléphone Utilisateur Créateur',
            'Coopérative',
            'Code Coopérative'
        ]);

        // Start the progress bar
        $bar = $this->output->createProgressBar($farmers->count());
        $bar->start();

        foreach ($farmers as $farmer) {
            // Get the user who created the farmer from the farmer_syncs pivot table
            $farmerSync = DB::table('farmer_syncs')
                ->where('farmer_id', $farmer->id)
                ->where('action', 'created')
                ->orderBy('synced_at', 'asc')
                ->first();

            $creatorUser = null;
            $agribusiness = null;

            if ($farmerSync) {
                $creatorUser = User::find($farmerSync->user_id);
                if ($creatorUser && $creatorUser->agribusiness_id) {
                    $agribusiness = Agribusiness::find($creatorUser->agribusiness_id);
                }
            } elseif ($farmer->agribusiness_id) {
                // Fallback to farmer's agribusiness if no sync record
                $agribusiness = Agribusiness::find($farmer->agribusiness_id);
            }

            $obj = [
                'id' => $farmer->id,
                'nom' => $farmer->lastname ?? '',
                'prenom' => $farmer->firstname ?? '',
                'telephone' => $farmer->phone ?? '',
                'date_enregistrement' => Carbon::parse($farmer->created_at)->format('Y-m-d H:i:s'),
                'kyc_status' => 'Pré-enregistré',
                'delegation' => $farmer->delegation ?? '',
                'departement' => $farmer->departement ?? '',
                'sub_prefecture' => $farmer->sub_prefecture ?? '',
                'nom_utilisateur_createur' => $creatorUser->lastname ?? 'N/A',
                'prenom_utilisateur_createur' => $creatorUser->firstname ?? 'N/A',
                'telephone_utilisateur_createur' => $creatorUser->phone ?? 'N/A',
                'cooperative' => $agribusiness->name ?? 'N/A',
                'code_cooperative' => $agribusiness->reference ?? 'N/A'
            ];

            // Write the data row to the CSV file
            fputcsv($file, $obj);

            // Advance the progress bar
            $bar->advance();
        }

        // Close the file
        fclose($file);

        // Finish the progress bar
        $bar->finish();

        $this->info("\nPre-registered farmers data has been exported to " . $csvFilePath);
        $this->info("Total farmers exported: " . $farmers->count());

        // Send email - use default email if not provided
        $recipients = $email ? [$email] : ['e.botcheme@push-ci.com'];
        
        try {
            Mail::send([], [], function ($message) use ($csvFilePath, $recipients, $starting_date, $ending_date, $farmers) {
                $message->to($recipients)
                    ->subject('SETBC | Export Producteurs Pré-enregistrés (' . date('d/m/Y', strtotime($starting_date)) . ' - ' . date('d/m/Y', strtotime($ending_date)) . ')')
                    // Laravel 9 : Symfony Mailer remplace SwiftMailer — attach() avec
                    // options au lieu de Swift_Attachment, html() au lieu de setBody().
                    ->attach($csvFilePath, [
                        'as' => 'producteurs_preregistres_' . date('Y-m-d', strtotime($starting_date)) . '_' . date('Y-m-d', strtotime($ending_date)) . '.csv',
                        'mime' => 'text/csv',
                    ]);

                // ⚠️ html() part en DERNIER : c'est une méthode de l'Email Symfony
                // (relayée par __call), qui ne renvoie pas le Message de Laravel.
                $message->html(
                    '<p>Bonjour,</p>
                    <p>Veuillez trouver ci-joint le rapport des producteurs pré-enregistrés (KYC = -2) pour la période du ' .
                    date('d/m/Y', strtotime($starting_date)) . ' au ' . date('d/m/Y', strtotime($ending_date)) . '.</p>
                    <p>Nombre total de producteurs : <strong>' . $farmers->count() . '</strong></p>
                    <p>Cordialement,<br>SETBC</p>'
                );
            });
        } finally {
            @unlink($csvFilePath);
        }

        $this->info("Email sent to: " . implode(', ', $recipients));

        return 0;
    }
}