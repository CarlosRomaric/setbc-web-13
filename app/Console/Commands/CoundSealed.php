<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Agribusiness;
use Log;
class CoundSealed extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'count:sealed';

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
        $agribusinesses = Agribusiness::all();

        foreach ($agribusinesses as $agribusiness) {
            var_dump($agribusiness->sigle);
            $users = $agribusiness->users;
            foreach ($users as $user) {
                $purchases = $user->purchases;
                $offline_purchases = [];
                
                foreach ($purchases as $purchase) {
                    if($purchase->origin == 'OFFLINE')
                    {
                        array_push($offline_purchases,$purchase->toArray());
                    }
                }

                $this->validateUnique($offline_purchases);

            }

            

        }

        return 0;
    }


    public function validateUnique($yourArray)
    {
        // Create an array to store unique amount_push values
        $uniqueAmounts = [];

        // Create an associative array to store created_at timestamps for each amount_push
        $createdDates = [];

        // Iterate through the array
        foreach ($yourArray as $item) {
            $amountPush = $item['amount_push'];
            
            // Check if this amount_push value has already been encountered
            if (in_array($amountPush, $uniqueAmounts)) {
                // Calculate and display the difference in created_at dates
                $currentDate = strtotime($item['created_at']);
                $previousDate = strtotime($createdDates[$amountPush]);
                $timeDifference = abs($currentDate - $previousDate);
                if($timeDifference < 60)
                {
                    Log::info("Duplicate amount_push found: $amountPush");
                    Log::info($item);

                }
            } else {
                // Add the amount_push value to the list of unique values
                $uniqueAmounts[] = $amountPush;
                $createdDates[$amountPush] = $item['created_at'];
            }
        }
    }

}
