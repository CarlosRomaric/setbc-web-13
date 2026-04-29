<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Backup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class BackupController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'label'         => 'required|string|max:64',
            'filename'      => ['required', 'string', 'max:255', 'regex:/\.json$/i'],
            'device_serial' => 'required|string|max:128',
            'backup'        => 'required|file|max:10240',
            'backed_up_at'  => 'nullable|date',
        ]);

        try {
            $user = auth()->user();
            $file = $request->file('backup');

            $content = file_get_contents($file->getRealPath());

            json_decode($content);
            if (json_last_error() !== JSON_ERROR_NONE) {
                return response()->json([
                    'success' => false,
                    'message' => "Le fichier fourni n'est pas un JSON valide.",
                    'error'   => json_last_error_msg(),
                ], 422);
            }

            $uuid     = (string) Str::uuid();
            $safeName = basename($data['filename']);
            $relPath  = sprintf(
                '%s/%s/%s_%s',
                $data['device_serial'],
                now()->format('Y-m-d'),
                $uuid,
                $safeName
            );

            Storage::disk('backups')->put($relPath, $content);

            $backup = Backup::create([
                'id'              => $uuid,
                'user_id'         => $user->id ?? null,
                'agribusiness_id' => $user->agribusiness_id ?? null,
                'delegation_id'   => $user->delegation_id
                    ?? optional($user->agribusiness ?? null)->delegation_id,
                'label'           => $data['label'],
                'filename'        => $safeName,
                'device_serial'   => $data['device_serial'],
                'file_path'       => $relPath,
                'file_size'       => strlen($content),
                'file_hash'       => hash('sha256', $content),
                'backed_up_at'    => $data['backed_up_at'] ?? now(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Backup enregistré avec succès.',
                'data'    => [
                    'id'           => $backup->id,
                    'label'        => $backup->label,
                    'filename'     => $backup->filename,
                    'file_size'    => $backup->file_size,
                    'file_hash'    => $backup->file_hash,
                    'backed_up_at' => $backup->backed_up_at,
                    'created_at'   => $backup->created_at,
                ],
            ], 201);
        } catch (\Exception $e) {
            if (isset($relPath) && Storage::disk('backups')->exists($relPath)) {
                Storage::disk('backups')->delete($relPath);
            }

            return response()->json([
                'success' => false,
                'message' => "Échec de l'enregistrement du backup.",
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $user  = $request->user();
            $query = Backup::query()->with(['user', 'agribusiness', 'delegation']);

            $query->where('user_id', $user->id);

            if ($request->filled('device_serial')) {
                $query->where('device_serial', $request->device_serial);
            }

            if ($request->filled('label')) {
                $query->where('label', $request->label);
            }

            $backups = $query->orderByDesc('created_at')->paginate(20);

            return response()->json([
                'success' => true,
                'data'    => $backups,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Échec de la récupération des backups.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function show(Request $request, string $id): JsonResponse
    {
        try {
            $user   = $request->user();
            $backup = Backup::with(['user', 'agribusiness', 'delegation'])
                ->where('user_id', $user->id)
                ->findOrFail($id);

            return response()->json([
                'success' => true,
                'data'    => $backup,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Backup introuvable.',
                'error'   => $e->getMessage(),
            ], 404);
        }
    }
}
