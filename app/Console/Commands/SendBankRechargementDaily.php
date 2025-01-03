<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Rechargement;
use Illuminate\Support\Facades\Mail;

class SendBankRechargementDaily extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'bank:rechargements';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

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

        $rechargements = Rechargement::where('type', 'BANQUE')
            ->where(function ($query) {
                $query->whereBetween('created_at', [now()->subDay()->startOfDay(), now()])
                    ->orWhereBetween('updated_at', [now()->subDay()->startOfDay(), now()]);
            })->get();
        // Define the CSV file path
        $csvFilePath = storage_path('rechargements_' . now()->subDay()->format('Y-m-d') . '.csv');

        // Open the file for writing
        $file = fopen($csvFilePath, 'w');

        fputcsv($file, [
            'reference',
            'cooperative',
            'date',
            'titre',
            'montant',
            'bank',
            'status'
        ]);

        $bar = $this->output->createProgressBar($rechargements->count());
        $bar->start();

        foreach ($rechargements as $rechargement) {
            $obj = [];
            $obj['reference'] = $rechargement->reference;
            $obj['cooperative'] = $rechargement->user->agribusiness->name;
            $obj['date'] = $rechargement->created_at;
            $obj['titre'] = $rechargement->title;
            $obj['montant'] = $rechargement->amount;
            $obj['bank'] = $rechargement->bank;
            $obj['status'] = $rechargement->status;

            fputcsv($file, $obj);
            $bar->advance();

        }

        fclose($file);
        $bar->finish();
        $this->info("\Rechargements data has been exported to " . $csvFilePath);

        Mail::send([], [], function ($message) use ($csvFilePath) {
            $message->to([
                'i.fleifel@push-ci.com',
                'e.botcheme@push-ci.com',
                'agbozia@push-ci.com'
            ])->subject('SETBC | Rapport Rechargements')
                ->attach($csvFilePath);
        });

        return 0;
    }
}
