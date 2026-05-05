<?php

namespace App\Http\Livewire\Backup;

use App\Models\Backup;
use Illuminate\Support\Facades\Storage;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class DeleteBackup extends ModalComponent
{
    use LivewireAlert;

    public ?Backup $backup = null;
    public bool $loading = false;

    public static function modalMaxWidth(): string
    {
        return 'md';
    }

    public function mount(string $backupId): void
    {
        $this->backup = Backup::find($backupId);
    }

    public function destroy(): void
    {
        if (!auth()->user()->can('BACKUP SUPPRESSION')) {
            $this->alert('error', "Vous n'avez pas la permission de supprimer une sauvegarde.", [
                'position' => 'top-end',
                'timer'    => 3000,
                'toast'    => true,
                'width'    => '400',
            ]);
            $this->closeModal();

            return;
        }

        if (!$this->backup) {
            $this->alert('error', 'Sauvegarde introuvable.', [
                'position' => 'top-end',
                'timer'    => 3000,
                'toast'    => true,
                'width'    => '400',
            ]);
            $this->closeModal();

            return;
        }

        $this->loading = true;

        if (Storage::disk('backups')->exists($this->backup->file_path)) {
            Storage::disk('backups')->delete($this->backup->file_path);
        }

        $this->backup->delete();

        $this->closeModal();

        $this->alert('success', 'Sauvegarde supprimée avec succès.', [
            'position' => 'top-end',
            'timer'    => 3000,
            'toast'    => true,
            'width'    => '400',
        ]);

        $this->loading = false;
        $this->emit('refreshList');
    }

    public function render()
    {
        return view('livewire.backup.delete-backup');
    }
}
