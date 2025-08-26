<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class CheckUserRoles extends Command
{
    protected $signature = 'user:check-roles {username}';
    protected $description = 'Check roles and permissions for a user';

    public function handle()
    {
        $username = $this->argument('username');
        
        $user = User::where('username', $username)->first();
        
        if (!$user) {
            $this->error("User with username '{$username}' not found.");
            return 1;
        }
        
        $this->info("User: {$user->firstname} {$user->lastname} ({$user->username})");
        $this->info("Type: {$user->type}");
        
        $this->line("");
        $this->info("Roles:");
        foreach ($user->roles as $role) {
            $this->line("  - {$role->name}");
        }
        
        $this->line("");
        $this->info("Permissions:");
        $permissions = $user->getAllPermissions();
        foreach ($permissions as $permission) {
            $this->line("  - {$permission}");
        }
        
        $this->line("");
        $this->info("TPE Access Check:");
        $this->line("  - isDeveloper(): " . ($user->isDeveloper() ? 'Yes' : 'No'));
        $this->line("  - Can access TPE LISTE: " . ($user->can('TPE LISTE') ? 'Yes' : 'No'));
        $this->line("  - Can access TPE DETAIL: " . ($user->can('TPE DETAIL') ? 'Yes' : 'No'));
        
        return 0;
    }
}