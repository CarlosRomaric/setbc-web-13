<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Delegation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

class DeveloperController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $this->authorize('viewDeveloper');

        $delegations = Delegation::orderBy('delegation_name')->get(['id', 'delegation_name']);

        $pushPayments = \App\Services\Push\PushPaymentSwitch::state();

        return view('developer.index', compact('delegations', 'pushPayments'));
    }

    public function executeZip(Request $request)
    {
        $this->authorize('viewDeveloper');

        $request->validate([
            'delegation' => 'required|exists:delegations,delegation_name'
        ]);

        $delegationName = $request->delegation;

        // Generate a unique process ID
        $processId = uniqid('zip_', true);

        // Create output file in storage/app directory
        $outputFile = storage_path('app/zip_output_' . $processId . '.txt');
        $pidFile = storage_path('app/zip_pid_' . $processId . '.txt');

        // Get the PHP CLI binary path (not FPM)
        $phpBinary = PHP_BINARY;

        // If PHP_BINARY points to php-fpm, try to find the CLI version
        if (strpos($phpBinary, 'php-fpm') !== false || strpos($phpBinary, 'fpm') !== false) {
            $phpBinary = dirname($phpBinary) . '/php';

            // If that doesn't exist, try to find PHP in PATH
            if (!file_exists($phpBinary)) {
                exec('which php', $output, $returnVar);
                if ($returnVar === 0 && !empty($output[0])) {
                    $phpBinary = $output[0];
                } else {
                    $phpBinary = 'php'; // fallback
                }
            }
        }

        // Run the command in the background and redirect output to file
        $command = sprintf(
            'cd %s && %s artisan zip:farmer --departement=%s > %s 2>&1 & echo $! > %s',
            escapeshellarg(base_path()),
            escapeshellarg($phpBinary),
            escapeshellarg($delegationName),
            escapeshellarg($outputFile),
            escapeshellarg($pidFile)
        );

        exec($command);

        // Store process info in cache (more reliable than session in production)
        $cacheKey = 'zip_process_' . $processId;
        $processData = [
            'process_id' => $processId,
            'output_file' => $outputFile,
            'pid_file' => $pidFile,
            'delegation' => $delegationName,
            'started_at' => now()->toDateTimeString(),
            'user_id' => auth()->id(),
        ];

        // Store in cache for 2 hours
        \Cache::put($cacheKey, $processData, now()->addHours(2));

        return response()->json([
            'success' => true,
            'process_id' => $processId,
            'message' => 'Zip process started for delegation: ' . $delegationName
        ]);
    }

    public function getZipOutput(Request $request)
    {
        $this->authorize('viewDeveloper');

        $processId = $request->process_id;

        // Get process data from cache
        $cacheKey = 'zip_process_' . $processId;
        $processData = \Cache::get($cacheKey);

        if (!$processData) {
            return response()->json([
                'success' => false,
                'message' => 'Process not found in cache. It may have expired or never started.',
                'completed' => true,
                'output' => 'Error: Process tracking data not found. Please try starting the process again.'
            ]);
        }

        $outputFile = $processData['output_file'];
        $pidFile = $processData['pid_file'];

        // Read output from file
        $output = '';
        $outputExists = false;
        if (file_exists($outputFile)) {
            $output = file_get_contents($outputFile);
            $outputExists = true;
        }

        // Check if process is still running
        $isRunning = false;
        $pidExists = false;

        if (file_exists($pidFile)) {
            $pidExists = true;
            $pid = trim(file_get_contents($pidFile));
            if ($pid && is_numeric($pid)) {
                // Check if process is running on Unix-like systems
                exec("ps -p $pid 2>/dev/null", $psOutput, $returnVar);
                $isRunning = ($returnVar === 0 && count($psOutput) > 1);
            }
        }

        // If no output file exists yet but PID file exists, process might still be starting
        if (!$outputExists && $pidExists && $isRunning) {
            $output = "Process is starting...\n";
        } elseif (!$outputExists && !$pidExists) {
            // Both files missing - process might have failed to start
            $output = "Error: Process may have failed to start. Please check the logs.\n";
        }

        $completed = !$isRunning;

        // Add completion message if process finished
        if ($completed && $outputExists && !empty($output)) {
            if (strpos($output, 'Error:') === false && !strpos($output, 'Process completed')) {
                $output .= "\n\n✓ Process completed successfully!";
            }
        }

        // Clean up files when completed (after 5 minutes)
        if ($completed && file_exists($pidFile)) {
            $fileAge = time() - filemtime($pidFile);
            if ($fileAge > 300) { // 5 minutes
                @unlink($pidFile);
            }
        }

        return response()->json([
            'success' => true,
            'output' => $output,
            'completed' => $completed,
            'is_running' => $isRunning,
            'debug' => [
                'output_exists' => $outputExists,
                'pid_exists' => $pidExists,
                'output_file' => $outputFile,
                'pid_file' => $pidFile,
            ]
        ]);
    }

    public function getSystemInfo(Request $request)
    {
        $this->authorize('viewDeveloper');

        $systemInfo = [];

        // PHP Information
        $systemInfo['php'] = [
            'version' => phpversion(),
            'memory_limit' => ini_get('memory_limit'),
            'max_execution_time' => ini_get('max_execution_time'),
            'upload_max_filesize' => ini_get('upload_max_filesize'),
            'post_max_size' => ini_get('post_max_size'),
        ];

        // Laravel Information
        $systemInfo['laravel'] = [
            'version' => app()->version(),
            'environment' => app()->environment(),
            'debug_mode' => config('app.debug') ? 'Enabled' : 'Disabled',
            'timezone' => config('app.timezone'),
            'locale' => config('app.locale'),
        ];

        // Server Information
        $systemInfo['server'] = [
            'software' => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown',
            'protocol' => $_SERVER['SERVER_PROTOCOL'] ?? 'Unknown',
            'os' => PHP_OS,
            'hostname' => gethostname(),
        ];

        // Memory Usage (PHP + System)
        $memoryUsage = memory_get_usage(true);
        $memoryPeakUsage = memory_get_peak_usage(true);

        // Get system memory information
        $systemMemory = [];
        if (PHP_OS_FAMILY !== 'Windows') {
            if (PHP_OS === 'Darwin') {
                // macOS
                exec("top -l 1 -s 0 | grep PhysMem", $memOutput);
                if (!empty($memOutput[0])) {
                    // Parse: PhysMem: 16G used (2048M wired), 123M unused.
                    if (preg_match('/PhysMem:\s+(\d+[GMK])\s+used.*?(\d+[GMK])\s+unused/', $memOutput[0], $matches)) {
                        $systemMemory['used'] = $matches[1];
                        $systemMemory['free'] = $matches[2];
                    }
                }

                // Get total memory
                exec("sysctl -n hw.memsize", $totalMem);
                if (!empty($totalMem[0])) {
                    $totalBytes = (int)$totalMem[0];
                    $systemMemory['total'] = $this->formatBytes($totalBytes);
                    $systemMemory['total_bytes'] = $totalBytes;
                }

                // Calculate percentage
                if (isset($systemMemory['total_bytes'])) {
                    $usedBytes = $this->parseMemoryString($systemMemory['used'] ?? '0');
                    $systemMemory['used_bytes'] = $usedBytes;
                    $systemMemory['usage_percent'] = round(($usedBytes / $systemMemory['total_bytes']) * 100, 2);
                }
            } else {
                // Linux
                exec("free -b | grep Mem", $memOutput);
                if (!empty($memOutput[0])) {
                    $parts = preg_split('/\s+/', trim($memOutput[0]));
                    if (count($parts) >= 3) {
                        $totalBytes = (int)$parts[1];
                        $usedBytes = (int)$parts[2];
                        $freeBytes = (int)$parts[3];

                        $systemMemory['total'] = $this->formatBytes($totalBytes);
                        $systemMemory['total_bytes'] = $totalBytes;
                        $systemMemory['used'] = $this->formatBytes($usedBytes);
                        $systemMemory['used_bytes'] = $usedBytes;
                        $systemMemory['free'] = $this->formatBytes($freeBytes);
                        $systemMemory['free_bytes'] = $freeBytes;
                        $systemMemory['usage_percent'] = round(($usedBytes / $totalBytes) * 100, 2);
                    }
                }
            }
        }

        $systemInfo['memory'] = [
            'php_current_usage' => $this->formatBytes($memoryUsage),
            'php_current_usage_bytes' => $memoryUsage,
            'php_peak_usage' => $this->formatBytes($memoryPeakUsage),
            'php_peak_usage_bytes' => $memoryPeakUsage,
            'php_limit' => ini_get('memory_limit'),
            'system' => $systemMemory,
        ];

        // Disk Space (base path)
        $basePath = base_path();
        $diskFreeSpace = disk_free_space($basePath);
        $diskTotalSpace = disk_total_space($basePath);
        $diskUsedSpace = $diskTotalSpace - $diskFreeSpace;
        $diskUsagePercent = ($diskTotalSpace > 0) ? round(($diskUsedSpace / $diskTotalSpace) * 100, 2) : 0;

        $systemInfo['disk'] = [
            'total' => $this->formatBytes($diskTotalSpace),
            'total_bytes' => $diskTotalSpace,
            'used' => $this->formatBytes($diskUsedSpace),
            'used_bytes' => $diskUsedSpace,
            'free' => $this->formatBytes($diskFreeSpace),
            'free_bytes' => $diskFreeSpace,
            'usage_percent' => $diskUsagePercent,
            'path' => $basePath,
        ];

        // Storage disk space
        $storagePath = storage_path();
        $storageFreeSpace = disk_free_space($storagePath);
        $storageTotalSpace = disk_total_space($storagePath);
        $storageUsedSpace = $storageTotalSpace - $storageFreeSpace;
        $storageUsagePercent = ($storageTotalSpace > 0) ? round(($storageUsedSpace / $storageTotalSpace) * 100, 2) : 0;

        $systemInfo['storage'] = [
            'total' => $this->formatBytes($storageTotalSpace),
            'total_bytes' => $storageTotalSpace,
            'used' => $this->formatBytes($storageUsedSpace),
            'used_bytes' => $storageUsedSpace,
            'free' => $this->formatBytes($storageFreeSpace),
            'free_bytes' => $storageFreeSpace,
            'usage_percent' => $storageUsagePercent,
            'path' => $storagePath,
        ];

        // CPU Information (Unix-like systems)
        if (PHP_OS_FAMILY !== 'Windows') {
            // Get CPU model
            exec('sysctl -n machdep.cpu.brand_string 2>/dev/null || cat /proc/cpuinfo 2>/dev/null | grep "model name" | head -1 | cut -d: -f2', $cpuModel);

            // Get CPU cores
            exec('sysctl -n hw.ncpu 2>/dev/null || nproc 2>/dev/null || grep -c ^processor /proc/cpuinfo 2>/dev/null', $cpuCores);

            // Get load average
            $loadAvg = sys_getloadavg();

            // Get CPU usage percentage using top command
            // For macOS
            exec("top -l 1 -n 0 | grep 'CPU usage' | awk '{print $3}' | sed 's/%//'", $cpuUsageUser);
            exec("top -l 1 -n 0 | grep 'CPU usage' | awk '{print $5}' | sed 's/%//'", $cpuUsageSys);

            $cpuUsageTotal = 0;
            if (!empty($cpuUsageUser[0]) && !empty($cpuUsageSys[0])) {
                $cpuUsageTotal = round((float)$cpuUsageUser[0] + (float)$cpuUsageSys[0], 2);
            } else {
                // For Linux - use alternative method
                exec("grep 'cpu ' /proc/stat 2>/dev/null | awk '{usage=($2+$4)*100/($2+$4+$5)} END {print usage}'", $cpuLinux);
                $cpuUsageTotal = !empty($cpuLinux[0]) ? round((float)$cpuLinux[0], 2) : 0;
            }

            // Get per-core CPU usage using top
            $coreUsages = [];
            if (PHP_OS === 'Darwin') {
                // macOS specific
                exec("top -l 2 -n 0 -F | grep 'CPU usage'", $topOutput);
                if (!empty($topOutput)) {
                    // Parse the CPU usage line
                    $lastLine = end($topOutput);
                    if (preg_match('/(\d+\.\d+)% user.*?(\d+\.\d+)% sys.*?(\d+\.\d+)% idle/', $lastLine, $matches)) {
                        $coreUsages = [
                            'user' => (float)$matches[1],
                            'system' => (float)$matches[2],
                            'idle' => (float)$matches[3],
                            'usage' => round((float)$matches[1] + (float)$matches[2], 2)
                        ];
                    }
                }
            }

            $systemInfo['cpu'] = [
                'model' => isset($cpuModel[0]) ? trim($cpuModel[0]) : 'Unknown',
                'cores' => isset($cpuCores[0]) ? (int)$cpuCores[0] : 'Unknown',
                'usage_percent' => $cpuUsageTotal,
                'core_usage' => $coreUsages,
                'load_average' => [
                    '1_min' => round($loadAvg[0], 2),
                    '5_min' => round($loadAvg[1], 2),
                    '15_min' => round($loadAvg[2], 2),
                ],
            ];
        } else {
            $systemInfo['cpu'] = [
                'model' => 'Windows system',
                'cores' => 'Unknown',
                'usage_percent' => 0,
                'load_average' => 'Not available on Windows',
            ];
        }

        // Database Information
        try {
            $dbConnection = config('database.default');
            $dbConfig = config("database.connections.{$dbConnection}");

            $systemInfo['database'] = [
                'connection' => $dbConnection,
                'driver' => $dbConfig['driver'] ?? 'Unknown',
                'host' => $dbConfig['host'] ?? 'Unknown',
                'database' => $dbConfig['database'] ?? 'Unknown',
            ];

            // Get database size (MySQL/MariaDB)
            if (isset($dbConfig['driver']) && in_array($dbConfig['driver'], ['mysql', 'mariadb'])) {
                try {
                    $dbName = $dbConfig['database'];
                    $result = \DB::select("SELECT
                        ROUND(SUM(data_length + index_length), 2) as size_bytes
                        FROM information_schema.TABLES
                        WHERE table_schema = ?", [$dbName]);

                    if (!empty($result)) {
                        $sizeBytes = $result[0]->size_bytes ?? 0;
                        $systemInfo['database']['size'] = $this->formatBytes($sizeBytes);
                        $systemInfo['database']['size_bytes'] = $sizeBytes;
                    }
                } catch (\Exception $e) {
                    $systemInfo['database']['size'] = 'Unable to fetch';
                }
            }
        } catch (\Exception $e) {
            $systemInfo['database'] = [
                'connection' => 'Unable to fetch database info',
            ];
        }

        // Uptime (PHP process uptime approximation)
        $systemInfo['uptime'] = [
            'server_time' => date('Y-m-d H:i:s'),
            'timezone' => date_default_timezone_get(),
        ];

        return response()->json([
            'success' => true,
            'system_info' => $systemInfo,
        ]);
    }

    private function formatBytes($bytes, $precision = 2)
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];

        for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
            $bytes /= 1024;
        }

        return round($bytes, $precision) . ' ' . $units[$i];
    }

    private function parseMemoryString($memStr)
    {
        // Parse strings like "16G", "2048M", "123K" to bytes
        if (preg_match('/^(\d+(?:\.\d+)?)\s*([KMGT]?)$/i', trim($memStr), $matches)) {
            $value = (float)$matches[1];
            $unit = strtoupper($matches[2]);

            $multipliers = [
                'K' => 1024,
                'M' => 1024 * 1024,
                'G' => 1024 * 1024 * 1024,
                'T' => 1024 * 1024 * 1024 * 1024,
            ];

            return isset($multipliers[$unit]) ? $value * $multipliers[$unit] : $value;
        }

        return 0;
    }
}
