<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\DepotVente;
use App\Models\Purchase;
use App\Models\PaiementFailed;

class ConvertDv extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'dv:convert {--reference=value} {--total=value} {--push=value}';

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
        $reference = $this->option('reference');
        $amount_total = $this->option('total');
        $amount_push = $this->option('push');
        
        $purchase = Purchase::where('reference',$reference)->get()->first();
        $purchase->amount_push = $amount_push;
        $purchase->status = "IMPAYE";
        $purchase->save();
        $purchase_items = $purchase->purchaseItems;
        $purchase_item_price = $amount_total/count($purchase_items);
        foreach($purchase_items as $pi)
        {
            $pi->amount = $purchase_item_price;
            $pi->save();
        }
        $failed_payment = new PaiementFailed();
        $failed_payment->pos_id=$purchase->user->agribusiness->pos_id;
        $failed_payment->sender=$purchase->user->username_panelys;
        $failed_payment->receiver=$purchase->farmer->phone;
        $failed_payment->amount=$amount_push;
        $failed_payment->type="ONLINE";
        $failed_payment->reference = $purchase->reference;
        $failed_payment->reason="";
        $failed_payment->user_id=$purchase->user_id;
        $failed_payment->status = "IMPAYE";
        $failed_payment->save();


        $dv = DepotVente::where('purchase_id',$purchase->id)->get()->first();
        $dv->delete();

        return 0;
    }
}
