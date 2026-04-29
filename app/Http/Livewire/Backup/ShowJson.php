<?php

namespace App\Http\Livewire\Backup;

use App\Models\Backup;
use Illuminate\Support\Facades\Storage;
use LivewireUI\Modal\ModalComponent;

class ShowJson extends ModalComponent
{
    public ?string $backupId = null;
    public ?string $filename = null;
    public ?string $label = null;
    public ?string $deviceSerial = null;
    public ?string $humanSize = null;
    public ?string $createdAt = null;
    public ?string $jsonPretty = null;
    public ?string $error = null;
    public bool $tooLarge = false;
    public ?string $downloadUrl = null;

    protected int $maxInlineBytes = 5 * 1024 * 1024;

    public static function modalMaxWidth(): string
    {
        return '5xl';
    }

    public function mount(string $backupId): void
    {
        $backup = Backup::find($backupId);

        if (!$backup) {
            $this->error = 'Backup introuvable.';
            return;
        }

        $this->backupId     = $backup->id;
        $this->filename     = $backup->filename;
        $this->label        = $backup->label;
        $this->deviceSerial = $backup->device_serial;
        $this->humanSize    = $backup->human_size;
        $this->createdAt    = optional($backup->created_at)->format('d/m/Y H:i');
        $this->downloadUrl  = route('backend.backup.download', ['backup' => $backup->id]);

        if (!Storage::disk('backups')->exists($backup->file_path)) {
            $this->error = 'Le fichier de sauvegarde est introuvable sur le serveur.';
            return;
        }

        if (($backup->file_size ?? 0) > $this->maxInlineBytes) {
            $this->tooLarge = true;
            return;
        }

        try {
            $raw     = Storage::disk('backups')->get($backup->file_path);
            $decoded = json_decode($raw);

            if (json_last_error() === JSON_ERROR_NONE) {
                $this->jsonPretty = json_encode(
                    $decoded,
                    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                );
            } else {
                $this->jsonPretty = $raw;
            }
        } catch (\Throwable $e) {
            $this->error = "Impossible de lire le fichier : " . $e->getMessage();
        }
    }

    public function render()
    {
        return view('livewire.backup.show-json');
    }
}
