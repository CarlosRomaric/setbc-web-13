<?php

namespace App\Console\Commands;

use App\Mail\CampaignSynchronizationMail;
use App\Models\Agribusiness;
use App\Models\User;
use App\Models\Role;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;

class SendCampaignSyncEmail extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'email:send-campaign-sync 
                            {--test : Send test email only to i.fleifel@push-ci.com}
                            {--dry-run : Show email addresses without sending}
                            {--batch-size=45 : Number of BCC recipients per email (max 50 minus TO and CC)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send campaign synchronization email to all cooperatives (SC/sc) admin users';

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
        $this->info('🔄 Starting campaign synchronization email process...');
        
        try {
            // Get all email addresses for cooperatives with SC/sc reference
            $emailAddresses = $this->getCooperativeAdminEmails();
            
            if (empty($emailAddresses)) {
                $this->warn('⚠️ No email addresses found for cooperatives with SC/sc references.');
                return Command::SUCCESS;
            }
            
            $this->info('📊 Found ' . count($emailAddresses) . ' unique email addresses');
            
            // If dry-run, just display the emails
            if ($this->option('dry-run')) {
                $this->info('🔍 Dry run mode - Email addresses that would receive the email:');
                foreach ($emailAddresses as $email) {
                    $this->line('  • ' . $email);
                }
                return Command::SUCCESS;
            }
            
            // Main recipient
            $mainRecipient = 'i.fleifel@push-ci.com';
            
            // CC recipients
            $ccRecipients = [
                'agobzia@push-ci.com',
                'a.nadou@push-ci.com',
                'e.botcheme@push-ci.com'
            ];
            
            // For test mode, only send to test recipient
            if ($this->option('test')) {
                $this->info('🧪 Test mode - Sending only to test recipient');
                $emailAddresses = ['test@example.com']; // This will be in BCC but won't receive in test mode
            }
            
            // Calculate batch size (max 50 recipients total, minus TO and CC)
            // TO = 1, CC = 3, so max BCC = 50 - 1 - 3 = 46
            $batchSize = min($this->option('batch-size'), 45); // Safety limit at 45 to be safe
            
            // Split email addresses into batches
            $batches = array_chunk($emailAddresses, $batchSize);
            $totalBatches = count($batches);
            
            $this->info('📧 Sending emails in ' . $totalBatches . ' batch(es) of max ' . $batchSize . ' BCC recipients each...');
            $this->line('  To: ' . $mainRecipient);
            $this->line('  CC: ' . implode(', ', $ccRecipients));
            
            $successCount = 0;
            $failedBatches = [];
            
            foreach ($batches as $batchNumber => $batchEmails) {
                $currentBatch = $batchNumber + 1;
                $this->info('');
                $this->info('📬 Sending batch ' . $currentBatch . '/' . $totalBatches . ' (' . count($batchEmails) . ' recipients)...');
                
                try {
                    // Create and send the email for this batch
                    Mail::to($mainRecipient)
                        ->cc($ccRecipients)
                        ->bcc($batchEmails)
                        ->send(new CampaignSynchronizationMail());
                    
                    $successCount++;
                    $this->line('  ✅ Batch ' . $currentBatch . ' sent successfully');
                    
                    // Add a small delay between batches to avoid overwhelming the mail server
                    if ($currentBatch < $totalBatches) {
                        $this->line('  ⏳ Waiting 2 seconds before next batch...');
                        sleep(2);
                    }
                    
                } catch (\Exception $batchException) {
                    $failedBatches[] = $currentBatch;
                    $this->error('  ❌ Failed to send batch ' . $currentBatch . ': ' . $batchException->getMessage());
                    
                    // Continue with next batch even if one fails
                    continue;
                }
            }
            
            // Summary
            $this->info('');
            $this->info('📊 Summary:');
            $this->line('  • Main recipient: ' . $mainRecipient);
            $this->line('  • CC recipients: ' . count($ccRecipients));
            $this->line('  • Total BCC recipients: ' . count($emailAddresses));
            $this->line('  • Total batches: ' . $totalBatches);
            $this->line('  • Successful batches: ' . $successCount);
            
            if (!empty($failedBatches)) {
                $this->warn('  • Failed batches: ' . implode(', ', $failedBatches));
                $this->warn('⚠️ Some batches failed. Please review and retry if needed.');
                return Command::FAILURE;
            }
            
            $this->info('✅ All emails sent successfully!');
            return Command::SUCCESS;
            
        } catch (\Exception $e) {
            $this->error('❌ Fatal error: ' . $e->getMessage());
            $this->error('Stack trace: ' . $e->getTraceAsString());
            return Command::FAILURE;
        }
    }
    
    /**
     * Get all email addresses for cooperative admin users
     *
     * @return array
     */
    private function getCooperativeAdminEmails()
    {
        $this->info('🔍 Fetching cooperative admin email addresses...');
        
        // Get role IDs for admin roles
        $adminRoles = Role::whereIn('name', [
            'ADMIN. COOPERATIVE',
            'ADMIN. COOPERATIVE SUPERVISEUR'
        ])->pluck('id')->toArray();
        
        // If no SUPERVISEUR role exists, just use ADMIN. COOPERATIVE
        if (empty($adminRoles)) {
            $adminRoles = Role::where('name', 'ADMIN. COOPERATIVE')->pluck('id')->toArray();
        }
        
        $this->line('  • Found ' . count($adminRoles) . ' admin role(s)');
        
        // Get all agribusinesses with reference starting with SC or sc
        $agribusinessIds = Agribusiness::where(function($query) {
            $query->where('reference', 'like', 'SC%')
                  ->orWhere('reference', 'like', 'sc%');
        })->pluck('id')->toArray();
        
        $this->line('  • Found ' . count($agribusinessIds) . ' cooperatives with SC/sc reference');
        
        // Get all users with admin roles from these cooperatives
        $emails = User::whereIn('agribusiness_id', $agribusinessIds)
            ->whereHas('roles', function($query) use ($adminRoles) {
                $query->whereIn('roles.id', $adminRoles);
            })
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->where('is_active', 1)
            ->pluck('email')
            ->unique()
            ->filter(function($email) {
                // Validate email format
                return filter_var($email, FILTER_VALIDATE_EMAIL);
            })
            ->values()
            ->toArray();
        
        $this->line('  • Found ' . count($emails) . ' valid email addresses');
        
        return $emails;
    }
}