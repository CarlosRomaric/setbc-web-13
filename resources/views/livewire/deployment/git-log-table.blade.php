<div>
    {{-- Graphe : commits par contributeur ciblé --}}
    @if(!empty($focusStats))
    <div class="mb-6 bg-white rounded-lg shadow border border-gray-100 p-4" wire:ignore>
        <h3 class="text-sm font-semibold text-gray-700 mb-3">Commits par contributeur</h3>
        <div style="height: 260px;">
            <canvas id="commitFocusChart"></canvas>
        </div>
    </div>
    @endif

    {{-- Statistiques contributeurs --}}
    @if($totalContributors > 0)
    <div class="mb-6">
        <div class="flex items-center gap-4 mb-3">
            <div class="flex items-center gap-2 px-4 py-2 bg-white rounded-lg shadow border border-gray-100">
                <svg class="w-5 h-5 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                </svg>
                <span class="text-sm text-gray-500">Contributeurs</span>
                <span class="text-lg font-bold text-gray-800">{{ $totalContributors }}</span>
            </div>
            <div class="flex items-center gap-2 px-4 py-2 bg-white rounded-lg shadow border border-gray-100">
                <svg class="w-5 h-5 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <span class="text-sm text-gray-500">Commits (hors merges)</span>
                <span class="text-lg font-bold text-gray-800">{{ $totalCommits }}</span>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach($focusStats as $contributor)
            @php $pct = $totalCommits > 0 ? round($contributor['count'] / $totalCommits * 100) : 0; @endphp
            <div class="flex items-center gap-3 bg-white rounded-lg shadow border border-gray-100 px-4 py-3">
                <div class="flex-shrink-0 w-9 h-9 rounded-full bg-indigo-100 flex items-center justify-center text-sm font-bold text-indigo-600">
                    {{ strtoupper(mb_substr($contributor['label'], 0, 1)) }}
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-medium text-gray-800 truncate">{{ $contributor['label'] }}</p>
                    <div class="mt-1 flex items-center gap-2">
                        <div class="flex-1 bg-gray-200 rounded-full h-1.5">
                            <div class="bg-indigo-500 h-1.5 rounded-full" style="width: {{ $pct }}%"></div>
                        </div>
                        <span class="text-xs text-gray-500 whitespace-nowrap">{{ $contributor['count'] }} commits ({{ $pct }}%)</span>
                    </div>
                </div>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    <div class="flex items-center justify-between gap-3 mb-4">
        <div class="relative flex-1 max-w-md">
            <input
                type="text"
                wire:model.debounce.300ms="search"
                placeholder="Rechercher par message, auteur ou hash..."
                class="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
            />
            <svg class="absolute left-3 top-2.5 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11A6 6 0 115 11a6 6 0 0112 0z"/>
            </svg>
        </div>
        <div>
        <button wire:click="loadLog" wire:loading.attr="disabled" type="button"
            class="inline-flex items-center px-4 py-2 text-sm font-medium text-white rounded-md shadow-sm btn-primary hover:bg-white hover:text-[#1d2939] border border-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500 disabled:opacity-50 disabled:cursor-wait">
            <svg wire:loading.remove wire:target="loadLog" class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
            </svg>
            <svg wire:loading wire:target="loadLog" class="animate-spin w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
            </svg>
            <span wire:loading.remove wire:target="loadLog">Actualiser</span>
            <span wire:loading wire:target="loadLog">Chargement...</span>
        </button>
        </div>

        {{--
            ⚠️ LE BOUTON N'APPARAIT QU'AVEC LA PERMISSION, ET CE @can NE PROTEGE
            RIEN : il evite d'afficher une commande inutilisable. La garde qui
            compte est dans GitLogTable::redemarrerQueues(), parce qu'un
            composant Livewire reste appelable depuis le navigateur.

            La confirmation est volontairement explicite : l'action est sans
            retour en arriere et touche TOUS les traitements de fond.
        --}}
        @can(\App\Http\Livewire\Deployment\GitLogTable::PERMISSION_REDEMARRAGE)
        <div>
        <button
            type="button"
            wire:click="redemarrerQueues"
            wire:loading.attr="disabled"
            wire:target="redemarrerQueues"
            {{-- ⚠️ « return false » NE SUFFIT PAS avec Livewire 2 : wire:click pose son
                 propre ecouteur, qui se declenche quand meme. stopImmediatePropagation()
                 est ce qui l'empeche reellement de partir sur un « Annuler ». --}}
            onclick="confirm('Redemarrer les queues ? Les workers termineront leur job en cours, puis repartiront avec le code deploye.') || event.stopImmediatePropagation()"
            class="inline-flex items-center px-4 py-2 text-sm font-medium text-white bg-amber-600 rounded-md shadow-sm hover:bg-amber-700 border border-amber-700 focus:outline-none focus:ring-2 focus:ring-amber-500 disabled:opacity-50 disabled:cursor-wait">
            <svg wire:loading.remove wire:target="redemarrerQueues" class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M13 10V3L4 14h7v7l9-11h-7z" />
            </svg>
            <svg wire:loading wire:target="redemarrerQueues" class="animate-spin w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
            </svg>
            <span wire:loading.remove wire:target="redemarrerQueues">Redemarrer les queues</span>
            <span wire:loading wire:target="redemarrerQueues">Arret en cours...</span>
        </button>
        </div>
        @endcan
    </div>

    @if($queueMessage)
        <div class="bg-green-100 border border-green-400 text-green-800 px-4 py-3 rounded mb-4">
            {{ $queueMessage }}
        </div>
    @endif

    @if($queueError)
        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
            {{ $queueError }}
        </div>
    @endif

    @if($error)
        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
            {{ $error }}
        </div>
    @endif

    <div class="overflow-x-auto rounded-lg shadow">
        <table class="min-w-full divide-y divide-gray-200 bg-white text-sm">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-4 py-3 text-left font-semibold text-gray-600 uppercase tracking-wider">Commit</th>
                    <th class="px-4 py-3 text-left font-semibold text-gray-600 uppercase tracking-wider">Date</th>
                    <th class="px-4 py-3 text-left font-semibold text-gray-600 uppercase tracking-wider">Auteur</th>
                    <th class="px-4 py-3 text-left font-semibold text-gray-600 uppercase tracking-wider">Message</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($filteredCommits as $commit)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3 font-mono text-xs text-gray-500">
                            {{ substr($commit['hash'], 0, 8) }}
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap text-gray-700">
                            {{ $commit['date'] }}
                        </td>
                        <td class="px-4 py-3 text-gray-700">
                            <div>{{ $commit['author'] }}</div>
                            <div class="text-xs text-gray-400">{{ $commit['email'] }}</div>
                        </td>
                        <td class="px-4 py-3 text-gray-800">
                            {{ $commit['message'] }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="px-4 py-6 text-center text-gray-400">Aucun commit trouvé.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Chart.js : graphe des commits par contributeur ciblé --}}
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <script>
        (function () {
            var commitFocusChart = null;

            function renderCommitFocusChart(stats) {
                var canvas = document.getElementById('commitFocusChart');
                if (!canvas || typeof Chart === 'undefined' || !Array.isArray(stats)) {
                    return;
                }

                var labels = stats.map(function (s) { return s.label; });
                var data   = stats.map(function (s) { return s.count; });
                var colors = ['#6366f1', '#10b981', '#f59e0b', '#ef4444', '#0ea5e9'];

                if (commitFocusChart) {
                    commitFocusChart.data.labels = labels;
                    commitFocusChart.data.datasets[0].data = data;
                    commitFocusChart.update();
                    return;
                }

                commitFocusChart = new Chart(canvas.getContext('2d'), {
                    type: 'bar',
                    data: {
                        labels: labels,
                        datasets: [{
                            label: 'Commits',
                            data: data,
                            backgroundColor: labels.map(function (_, i) { return colors[i % colors.length]; }),
                            borderRadius: 4
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: { callbacks: { label: function (c) { return c.parsed.y + ' commits'; } } }
                        },
                        scales: {
                            y: { beginAtZero: true, ticks: { precision: 0 } }
                        }
                    }
                });
            }

            var initialFocusStats = @json($focusStats);

            function bootCommitFocusChart() { renderCommitFocusChart(initialFocusStats); }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', bootCommitFocusChart);
            } else {
                bootCommitFocusChart();
            }

            // Mise à jour après un clic sur « Actualiser » (Livewire dispatchBrowserEvent).
            window.addEventListener('focus-stats-updated', function (e) {
                renderCommitFocusChart(e.detail && e.detail.stats ? e.detail.stats : (e.detail || []));
            });
        })();
    </script>
</div>
