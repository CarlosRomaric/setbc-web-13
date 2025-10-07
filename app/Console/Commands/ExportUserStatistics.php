<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\Role;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Purchase;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Carbon\Carbon;

class ExportUserStatistics extends Command
{
    protected $signature = 'export:user-statistics {--email=} {--month=6} {--year=2024}';
    
    protected $description = 'Export user statistics and send by email as CSV';

    public function handle()
    {
        $email = 'i.fleifel@push-ci.com';
        $month = 6;
        $year = 2025;

        if (!$email) {
            $this->error('Email is required. Use --email=example@domain.com');
            return 1;
        }

        $this->info("Generating user statistics for {$month}/{$year}...");

        // Generate statistics
        $stats = $this->generateStatistics($month, $year);
        
        // Create CSV content
        $csvContent = $this->generateCSV($stats);
        
        // Save CSV file temporarily
        $filename = 'SETBC_KPI_Report_' . date('Y-m-d_H-i-s') . '.csv';
        $filepath = storage_path('app/exports/' . $filename);
        
        // Ensure export directory exists
        if (!file_exists(dirname($filepath))) {
            mkdir(dirname($filepath), 0755, true);
        }
        
        file_put_contents($filepath, $csvContent);
        
        // Send email with CSV attachment
        $this->sendEmailWithCSV($email, $filepath, $filename, $month, $year);
        
        // Clean up temporary file
        unlink($filepath);
        
        $this->info("Statistics exported and sent to {$email}");
        
        return 0;
    }

    private function generateStatistics($month, $year)
    {
        $unifiedData = [];

        // 1. Nombre des utilisateurs par rôle et par coopérative/DR
        $usersByRole = $this->getUsersByRole();
        foreach ($usersByRole as $item) {
            $unifiedData[] = [
                'section' => 'Utilisateurs par Coopérative',
                'delegation_regionale' => $item->dr_name ?? 'N/A',
                'cooperative' => $item->cooperative_name ?? 'N/A',
                'type_utilisateur' => $item->role_name,
                'nombre' => $item->user_count,
                'mois' => null,
                'periode' => null
            ];
        }

        // 2. Nombre de superviseur coopérative par DR
        $supervisorsByDR = $this->getSupervisorsByDelegation();
        foreach ($supervisorsByDR as $item) {
            $unifiedData[] = [
                'section' => 'Superviseurs par DR',
                'delegation_regionale' => $item->dr_name ?? 'N/A',
                'cooperative' => null,
                'type_utilisateur' => 'Superviseur',
                'nombre' => $item->supervisor_count,
                'mois' => null,
                'periode' => null
            ];
        }

        // 3. Délégués avec au moins une transaction en juin
        $deleguesJune = $this->getDeleguesWithTransactions($month, $year);
        foreach ($deleguesJune as $item) {
            $unifiedData[] = [
                'section' => 'Délégués Actifs Juin',
                'delegation_regionale' => $item->dr_name ?? 'N/A',
                'cooperative' => $item->cooperative_name ?? 'N/A',
                'type_utilisateur' => 'Délégué Actif',
                'nombre' => $item->delegue_count,
                'mois' => $this->getMonthName($month),
                'periode' => null
            ];
        }

        // 4. Délégués avec au moins une transaction sur les 3 derniers mois
        $delegues3Months = $this->getDeleguesWithTransactionsLast3Months($month, $year);
        foreach ($delegues3Months as $item) {
            $endDate = Carbon::createFromDate($year, $month, 1)->endOfMonth();
            $startDate = $endDate->copy()->subMonths(2)->startOfMonth();
            $periode = $startDate->format('m/Y') . ' - ' . $endDate->format('m/Y');
            
            $unifiedData[] = [
                'section' => 'Délégués Actifs 3 Mois',
                'delegation_regionale' => $item->dr_name ?? 'N/A',
                'cooperative' => $item->cooperative_name ?? 'N/A',
                'type_utilisateur' => 'Délégué Actif',
                'nombre' => $item->delegue_count,
                'mois' => null,
                'periode' => $periode
            ];
        }

        return $unifiedData;
    }

