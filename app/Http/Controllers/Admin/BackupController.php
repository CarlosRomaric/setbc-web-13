<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Backup;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BackupController extends Controller
{
    public function index(): View
    {
        $this->authorize('BACKUP LISTE');

        return view('backend.backup.index');
    }

    public function download(Backup $backup): StreamedResponse
    {
        $this->authorize('BACKUP LISTE');

        abort_unless(Storage::disk('backups')->exists($backup->file_path), 404, 'Fichier introuvable.');

        return Storage::disk('backups')->download($backup->file_path, $backup->filename);
    }

    public function viewJson(Backup $backup): Response
    {
        $this->authorize('BACKUP LISTE');

        abort_unless(Storage::disk('backups')->exists($backup->file_path), 404, 'Fichier introuvable.');

        $content = Storage::disk('backups')->get($backup->file_path);
        $decoded = json_decode($content);

        if (json_last_error() === JSON_ERROR_NONE) {
            $content = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return response($content, 200)
            ->header('Content-Type', 'application/json; charset=utf-8');
    }
}
