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

        return view('developer.index', compact('delegations'));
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

        // Store process info in session
        session([
            'zip_process_id' => $processId,
            'zip_output_file_' . $processId => $outputFile,
            'zip_pid_file_' . $processId => $pidFile,
            'zip_delegation_' . $processId => $delegationName
        ]);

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
        $outputFile = session('zip_output_file_' . $processId);
        $pidFile = session('zip_pid_file_' . $processId);

        if (!$outputFile || !$pidFile) {
            return response()->json([
                'success' => false,
                'message' => 'Process not found'
            ]);
        }

        // Read output from file
        $output = '';
        if (file_exists($outputFile)) {
            $output = file_get_contents($outputFile);
        }

        // Check if process is still running
        $isRunning = false;
        if (file_exists($pidFile)) {
            $pid = trim(file_get_contents($pidFile));
            if ($pid) {
                // Check if process is running on Unix-like systems
                exec("ps -p $pid", $psOutput, $returnVar);
                $isRunning = ($returnVar === 0 && count($psOutput) > 1);
            }
        }

        $completed = !$isRunning;

        // Clean up files when completed
        if ($completed) {
            // Optional: delete files after some time or keep them for history
            // @unlink($pidFile);
        }

        return response()->json([
            'success' => true,
            'output' => $output,
            'completed' => $completed,
            'is_running' => $isRunning
        ]);
    }
}
