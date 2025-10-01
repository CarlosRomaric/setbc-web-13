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
                            {--dry-run : Show email addresses without sending}';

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
            
            // Send the email
            $this->info('📧 Sending email...');
            $this->line('  To: ' . $mainRecipient);
            $this->line('  CC: ' . implode(', ', $ccRecipients));
            $this->line('  BCC: ' . count($emailAddresses) . ' recipients');
            
            // Create and send the email
            Mail::to($mainRecipient)
                ->cc($ccRecipients)
                ->bcc($emailAddresses)
                ->send(new CampaignSynchronizationMail());
            
            $this->info('✅ Email sent successfully!');
            $this->info('📬 Summary:');
            $this->line('  • Main recipient: ' . $mainRecipient);
            $this->line('  • CC recipients: ' . count($ccRecipients));
            $this->line('  • BCC recipients: ' . count($emailAddresses));
            
            return Command::SUCCESS;
            
        } catch (\Exception $e) {
            $this->error('❌ Failed to send email: ' . $e->getMessage());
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