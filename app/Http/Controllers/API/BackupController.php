<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Backup;
use App\Models\User;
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
            'user_id'       => 'required|string|exists:users,id',
            'label'         => 'required|string|max:64',
            'filename'      => ['required', 'string', 'max:255', 'regex:/\.json$/i'],
            'device_serial' => 'required|string|max:128',
            'backup'        => 'required|file|max:10240',
        ]);

        try {
            $delegue = User::with('agribusiness')->find($data['user_id']);
            $file    = $request->file('backup');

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
                'user_id'         => $delegue->id,
                'agribusiness_id' => $delegue->agribusiness_id,
                'delegation_id'   => $delegue->delegation_id
                    ?? optional($delegue->agribusiness)->delegation_id,
                'label'           => $data['label'],
                'filename'        => $safeName,
                'device_serial'   => $data['device_serial'],
                'file_path'       => $relPath,
                'file_size'       => strlen($content),
                'file_hash'       => hash('sha256', $content),
                'backed_up_at'    => now(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Backup enregistré avec succès.',
                'data'    => [
                    'id'            => $backup->id,
                    'label'         => $backup->label,
                    'filename'      => $backup->filename,
                    'device_serial' => $backup->device_serial,
                    'file_size'     => $backup->file_size,
                    'file_hash'     => $backup->file_hash,
                    'backed_up_at'  => $backup->backed_up_at,
                    'created_at'    => $backup->created_at,
                    'user'          => [
                        'id'        => $delegue->id,
                        'firstname' => $delegue->firstname,
                        'lastname'  => $delegue->lastname,
                        'fullname'  => trim(($delegue->lastname ?? '') . ' ' . ($delegue->firstname ?? '')),
                    ],
                    'agribusiness'  => $delegue->agribusiness ? [
                        'id'    => $delegue->agribusiness->id,
                        'sigle' => $delegue->agribusiness->sigle ?? null,
                        'name'  => $delegue->agribusiness->name ?? null,
                    ] : null,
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

    public function listByUser(Request $request, string $userId): JsonResponse
    {
        try {
            $delegue = User::findOrFail($userId);

            $query = Backup::where('user_id', $delegue->id);

            if ($request->filled('device_serial')) {
                $query->where('device_serial', $request->device_serial);
            }

            $backups = $query->orderByDesc('backed_up_at')->get();

            $data = $backups->map(function (Backup $backup) {
                $fileExists = $backup->file_path
                    && Storage::disk('backups')->exists($backup->file_path);

                return [
                    'date'   => optional($backup->backed_up_at)->format('Y-m-d'),
                    'heure'  => optional($backup->backed_up_at)->format('H:i:s'),
                    'statut' => $fileExists ? 'actif' : 'inactif',
                    'volume' => $backup->human_size,
                ];
            });

            return response()->json([
                'success' => true,
                'user'    => [
                    'id'       => $delegue->id,
                    'fullname' => trim(($delegue->lastname ?? '') . ' ' . ($delegue->firstname ?? '')),
                ],
                'data'    => $data,
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Délégué introuvable.',
            ], 404);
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
