<?php

namespace App\Http\Livewire\Deployment;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Livewire\Component;

class GitLogTable extends Component
{
    /**
     * ⚠️ PAS D'EMAIL DANS LES PROPRIÉTÉS PUBLIQUES (pentest V12).
     *
     * Une propriété publique Livewire part dans le HTML de la page
     * (wire:initial-data) : la retirer du gabarit ne suffit pas. Les commits ne
     * gardent donc que le nom de l'auteur, et seul le décompte agrégé par
     * contributeur ciblé est conservé ; les emails lus par « git shortlog »
     * servent au regroupement puis sont oubliés.
     */
    public array $commits = [];

    /** @var array<int, array{label: string, count: int}> */
    public array $focusStats = [];

    public string $error = '';
    public string $search = '';

    /** Le retour du redemarrage des queues, affiche sous la barre d'outils. */
    public string $queueMessage = '';

    public string $queueError = '';

    /**
     * ⚠️ SEPAREE DE « DEPLOYMENT LOGS ». Voir redemarrerQueues() et
     * DeploymentQueueRestartPermissionSeeder.
     */
    public const PERMISSION_REDEMARRAGE = 'DEPLOYMENT QUEUE RESTART';

    /**
     * Contributeurs ciblés pour le graphe « commits par contributeur ».
     * Chaque cible agrège tous les alias git (noms/emails) dont l'auteur OU
     * l'email contient l'un des motifs (insensible à la casse).
     */
    private array $focusContributors = [
        ['label' => "N'Guetta Carlos Romaric", 'patterns' => ['nguetta']],
        ['label' => 'Ibrahim Fleifel',          'patterns' => ['fleifel', 'bob']],
        ['label' => 'Compte serveur QA',         'patterns' => ['qa.setbc.ci']],
    ];

    public function mount(): void
    {
        $this->loadLog();
    }

    // ------------------------------------------------------------------------
    // LE REDEMARRAGE DES QUEUES
    // ------------------------------------------------------------------------

