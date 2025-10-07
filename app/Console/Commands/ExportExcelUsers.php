<?php

namespace App\Console\Commands;
use App\Models\User;
use Illuminate\Console\Command;
use App\Models\Purchase;
use Illuminate\Support\Facades\Mail;
use Carbon\Carbon;

class ExportExcelUsers extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'excel:users';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Exports users to a CSV file with progress displayed.';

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

    $starting_date = "2022-10-01 00:00:00";
    $ending_date = "2025-07-31 23:59:59";

    // Define the CSV file path
    $csvFilePath = storage_path('transactions.csv');
    $file = fopen($csvFilePath, 'w');

    // Write the CSV header row
    fputcsv($file, ['ID', 'Firstname', 'Lastname', 'Email', 'Phone', 'Departement', 'Created At']);

    // Fetch users with type 'delegue' in the specified date range, sorted by departement
    $users = User::where('type', 'delegue')
        ->whereBetween('created_at', [$starting_date, $ending_date])
        ->orderBy('departement')
        ->get();

    // Write each user to the CSV
    foreach ($users as $user) {
        fputcsv($file, [
            $user->id,
            $user->firstname,
            $user->lastname,
            $user->email,
            $user->phone,
            $user->departement,
            $user->created_at,
        ]);
    }

    fclose($file);

    // Send the email with the CSV file attached
    Mail::send([], [], function ($message) use ($csvFilePath) {
        $message->to([
            'i.fleifel@panelys.com',
            'e.botcheme@panelys.com'
        ])->subject('SETBC | Rapport Users > 2022')
            ->attach($csvFilePath);
    });

    return 0;

    }
}
