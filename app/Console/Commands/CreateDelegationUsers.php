<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\Delegation;
use App\Mail\DelegationUserCredentialsMail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;

class CreateDelegationUsers extends Command
{
    protected $signature = 'users:create-delegation';
    protected $description = 'Create delegation users and send credentials via email';

    // List of users - Regional Delegation Heads (Group 1)
    protected $users = [
        // Group 1: Delegation Heads
        ['matricule' => '0612', 'nom' => 'TRAORE', 'prenom' => 'LAMINE', 'delegation' => 'ABENGOUROU', 'contact' => '0707204714', 'email' => 'traore.lamine@conseilcafecacao.ci'],
        ['matricule' => '0489', 'nom' => 'FOFANA', 'prenom' => 'LASSANA', 'delegation' => 'ABIDJAN', 'contact' => '0702728282', 'email' => 'fofana.lassana@conseilcafecacao.ci'],
        ['matricule' => '1565', 'nom' => 'SILUE', 'prenom' => 'DONACIHI SERGE', 'delegation' => 'ABOISSO', 'contact' => '0748647054', 'email' => 'silue.donacihi@conseilcafecacao.ci'],
        ['matricule' => '0024', 'nom' => 'AKA EPSE AGBA', 'prenom' => 'MARCELLE OLGA', 'delegation' => 'AGBOVILLE', 'contact' => '0101504556', 'email' => 'aka.olga@conseilcafecacao.ci'],
        ['matricule' => '0608', 'nom' => 'TRAORE', 'prenom' => 'ADAMA', 'delegation' => 'BONGOUANOU', 'contact' => '0747730887', 'email' => 'traore.ADAMA-0608@conseilcafecacao.ci'],
        ['matricule' => '0586', 'nom' => 'SORHO', 'prenom' => 'GBOFOLO YAYA', 'delegation' => 'DALOA', 'contact' => '0708474071', 'email' => 'sorho.yaya@conseilcafecacao.ci'],
        ['matricule' => '0218', 'nom' => 'KOUAKOU', 'prenom' => 'YAO CONSTANT', 'delegation' => 'DIVO', 'contact' => '0707868078', 'email' => 'kouakou.constant@conseilcafecacao.ci'],
        ['matricule' => '1013', 'nom' => 'BA-BI', 'prenom' => 'BOUA PAUL-EMILE', 'delegation' => 'DUEKOUE', 'contact' => '0747713812', 'email' => 'ba.paul@conseilcafecacao.ci'],
        ['matricule' => '0040', 'nom' => 'KOUADIO', 'prenom' => 'AMON JEAN JACQUES', 'delegation' => 'GAGNOA', 'contact' => '0707092346', 'email' => 'jjacques.amon@conseilcafecacao.ci'],
        ['matricule' => '424', 'nom' => 'CISSE', 'prenom' => 'ISSOUFOU', 'delegation' => 'MAN', 'contact' => '0707787000', 'email' => 'icisse@conseilcafecacao.ci'],
        ['matricule' => '605', 'nom' => 'TOURE', 'prenom' => 'MAMADOU VACABA', 'delegation' => 'SAN PEDRO', 'contact' => '0787970808', 'email' => 'toure.vacaba@conseilcafecacao.ci'],
        ['matricule' => '392', 'nom' => 'BAMBA', 'prenom' => 'BAKARY', 'delegation' => 'SOUBRE', 'contact' => '0708547956', 'email' => 'bamba.bakary@conseilcafecacao.ci'],
        ['matricule' => '0345', 'nom' => 'YAPI', 'prenom' => 'YAPO DONATIEN', 'delegation' => 'YAMOUSSOUKRO', 'contact' => '0708090600', 'email' => 'donatien.yapi@conseilcafecacao.ci'],

        // Group 2: Assistants
        ['matricule' => '0178', 'nom' => 'KANGOUTE', 'prenom' => 'YAYA', 'delegation' => 'ABENGOUROU', 'contact' => '0707069923', 'email' => 'Kangoute.Yaya@conseilcafecacao.ci'],
        ['matricule' => '2340', 'nom' => 'BAKAYOKO', 'prenom' => 'INZA', 'delegation' => 'ABIDJAN', 'contact' => '0749216720', 'email' => 'inza.bakayoko@conseilcafecacao.ci'],
        ['matricule' => '0186', 'nom' => 'KOFFI', 'prenom' => 'KAN ROLAND ARMAND', 'delegation' => 'ABOISSO', 'contact' => '0778112500', 'email' => 'koffi.roland@conseilcafecacao.ci'],
        ['matricule' => '0148', 'nom' => 'GNAMIEN', 'prenom' => 'KABLAN NICOLAS OLIVIER', 'delegation' => 'AGBOVILLE', 'contact' => '0709554255', 'email' => 'olivier.gnamien@conseilcafecacao.ci'],
        ['matricule' => '0196', 'nom' => 'KONAN', 'prenom' => 'KOUAKOU', 'delegation' => 'BONGOUANOU', 'contact' => '0102025544', 'email' => 'konan.kouakou@conseilcafecacao.ci'],
        ['matricule' => '1419', 'nom' => 'COULIBALY', 'prenom' => 'ZIEMOGO CLEMENT', 'delegation' => 'DALOA', 'contact' => '0708990666', 'email' => 'coulibaly.clement@conseilcafecacao.ci'],
        ['matricule' => '0134', 'nom' => 'ELLO', 'prenom' => 'KOUASSI EVARISTE G.', 'delegation' => 'DIVO', 'contact' => '0101428866', 'email' => 'ello.evariste@conseilcafecacao.ci'],
        ['matricule' => '0593', 'nom' => 'SORO', 'prenom' => 'WALETCHIEN', 'delegation' => 'DUEKOUE', 'contact' => '0707105870', 'email' => 'soro.waletchien@conseilcafecacao.ci'],
        ['matricule' => '0263', 'nom' => 'MIAN', 'prenom' => 'AMA TANA MYRIAM', 'delegation' => 'GAGNOA', 'contact' => '0707780045', 'email' => 'myriam.mian@conseilcafecacao.ci'],
        ['matricule' => '0520', 'nom' => 'KONE', 'prenom' => 'KLOGNIMASSORO MARCEL', 'delegation' => 'MAN', 'contact' => '0101336401', 'email' => 'kone.marcel@conseilcafecacao.ci'],
        ['matricule' => '0303', 'nom' => 'SILUE', 'prenom' => 'SEYDOU', 'delegation' => 'SAN PEDRO', 'contact' => '0707069928', 'email' => 'silue.seydou@conseilcafecacao.ci'],
        ['matricule' => '0957', 'nom' => 'DOUMBIA', 'prenom' => 'SIAKA', 'delegation' => 'SOUBRE', 'contact' => '0749861627', 'email' => 'doumbia.siaka@conseilcafecacao.ci'],
        ['matricule' => '0289', 'nom' => 'OUASSA', 'prenom' => 'KONE', 'delegation' => 'YAMOUSSOUKRO', 'contact' => '0101149742', 'email' => 'ouassa.kone@conseilcafecacao.ci'],

        // Group 3: Quality Control Agents
        ['matricule' => '2250778713906', 'nom' => 'MANZAN', 'prenom' => 'ROLAND TRESOR', 'delegation' => 'ABENGOUROU', 'contact' => '2250778713906', 'email' => 'manzan.roland@conseilcafecacao.ci'],
        ['matricule' => '2250709576215', 'nom' => 'KAKOU EPSE AHIPO', 'prenom' => 'ASSIENAN MARIE', 'delegation' => 'ABIDJAN', 'contact' => '2250709576215', 'email' => 'kakou.marie@conseilcafecacao.ci'],
        ['matricule' => '2250506148414', 'nom' => 'KOUAKOU', 'prenom' => 'KOUADIO HIPPOLYTE', 'delegation' => 'ABOISSO', 'contact' => '2250506148414', 'email' => 'kouakou.hippolyte@conseilcafecacao.ci'],
        ['matricule' => '2250141028947', 'nom' => 'VIEYRA', 'prenom' => 'YAO THEODORE', 'delegation' => 'AGBOVILLE', 'contact' => '2250141028947', 'email' => 'vieyra.theodore@conseilcafecacao.ci'],
        ['matricule' => '2250709060557', 'nom' => 'YEO', 'prenom' => 'SONGUIDAHA JEAN-CLAUDE', 'delegation' => 'BONGOUANOU', 'contact' => '2250709060557', 'email' => 'yeo.jeanclaude@conseilcafecacao.ci'],
        ['matricule' => '2250103129324', 'nom' => 'YAO', 'prenom' => 'KOUAKOU KOUADIO THEODORE', 'delegation' => 'DALOA', 'contact' => '2250103129324', 'email' => 'yao.theodore@conseilcafecacao.ci'],
        ['matricule' => '2250708716365', 'nom' => 'BROU', 'prenom' => 'KOUASSI FRANCIS', 'delegation' => 'DIVO', 'contact' => '2250708716365', 'email' => 'brou.francis@conseilcafecacao.ci'],
        ['matricule' => '2250702699433', 'nom' => 'COULIBALY', 'prenom' => 'ZANA PASCAL', 'delegation' => 'DUEKOUE', 'contact' => '2250702699433', 'email' => 'coulibaly.pascal@conseilcafecacao.ci'],
        ['matricule' => '2250565891011', 'nom' => 'YEO', 'prenom' => 'BRAHIMA', 'delegation' => 'GAGNOA', 'contact' => '2250565891011', 'email' => 'yeo.brahima@conseilcafecacao.ci'],
        ['matricule' => '2250574913187', 'nom' => 'SORO', 'prenom' => 'CAPIEMATA SOULEYMANE', 'delegation' => 'MAN', 'contact' => '2250574913187', 'email' => 'soro.souleymane@conseilcafecacao.ci'],
        ['matricule' => '2250173971580', 'nom' => 'MOBIO', 'prenom' => 'ALIDJE ISMAEL', 'delegation' => 'SAN PEDRO', 'contact' => '2250173971580', 'email' => 'mobio.ismael@conseilcafecacao.ci'],
        ['matricule' => '2250556257401', 'nom' => 'DIABATE', 'prenom' => 'NGOUAMOUE', 'delegation' => 'SOUBRE', 'contact' => '2250556257401', 'email' => 'diabate.ngouamoue@conseilcafecacao.ci'],
        ['matricule' => '2250708090600', 'nom' => 'YAPO', 'prenom' => 'YAPI DONATIEN', 'delegation' => 'YAMOUSSOUKRO', 'contact' => '2250708090600', 'email' => 'yapo.donatien@conseilcafecacao.ci'],
    ];