    private function getUsersByRole()
    {
        return DB::table('users')
            ->join('role_user', 'users.id', '=', 'role_user.user_id')
            ->join('roles', 'role_user.role_id', '=', 'roles.id')
            ->leftJoin('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
            ->leftJoin('delegations', 'agribusinesses.delegation_id', '=', 'delegations.id')
            ->select(
                'roles.name as role_name',
                'agribusinesses.name as cooperative_name',
                'delegations.delegation_name as dr_name',
                DB::raw('COUNT(users.id) as user_count')
            )
            ->whereIn('roles.name', ['DELEGUE', 'MAGASINIER', 'ADG'])
            ->where('users.is_active', 1)
            ->groupBy('roles.name', 'agribusinesses.name', 'delegations.delegation_name')
            ->orderBy('delegations.delegation_name')
            ->orderBy('roles.name')
            ->get();
    }

    private function getSupervisorsByDelegation()
    {
        return DB::table('users')
            ->join('role_user', 'users.id', '=', 'role_user.user_id')
            ->join('roles', 'role_user.role_id', '=', 'roles.id')
            ->leftJoin('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
            ->leftJoin('delegations', 'agribusinesses.delegation_id', '=', 'delegations.id')
            ->select(
                'delegations.delegation_name as dr_name',
                DB::raw('COUNT(users.id) as supervisor_count')
            )
            ->whereIn('roles.name', ['ADMIN. COOPERATIVE', 'ADMIN. COOPERATIVE SUPERVISEUR'])
            ->where('users.is_active', 1)
            ->groupBy('delegations.delegation_name')
            ->orderBy('delegations.delegation_name')
            ->get();
    }

    private function getDeleguesWithTransactions($month, $year)
    {
        $startDate = Carbon::createFromDate($year, $month, 1)->startOfMonth();
        $endDate = Carbon::createFromDate($year, $month, 1)->endOfMonth();

        return DB::table('users')
            ->join('role_user', 'users.id', '=', 'role_user.user_id')
            ->join('roles', 'role_user.role_id', '=', 'roles.id')
            ->join('purchases', 'users.id', '=', 'purchases.user_id')
            ->leftJoin('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
            ->leftJoin('delegations', 'agribusinesses.delegation_id', '=', 'delegations.id')
            ->select(
                'delegations.delegation_name as dr_name',
                'agribusinesses.name as cooperative_name',
                DB::raw('COUNT(DISTINCT users.id) as delegue_count')
            )
            ->where('roles.name', 'DELEGUE')
            ->where('users.is_active', 1)
            ->whereBetween('purchases.created_at', [$startDate, $endDate])
            ->groupBy('delegations.delegation_name', 'agribusinesses.name')
            ->orderBy('delegations.delegation_name')
            ->get();
    }

    private function getDeleguesWithTransactionsLast3Months($month, $year)
    {
        $endDate = Carbon::createFromDate($year, $month, 1)->endOfMonth();
        $startDate = $endDate->copy()->subMonths(2)->startOfMonth();

        return DB::table('users')
            ->join('role_user', 'users.id', '=', 'role_user.user_id')
            ->join('roles', 'role_user.role_id', '=', 'roles.id')
            ->join('purchases', 'users.id', '=', 'purchases.user_id')
            ->leftJoin('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
            ->leftJoin('delegations', 'agribusinesses.delegation_id', '=', 'delegations.id')
            ->select(
                'delegations.delegation_name as dr_name',
                'agribusinesses.name as cooperative_name',
                DB::raw('COUNT(DISTINCT users.id) as delegue_count')
            )
            ->where('roles.name', 'DELEGUE')
            ->where('users.is_active', 1)
            ->whereBetween('purchases.created_at', [$startDate, $endDate])
            ->groupBy('delegations.delegation_name', 'agribusinesses.name')
            ->orderBy('delegations.delegation_name')
            ->get();
    }

    private function generateCSV($unifiedData)
    {
        $csv = '';
        
        // UTF-8 BOM for Excel compatibility
        $csv .= "\xEF\xBB\xBF";
        
        // CSV Header
        $csv .= "Section,Délégation Régionale,Coopérative,Type d'Utilisateur,Nombre,Mois,Période\n";
        
        // Data rows
        foreach ($unifiedData as $row) {
            $csv .= sprintf(
                "%s,%s,%s,%s,%d,%s,%s\n",
                $this->escapeCsvField($row['section']),
                $this->escapeCsvField($row['delegation_regionale']),
                $this->escapeCsvField($row['cooperative'] ?? ''),
                $this->escapeCsvField($row['type_utilisateur']),
                $row['nombre'],
                $this->escapeCsvField($row['mois'] ?? ''),
                $this->escapeCsvField($row['periode'] ?? '')
            );
        }
        
        return $csv;
    }

    private function getMonthName($month)
    {
        $months = [
            1 => 'Janvier', 2 => 'Février', 3 => 'Mars', 4 => 'Avril',
            5 => 'Mai', 6 => 'Juin', 7 => 'Juillet', 8 => 'Août',
            9 => 'Septembre', 10 => 'Octobre', 11 => 'Novembre', 12 => 'Décembre'
        ];
        return $months[$month] ?? 'Mois ' . $month;
    }

    private function escapeCsvField($field)
    {
        if (strpos($field, ',') !== false || strpos($field, '"') !== false || strpos($field, '\n') !== false) {
            return '"' . str_replace('"', '""', $field) . '"';
        }
        return $field;
    }

    private function sendEmailWithCSV($email, $filepath, $filename, $month, $year)
    {
        try {
            $monthName = $this->getMonthName($month);
            $emailBody = "Bonjour,\n\n";
            $emailBody .= "Veuillez trouver en pièce jointe le rapport KPI SETBC pour {$monthName} {$year}.\n\n";
            $emailBody .= "Ce rapport contient :\n";
            $emailBody .= "• Nombre d'utilisateurs par coopérative et DR\n";
            $emailBody .= "• Nombre de superviseurs par DR\n";
            $emailBody .= "• Délégués actifs en {$monthName}\n";
            $emailBody .= "• Délégués actifs sur les 3 derniers mois\n\n";
            $emailBody .= "Le fichier CSV est optimisé pour Excel et les outils BI.\n\n";
            $emailBody .= "Rapport généré automatiquement par SETBC.";

            Mail::raw($emailBody, function ($message) use ($email, $filepath, $filename, $monthName, $year) {
                $message->to($email)
                    ->subject("SETBC - Rapport KPI {$monthName} {$year}")
                    ->attach($filepath, [
                        'as' => $filename,
                        'mime' => 'text/csv',
                    ]);
            });
            
            $this->info("Email sent successfully to {$email}");
        } catch (\Exception $e) {
            $this->error("Failed to send email: " . $e->getMessage());
        }
    }
}
