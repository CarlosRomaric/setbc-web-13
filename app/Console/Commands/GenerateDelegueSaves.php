<?php

namespace App\Console\Commands;

use App\Models\Agribusiness;
use Illuminate\Console\Command;
use App\Models\DelegueSave;
use Faker\Factory as Faker;

class GenerateDelegueSaves extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'command:delegue-saves';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Generate 200 delegue_saves records';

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
        $faker = Faker::create();
        $agribusinessId = Agribusiness::auth()->user()->agribusiness_id;
        $agribusiness = Agribusiness::find($agribusinessId);
        for ($i = 0; $i < 200; $i++) {
            
            DelegueSave::create([
                'id' => $faker->uuid,
                'reference' => $faker->word,
                'lastname' => $faker->lastName,
                'firstname' => $faker->firstName,
                'username' => $faker->userName,
                'phone' => $faker->phoneNumber,
                'email' => $faker->email,
                'address' => $faker->address,
                'birthdate' => $faker->date,
                'birthplace' => $faker->city,
                'city' => $agribusiness->city,
                'agribusiness_id' =>$agribusinessId,
                'user_id' => auth()->user()->id,
                'status' => 0,
            ]);
        }

        $this->info('200 delegue_saves records have been generated.');
    }
}