    public function handle()
    {
        $this->info('Starting delegation users creation...');

        $created = 0;
        $duplicates = 0;
        $errors = 0;

        foreach ($this->users as $userData) {
            try {
                // Generate username from delegation name (lowercase) + matricule
                // This ensures unique usernames for multiple users in same delegation
                $baseDelegation = strtolower(str_replace(' ', '', $userData['delegation']));
                $matricule = $userData['matricule'];

                // Create username: delegation_matricule (e.g., abengourou_0612)
                $username = $baseDelegation . '_' . $matricule;

                // Check if user already exists
                $existingUser = User::where('username', $username)->first();

                if ($existingUser) {
                    $this->warn("User '{$username}' already exists. Sending reminder email...");
                    $duplicates++;

                    // Send email without password
                    $this->sendEmail($userData, $username, null, true);

                    continue;
                }

                // Find delegation by name (try with space first, then with hyphen)
                $delegationName = $userData['delegation'];
                $delegation = Delegation::where('delegation_name', $delegationName)->first();

                // If not found, try with hyphen instead of space
                if (!$delegation && strpos($delegationName, ' ') !== false) {
                    $delegationNameWithHyphen = str_replace(' ', '-', $delegationName);
                    $delegation = Delegation::where('delegation_name', $delegationNameWithHyphen)->first();
                }

                if (!$delegation) {
                    $this->error("Delegation '{$delegationName}' not found. Skipping user creation.");
                    $errors++;
                    continue;
                }

                // Create user
                $user = User::create([
                    'reference' => $userData['matricule'],
                    'lastname' => $userData['nom'],
                    'firstname' => $userData['prenom'],
                    'username' => $username,
                    'email' => $userData['email'],
                    'phone' => $userData['contact'], // Already cleaned in the array
                    'type' => 'DELEGATION',
                    'password' => Hash::make($username),
                    'delegation_id' => $delegation->id,
                    'is_active' => 1,
                    'last_password_change_date' => now(),
                ]);

                $this->info("✓ Created user: {$username} ({$userData['nom']} {$userData['prenom']})");
                $created++;

                // Send credentials email
                $this->sendEmail($userData, $username, $username, false);

            } catch (\Exception $e) {
                $this->error("Error creating user for {$userData['delegation']}: {$e->getMessage()}");
                Log::error('CreateDelegationUsers error', [
                    'delegation' => $userData['delegation'],
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString()
                ]);
                $errors++;
            }
        }

        $this->info("\n=== Summary ===");
        $this->info("✓ Created: {$created}");
        $this->info("⚠ Duplicates: {$duplicates}");
        $this->info("✗ Errors: {$errors}");

        return 0;
    }

    /**
     * Send email with credentials or reminder
     */
    protected function sendEmail($userData, $username, $password, $isDuplicate)
    {
        try {
            // PRODUCTION: Send to actual user email
            $toEmail = $userData['email'];

            // PRODUCTION: CC emails
            $ccEmails = [
                'agbozia@push-ci.com',
                'coulibaly.faignan@conseilcafecacao.ci',
                'i.fleifel@gmail.com'
            ];

            // TESTING CONFIGURATION (comment out production above and uncomment below for testing)
            // $toEmail = 'bob.fleifel@gmail.com';
            // $ccEmails = ['i.fleifel@push-ci.com'];

            Mail::to($toEmail)
                ->cc($ccEmails)
                ->send(new DelegationUserCredentialsMail(
                    $userData['nom'],
                    $userData['prenom'],
                    $userData['delegation'],
                    $username,
                    $password,
                    $isDuplicate
                ));

            $this->info("  → Email sent to {$toEmail}");
        } catch (\Exception $e) {
            $this->error("  → Failed to send email: {$e->getMessage()}");
            Log::error('CreateDelegationUsers email error', [
                'username' => $username,
                'error' => $e->getMessage()
            ]);
        }
    }
}
