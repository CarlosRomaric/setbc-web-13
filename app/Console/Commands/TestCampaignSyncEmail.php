<?php

namespace App\Console\Commands;

use App\Mail\CampaignSynchronizationMail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class TestCampaignSyncEmail extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'email:test-campaign-sync';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Test sending the campaign synchronization email to bob.fleifel@gmail.com';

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
        $this->info('Sending test campaign synchronization email...');
        
        try {
            Mail::to('bob.fleifel@gmail.com')->send(new CampaignSynchronizationMail());
            
            $this->info('✅ Email sent successfully to bob.fleifel@gmail.com');
            return Command::SUCCESS;
        } catch (\Exception $e) {
            $this->error('❌ Failed to send email: ' . $e->getMessage());
            return Command::FAILURE;
        }
    }
}