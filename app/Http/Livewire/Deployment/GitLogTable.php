<?php

namespace App\Http\Livewire\Deployment;

use Livewire\Component;

class GitLogTable extends Component
{
    public array $commits = [];
    public array $contributorStats = [];
    public string $error = '';
    public string $search = '';

    /**
     * Contributeurs ciblés pour le graphe « commits par contributeur ».
     * Chaque cible agrège tous les alias git (noms/emails) dont l'auteur OU
     * l'email contient l'un des motifs (insensible à la casse).
     */
    private array $focusContributors = [
        ['label' => "N'Guetta Carlos Romaric", 'patterns' => ['nguetta']],
        ['label' => 'Ibrahim Fleifel',          'patterns' => ['fleifel', 'bob']],
        ['label' => 'setbc.ci@qa.setbc.ci',     'patterns' => ['qa.setbc.ci']],
    ];

    public function mount(): void
    {
        $this->loadLog();
    }

    public function loadLog(): void
    {
        $this->error = '';
        $this->commits = [];
        $output = [];
        $exitCode = 0;

        $path = base_path();

        $gitconfigPath = storage_path('app/.gitconfig-web');
        if (!file_exists($gitconfigPath)) {
            file_put_contents($gitconfigPath, "[safe]\n\tdirectory = *\n");
        }

        putenv('GIT_CONFIG_GLOBAL=' . $gitconfigPath);

        $cmd = 'git -C ' . escapeshellarg($path)
            . ' log --pretty=format:"%H|%an|%ae|%ad|%s" --date=format:"%d-%m-%Y %H:%M:%S" -50 2>&1';

        exec($cmd, $output, $exitCode);

        putenv('GIT_CONFIG_GLOBAL');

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

        $this->loadContributorStats($path, $gitconfigPath);

        // Rafraîchit le graphe côté navigateur après un rechargement manuel.
        $this->dispatchBrowserEvent('focus-stats-updated', ['stats' => $this->buildFocusStats()]);
    }

    /**
     * Agrège le nombre de commits par contributeur ciblé (tous alias confondus).
     *
     * @return array<int, array{label: string, count: int}>
     */
    private function buildFocusStats(): array
    {
        return collect($this->focusContributors)
            ->map(function (array $target): array {
                $count = collect($this->contributorStats)
                    ->filter(function (array $c) use ($target): bool {
                        $haystack = mb_strtolower(($c['author'] ?? '') . ' ' . ($c['email'] ?? ''));
                        foreach ($target['patterns'] as $pattern) {
                            if (str_contains($haystack, $pattern)) {
                                return true;
                            }
                        }
                        return false;
                    })
                    ->sum('count');

                return ['label' => $target['label'], 'count' => (int) $count];
            })
            ->toArray();
    }

    private function loadContributorStats(string $path, string $gitconfigPath): void
    {
        $output   = [];
        $exitCode = 0;

        putenv('GIT_CONFIG_GLOBAL=' . $gitconfigPath);

        $cmd = 'git -C ' . escapeshellarg($path)
            . ' shortlog -sne --no-merges HEAD 2>&1';

        exec($cmd, $output, $exitCode);

        putenv('GIT_CONFIG_GLOBAL');

        if ($exitCode !== 0) {
            return;
        }

        $this->contributorStats = collect($output)
            ->filter()
            ->map(function (string $line): array {
                // Format: "   42\tAuthor Name <email@domain.com>"
                preg_match('/^\s*(\d+)\s+(.+?)\s+<(.+?)>\s*$/', $line, $m);
                return [
                    'count'  => (int) ($m[1] ?? 0),
                    'author' => $m[2] ?? trim($line),
                    'email'  => $m[3] ?? '',
                ];
            })
            ->filter(fn ($c) => $c['count'] > 0)
            ->sortByDesc('count')
            ->values()
            ->toArray();
    }

    public function render()
    {
        $commits = collect($this->commits);

        if ($this->search !== '') {
            $search = mb_strtolower($this->search);
            $commits = $commits->filter(fn ($c) =>
                str_contains(mb_strtolower($c['message']), $search) ||
                str_contains(mb_strtolower($c['author']), $search) ||
                str_contains($c['hash'], $search)
            );
        }

        $focusStats = $this->buildFocusStats();

        return view('livewire.deployment.git-log-table', [
            'filteredCommits'   => $commits->values(),
            'focusStats'        => $focusStats,
            'totalContributors' => count($focusStats),
            'totalCommits'      => array_sum(array_column($focusStats, 'count')),
        ]);
    }
}
