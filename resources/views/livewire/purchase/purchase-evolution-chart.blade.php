<div class="purchase-evolution-chart">
    <div class="p-6 bg-white rounded-lg shadow-md">
        <h2 class="mb-4 text-2xl font-bold text-gray-800">Évolution des volumes d'Achats</h2>

        <div class="mb-4">
            {{-- Ces trois valeurs sont écrites par le JavaScript plus bas, à partir
                 de chartData.period. Les <span> arrivent donc vides côté serveur.

                 ⚠️ « x-ref » est une directive ALPINE, et il n'y a pas d'x-data ici :
                 le script s'en sert comme d'un simple attribut, via
                 document.querySelector('[x-ref="…"]'). Ça fonctionne, mais ça
                 ressemble à de l'Alpine sans en être — à ne pas prendre pour une
                 portée Alpine si vous touchez à ce bloc. --}}
            <div class="p-3 mb-3 border-l-4 border-blue-500 bg-blue-50">
                {{-- Le produit vient du sélecteur « Sélectionner le produit » du
                     tableau de bord. L'afficher ici rend le lien vérifiable d'un
                     coup d'œil : si l'en-tête et le sélecteur se contredisent, le
                     graphe ne montre pas ce qu'on croit. --}}
                <p class="text-sm text-blue-700"><strong>Produit:</strong> <span x-ref="speculationInfo"></span></p>
                <p class="text-sm text-blue-700"><strong>Campagne:</strong> <span x-ref="campaignInfo"></span></p>
                <p class="text-sm text-blue-700"><strong>Période:</strong> <span x-ref="periodInfo"></span></p>
            </div>
        </div>

        <!-- Onglets -->
        <div class="mb-4">
            <div class="flex flex-wrap border-b border-gray-200">
                <button
                    class="px-4 py-2 font-medium text-gray-600 border-b-2 border-transparent tab-button hover:text-gray-800 hover:border-gray-300 active-tab"
                    data-tab="PAIEMENT_EFFECTUE"
                >
                    Payé
                </button>
                <button
                    class="px-4 py-2 font-medium text-gray-600 border-b-2 border-transparent tab-button hover:text-gray-800 hover:border-gray-300"
                    data-tab="DEPOT_VENTE_NON_REGLE"
                >
                    Dépôt-vente à régler
                </button>
                <button
                    class="px-4 py-2 font-medium text-gray-600 border-b-2 border-transparent tab-button hover:text-gray-800 hover:border-gray-300"
                    data-tab="PAIEMENT_EN_ATTENTE"
                >
                    En attente de paiement
                </button>
                <button
                    class="px-4 py-2 font-medium text-gray-600 border-b-2 border-transparent tab-button hover:text-gray-800 hover:border-gray-300"
                    data-tab="CHARGEMENTS"
                >
                    Chargé
                </button>
            </div>
        </div>

        <!-- Contenu des onglets -->
        <div class="tab-content">
            <!-- Paiement Effectué -->
            <div id="tab-PAIEMENT_EFFECTUE" class="tab-pane active">
                <div class="mb-6" style="position: relative; height: 350px;">
                    <canvas id="chartCanvas-PAIEMENT_EFFECTUE"></canvas>
                </div>
            </div>

            <!-- Dépôt Vente Non Réglé -->
            <div id="tab-DEPOT_VENTE_NON_REGLE" class="hidden tab-pane">
                <div class="mb-6" style="position: relative; height: 350px;">
                    <canvas id="chartCanvas-DEPOT_VENTE_NON_REGLE"></canvas>
                </div>
            </div>

            <!-- Paiement En Attente -->
            <div id="tab-PAIEMENT_EN_ATTENTE" class="hidden tab-pane">
                <div class="mb-6" style="position: relative; height: 350px;">
                    <canvas id="chartCanvas-PAIEMENT_EN_ATTENTE"></canvas>
                </div>
            </div>

            <!-- Chargements -->
            <div id="tab-CHARGEMENTS" class="hidden tab-pane">
                <div class="mb-6" style="position: relative; height: 350px;">
                    <canvas id="chartCanvas-CHARGEMENTS"></canvas>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
    let charts = {};

    function createOrUpdateChart(tabName, data) {
        const canvasId = 'chartCanvas-' + tabName;
        const canvas = document.getElementById(canvasId);
        if (!canvas) {
            console.error(`Canvas element not found: ${canvasId}`);
            return;
        }

        const ctx = canvas.getContext('2d');

        if (charts[tabName]) {
            charts[tabName].destroy();
        }

        // Vérifier si les données sont valides
        if (!data || !data.labels || !data.datasets || data.datasets.length === 0) {
            console.warn(`No valid data for ${tabName}`);
            // Créer un graphique vide
            charts[tabName] = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: [['Janvier',''],['Février',''],['Mars',''],['Avril',''],['Mai',''],['Juin',''],['Juillet',''],['Août',''],['Septembre',''],['Octobre',''],['Novembre',''],['Décembre','']],
                    datasets: [{
                        label: 'Aucune donnée',
                        data: Array(12).fill(0),
                        backgroundColor: 'rgba(200, 200, 200, 0.2)',
                        borderColor: 'rgba(200, 200, 200, 1)'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        title: {
                            display: true,
                            text: 'Aucune donnée disponible pour la période'
                        }
                    }
                }
            });
            return;
        }

        charts[tabName] = new Chart(ctx, {
            type: 'line',
            data: data,
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    title: {
                        display: true,
                        text: getTabLabel(tabName),
                        font: { size: 16, weight: 'bold' }
                    },
                    legend: {
                        display: data.datasets.length > 1,
                        position: 'top'
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        title: { display: true, text: 'Poids (tonnes)' }
                    },
                    x: {
                        title: { display: true, text: 'Mois' }
                    }
                }
            }
        });
    }

    /*
     * ⚠️ C'EST LE TITRE QUI PORTE LE MOT « VOLUMES », PAS L'ONGLET.
     *
     * Les onglets sont courts — « Payé », « Chargé » — parce qu'ils ne nomment
     * qu'un ETAT ; le titre du graphe qui s'ouvre dit ce qui est mesure :
     * « Évolution des volumes payés (en tonnes) ». Repeter « Volume » sur les
     * quatre onglets ET dans les quatre titres serait du bruit.
     *
     * Consequence a retenir avant de toucher a ces titres : si l'un d'eux perd
     * le mot « volumes », son onglet ne le dit nulle part et le lecteur n'a plus
     * aucun moyen de savoir qu'il regarde des tonnages. Ces quatre courbes
     * mesurent des TONNAGES classes selon ce qu'il est advenu du paiement — pas
     * des paiements. Les anciens libelles nommaient l'etat du paiement la ou
     * l'objet mesure est le volume : on cliquait sur « Paiement effectue » en
     * s'attendant a des francs, et on lisait des tonnes.
     *
     * La distinction entre les deux du milieu n'est pas cosmetique :
     *   - « a regler »            : dépôt-vente, reglement differe PAR ACCORD ;
     *                               une action est due, la situation est normale.
     *   - « en attente de paiement » : le paiement N'EST PAS PASSE ; quelque
     *                               chose bloque.
     * « Non regle » et « en attente » se lisaient comme des synonymes.
     */
    function getTabLabel(tabName) {
        const labels = {
            'PAIEMENT_EFFECTUE': 'Évolution des volumes payés (en tonnes)',
            'DEPOT_VENTE_NON_REGLE': 'Évolution des volumes en dépôt-vente à régler (en tonnes)',
            'PAIEMENT_EN_ATTENTE': 'Évolution des volumes en attente de paiement (en tonnes)',
            'CHARGEMENTS': 'Évolution des volumes chargés (en tonnes)'
        };
        return labels[tabName] || tabName;
    }

    function switchTab(activeTab) {
        // Masquer tous les panneaux
        document.querySelectorAll('.tab-pane').forEach(pane => {
            pane.classList.add('hidden');
        });

        // Afficher le panneau actif
        const activePane = document.getElementById('tab-' + activeTab);
        if (activePane) {
            activePane.classList.remove('hidden');
        }

        // Mettre à jour les boutons
        document.querySelectorAll('.tab-button').forEach(button => {
            button.classList.remove('active-tab', 'text-blue-600', 'border-blue-500');
            if (button.dataset.tab === activeTab) {
                button.classList.add('active-tab', 'text-blue-600', 'border-blue-500');
            }
        });

        // Récupérer les données depuis Livewire
        const chartData = @json($this->chartData);

        if (chartData.error) {
            console.error('Error:', chartData.error);
            return;
        }

        let dataForChart;

        // Utiliser les données individuelles si disponibles
        if (chartData.individual_charts && chartData.individual_charts[activeTab]) {
            dataForChart = chartData.individual_charts[activeTab].data;
        } else {
            // Sinon, créer un dataset unique
            const dataset = chartData.datasets?.find(ds =>
                ds.label.toUpperCase().includes(activeTab.replace('_', ' ').toUpperCase())
            );

            dataForChart = {
                labels: chartData.labels,
                datasets: dataset ? [dataset] : [{
                    label: getTabLabel(activeTab),
                    data: Array(12).fill(0),
                    backgroundColor: 'rgba(0,0,0,0.1)',
                    borderColor: 'rgba(0,0,0,0.1)'
                }]
            };
        }

        // Petit délai pour que le canvas soit visible
        setTimeout(() => {
            createOrUpdateChart(activeTab, dataForChart);
        }, 100);
    }

    // Initialisation après le chargement de Livewire
    document.addEventListener('livewire:load', function () {
        const chartData = @json($this->chartData);

        if (chartData.error) {
            console.error('Chart error:', chartData.error);
            return;
        }

        /**
         * « 2026-03-01 » devient « 01-03-2026 », pour l'affichage seulement.
         *
         * ⚠️ ON NE TOUCHE PAS AU FORMAT DE LA SOURCE (PurchaseEvolutionChart,
         * qui produit du Y-m-d). Ce format-là se TRIE correctement comme du
         * texte : « 2026-03-01 » < « 2026-08-31 ». En jour-mois-année, la
         * comparaison porte d'abord sur le JOUR et devient fausse dès que les
         * jours et les mois ne vont pas dans le même sens. Un test compare
         * justement ces bornes (PurchaseEvolutionChartScopeTest) : il ne
         * casserait pas franchement, il deviendrait faux par intermittence —
         * vert la plupart du temps, rouge un jour sans qu'on comprenne.
         *
         * Règle générale : la charge utile reste lisible par la machine, on ne
         * formate qu'au moment d'écrire à l'écran.
         */
        const enJourMoisAnnee = (dateIso) => {
            if (!dateIso) return 'N/A';

            const [annee, mois, jour] = String(dateIso).split('-');

            // Une valeur inattendue est rendue telle quelle plutôt que
            // transformée en « undefined-undefined-undefined ».
            return (annee && mois && jour) ? `${jour}-${mois}-${annee}` : dateIso;
        };

        // Mettre à jour les infos campagne
        if (chartData.period) {
            const speculationSpan = document.querySelector('[x-ref="speculationInfo"]');
            const campaignSpan = document.querySelector('[x-ref="campaignInfo"]');
            const periodSpan = document.querySelector('[x-ref="periodInfo"]');
            if (speculationSpan) speculationSpan.textContent = chartData.period.speculation_name || 'N/A';
            if (campaignSpan) campaignSpan.textContent = chartData.period.campaign_name || 'N/A';
            if (periodSpan) periodSpan.textContent = `${enJourMoisAnnee(chartData.period.start)} au ${enJourMoisAnnee(chartData.period.end)}`;
        }

        // Activer l'onglet par défaut
        switchTab('PAIEMENT_EFFECTUE');

        // Écouteurs d'événements
        document.querySelectorAll('.tab-button').forEach(button => {
            button.addEventListener('click', function() {
                switchTab(this.dataset.tab);
            });
        });
    });

    // Nettoyage
    document.addEventListener('livewire:navigating', () => {
        Object.keys(charts).forEach(key => {
            if (charts[key]) {
                charts[key].destroy();
                charts[key] = null;
            }
        });
    });
</script>
</div>
