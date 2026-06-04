<?php

namespace App\Http\Livewire\Deployment;

use Livewire\Component;

class GitLogTable extends Component
{
    public array $commits = [];
    public string $error = '';

    public function mount(): void
    {
        $this->loadLog();
    }

    public function loadLog(): void
    {
        $output = [];
        $exitCode = 0;

        $path = base_path();
        exec('git -c safe.directory=' . escapeshellarg($path) . ' -C ' . escapeshellarg($path) . ' log --pretty=format:"%H|%an|%ae|%ad|%s" --date=format:"%d-%m-%Y %H:%M:%S" -50 2>&1', $output, $exitCode);

        if ($exitCode !== 0) {
            $this->error = 'Impossible de lire le log git : ' . implode(' ', $output);
            return;
        }

        $this->commits = collect($output)
            ->filter()
            ->map(function (string $line): array {
                [$hash, $author, $email, $date, $message] = array_pad(explode('|', $line, 5), 5, '');
                return compact('hash', 'author', 'email', 'date', 'message');
            })
            ->values()
            ->toArray();
    }

    public function render()
    {
        return view('livewire.deployment.git-log-table');
    }
}