    /**
     * ========================================================================
     *  POURQUOI CE BOUTON EXISTE
     * ========================================================================
     *
     * Un worker de queue charge le code PHP en memoire AU DEMARRAGE et ne le
     * relit plus jamais. Apres un deploiement, l'ecran sert donc le code neuf
     * pendant que les jobs — exports Excel, SMS, imports — continuent de tourner
     * sur l'ancien, parfois pendant des jours.
     *
     * 🐞 C'est exactement ce qu'on a vecu sur l'export des cooperatives : la
     * regle « une campagne choisie ne garde que les acheteuses » etait deployee,
     * l'ecran filtrait correctement, et le fichier recu par mail continuait de
     * lister tout le monde. Aucune erreur nulle part — juste deux versions du
     * meme code qui tournaient en meme temps.
     *
     * ------------------------------------------------------------------------
     *  ⚠️ C'EST « horizon:terminate », ET SURTOUT PAS « queue:restart »
     * ------------------------------------------------------------------------
     *
     * Le projet tourne sous Horizon. « queue:restart » pose un drapeau en cache
     * que les workers du socle relisent entre deux jobs ; les processus
     * d'Horizon, eux, sont piloted par leur maitre. La commande qui les concerne
     * est « horizon:terminate » : le maitre laisse chaque worker FINIR SON JOB
     * EN COURS, puis sort. Rien n'est perdu, aucun export en vol n'est coupe.
     *
     * ⚠️ ET C'EST SUPERVISOR QUI RELANCE, PAS NOUS. « terminate » arrete ; il ne
     * redemarre rien. Sur une machine ou Horizon n'est pas surveille par
     * Supervisor (ou son equivalent), ce bouton ETEINT LES QUEUES SANS LES
     * RALLUMER. A verifier avant d'accorder la permission sur un environnement.
     *
     * ------------------------------------------------------------------------
     *  ⚠️ LA PERMISSION EST VERIFIEE ICI, PAS SEULEMENT DANS LA VUE
     * ------------------------------------------------------------------------
     *
     * Un composant Livewire est une ROUTE A PART ENTIERE : masquer le bouton
     * dans le gabarit ne protege rien, l'action reste appelable depuis le
     * navigateur. La garde doit etre dans la methode — c'est elle qui decide.
     *
     * La permission est distincte de « DEPLOYMENT LOGS » : lire l'historique et
     * couper les workers ne sont pas le meme pouvoir. Elle vit EN BASE, donc par
     * environnement : accordee en QA, jamais semee en production.
     */
    public function redemarrerQueues(): void
    {
        $this->queueMessage = '';
        $this->queueError = '';

        if (! Gate::allows(self::PERMISSION_REDEMARRAGE)) {
            // ⚠️ On n'abort() pas : une exception dans une action Livewire donne
            // un ecran casse la ou un message clair suffit. Le refus est trace.
            Log::warning('Redemarrage des queues refuse.', [
                'user_id' => optional(auth()->user())->id,
            ]);

            $this->queueError = "Vous n'avez pas la permission de redemarrer les queues.";

            return;
        }

        try {
            Artisan::call('horizon:terminate');
        } catch (\Throwable $e) {
            // ⚠️ Horizon absent, Redis injoignable : on le DIT. Un bouton qui
            // repond « c'est fait » sans rien faire est pire que pas de bouton.
            Log::error('Redemarrage des queues en echec.', [
                'user_id' => optional(auth()->user())->id,
                'erreur' => $e->getMessage(),
            ]);

            $this->queueError = 'Le redemarrage a echoue : ' . $e->getMessage();

            return;
        }

        // ⚠️ QUI, ET QUAND. Une action qui touche les traitements de fond doit
        // laisser une trace nominative : c'est la premiere chose qu'on cherche
        // quand les queues se sont arretees sans raison apparente.
        Log::info('Redemarrage des queues demande depuis /deployment-logs.', [
            'user_id' => optional(auth()->user())->id,
            'email' => optional(auth()->user())->email,
        ]);

        $this->queueMessage = 'Arret demande. Les workers terminent leur job en cours, '
            . 'puis Supervisor les relance avec le code deploye.';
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
            . ' log --pretty=format:"%H|%an|%ad|%s" --date=format:"%d-%m-%Y %H:%M:%S" -50 2>&1';

        exec($cmd, $output, $exitCode);

        putenv('GIT_CONFIG_GLOBAL');

        if ($exitCode !== 0) {
            $this->error = 'Impossible de lire le log git : ' . implode(' ', $output);
            return;
        }

        $this->commits = collect($output)
            ->filter()
            ->map(function (string $line): array {
                [$hash, $author, $date, $message] = array_pad(explode('|', $line, 4), 4, '');
                return compact('hash', 'author', 'date', 'message');
            })
            ->values()
            ->toArray();

        $this->focusStats = $this->buildFocusStats($this->loadContributorStats($path, $gitconfigPath));

        // Rafraîchit le graphe côté navigateur après un rechargement manuel.
        $this->dispatchBrowserEvent('focus-stats-updated', ['stats' => $this->focusStats]);
    }

    /**
     * Agrège le nombre de commits par contributeur ciblé (tous alias confondus).
     *
     * @return array<int, array{label: string, count: int}>
     */
    private function buildFocusStats(array $contributorStats): array
    {
        return collect($this->focusContributors)
            ->map(function (array $target) use ($contributorStats): array {
                $count = collect($contributorStats)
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

    /**
     * @return array<int, array{count: int, author: string, email: string}>
     */
    private function loadContributorStats(string $path, string $gitconfigPath): array
    {
        $output   = [];
        $exitCode = 0;

        putenv('GIT_CONFIG_GLOBAL=' . $gitconfigPath);

        $cmd = 'git -C ' . escapeshellarg($path)
            . ' shortlog -sne --no-merges HEAD 2>&1';

        exec($cmd, $output, $exitCode);

        putenv('GIT_CONFIG_GLOBAL');

        if ($exitCode !== 0) {
            return [];
        }

        return collect($output)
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

        return view('livewire.deployment.git-log-table', [
            'filteredCommits'   => $commits->values(),
            'focusStats'        => $this->focusStats,
            'totalContributors' => count($this->focusStats),
            'totalCommits'      => array_sum(array_column($this->focusStats, 'count')),
        ]);
    }
}
