<?php

namespace App\Console\Commands;

use App\Models\Purchase;
use Illuminate\Console\Command;

class addAmountCashPurchaseDepositSale extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'purchase:cashAmount';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'pour les transactions en dépot ventes payé ajouter 0 dans les transactions régler en espèces';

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
       $purchases = Purchase::all();

       foreach ($purchases as $purchase) {
            $totalAmount = $purchase->purchaseItems->reduce(function ($total, $item) { return $total + $item->amount; }, 0);
            if(($purchase->depotventes->first()!==null) && $purchase->depotventes->first()->status==1){
                $purchase->status = 'PAYE';
                $purchase->amount_push = $totalAmount;
                $purchase->cash_amount = 0;
                $purchase->save();
            }elseif($purchase->depotventes()->first()){
                if($purchase->depotventes->first()){
                    $purchase->cash_amount = $totalAmount - $purchase->amount_push;
                    $purchase->save();
                }
                
               
            }
       }

       return 'la commande a bien été enregistré';
    }
}
