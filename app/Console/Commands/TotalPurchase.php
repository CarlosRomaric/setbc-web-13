<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class TotalPurchase extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'purchase:total';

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
        $agribusiness_id = '';
        $agribusiness_users = User::where('agribusiness_id',$agribusiness_id)->where('type','DELEGUE')->get();
        $total_weight = 0;

        foreach ($agribusiness_users as $user) {
            $user_purchases = $user->purchases;
            foreach ($user_purchases as $purchase) {
                foreach ($purchase->items as $purchase_item) {
                    $weight = $purchase_item->weight;
                    $total_weight = $total_weight + $weight;
                }
            }
        }

        dd($total_weight);

        return 0;
    }
}
