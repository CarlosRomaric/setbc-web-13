<div class="purchase-evolution-chart">
    <div class="p-6 bg-white rounded-lg shadow-md">
        <h2 class="mb-4 text-2xl font-bold text-gray-800">Évolution des Types d'Achats</h2>

        <div class="mb-4">
            <div class="p-3 mb-3 border-l-4 border-blue-500 bg-blue-50">
                <p class="text-sm text-blue-700"><strong>Campagne:</strong> <span x-ref="campaignInfo"></span></p>
                <p class="text-sm text-blue-700"><strong>Période:</strong> <span x-ref="periodInfo"></span></p>
            </div>
        </div>

        <!-- Onglets -->
        <div class="mb-4">
            <div class="flex flex-wrap border-b border-gray-200">
                <button
                    class="tab-button px-4 py-2 font-medium text-gray-600 border-b-2 border-transparent hover:text-gray-800 hover:border-gray-300 active-tab"
                    data-tab="PAIEMENT_EFFECTUE"
                >
                    Paiement Effectué
                </button>
                <button
                    class="tab-button px-4 py-2 font-medium text-gray-600 border-b-2 border-transparent hover:text-gray-800 hover:border-gray-300"
                    data-tab="DEPOT_VENTE_NON_REGLE"
                >
                    Dépôt Vente Non Réglé
                </button>
                <button
                    class="tab-button px-4 py-2 font-medium text-gray-600 border-b-2 border-transparent hover:text-gray-800 hover:border-gray-300"
                    data-tab="PAIEMENT_EN_ATTENTE"
                >
                    Paiement En Attente
                </button>
                <button
                    class="tab-button px-4 py-2 font-medium text-gray-600 border-b-2 border-transparent hover:text-gray-800 hover:border-gray-300"
                    data-tab="CHARGEMENTS"
                >
                    Chargements
                </button>
            </div>
        </div>

        <!-- Contenu des onglets -->
        <div class="tab-content">
            <!-- Paiement Effectué -->
            <div id="tab-PAIEMENT_EFFECTUE" class="tab-pane active">
                <div class="mb-6">
                    <canvas id="chartCanvas-PAIEMENT_EFFECTUE" width="400" height="200"></canvas>
                </div>
            </div>

            <!-- Dépôt Vente Non Réglé -->
            <div id="tab-DEPOT_VENTE_NON_REGLE" class="tab-pane hidden">
                <div class="mb-6">
                    <canvas id="chartCanvas-DEPOT_VENTE_NON_REGLE" width="400" height="200"></canvas>
                </div>
            </div>

            <!-- Paiement En Attente -->
            <div id="tab-PAIEMENT_EN_ATTENTE" class="tab-pane hidden">
                <div class="mb-6">
                    <canvas id="chartCanvas-PAIEMENT_EN_ATTENTE" width="400" height="200"></canvas>
                </div>
            </div>

            <!-- Chargements -->
            <div id="tab-CHARGEMENTS" class="tab-pane hidden">
                <div class="mb-6">
                    <canvas id="chartCanvas-CHARGEMENTS" width="400" height="200"></canvas>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        // Variables pour stocker les instances des graphiques
        let charts = {};

        // Fonction pour créer ou mettre à jour un graphique
        function createOrUpdateChart(tabName, data) {
            const canvasId = 'chartCanvas-' + tabName;
            const canvas = document.getElementById(canvasId);
            if (!canvas) {
                console.error(`Canvas element with ID ${canvasId} not found`);
                return;
            }
            const ctx = canvas.getContext('2d');

            // Détruire l'ancien graphique s'il existe
            if (charts[tabName]) {
                charts[tabName].destroy();
            }

            // Créer le nouveau graphique
            charts[tabName] = new Chart(ctx, {
                type: 'line',
                data: data,
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        title: {
                            display: true,
                            text: tabName === 'all' ? 'Évolution de Tous les Types d\'Achats (en tonnes)' :
                                 'Évolution des ' + getTabLabel(tabName) + ' (en tonnes)',
                            font: {
                                size: 18,
                                weight: 'bold'
                            }
                        },
                        legend: {
                            display: tabName === 'all',
                            position: 'top',
                            labels: {
                                usePointStyle: true,
                                pointStyle: 'rect',
                                font: {
                                    size: 12
                                },
                                generateLabels: function(chart) {
                                    const datasets = chart.data.datasets;
                                    return datasets.map((dataset, i) => {
                                        return {
                                            text: dataset.label,
                                            fillStyle: dataset.backgroundColor,
                                            hidden: !chart.isDatasetVisible(i),
                                            lineCap: dataset.borderCapStyle,
                                            lineDash: dataset.borderDash,
                                            lineDashOffset: dataset.borderDashOffset,
                                            lineJoin: dataset.borderJoinStyle,
                                            lineWidth: dataset.borderWidth,
                                            strokeStyle: dataset.borderColor,
                                            pointStyle: 'rect',
                                            rotation: 0,
                                            datasetIndex: i
                                        };
                                    });
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            title: {
                                display: true,
                                text: 'Poids (tonnes)'
                            }
                        },
                        x: {
                            title: {
                                display: true,
                                text: 'Mois'
                            }
                        }
                    }
                }
            });
        }

        // Fonction pour obtenir le libellé d'un onglet
        function getTabLabel(tabName) {
            const tabLabels = {
                'PAIEMENT_EFFECTUE': 'Paiement Effectué',
                'DEPOT_VENTE_NON_REGLE': 'Dépôt Vente Non Réglé',
                'PAIEMENT_EN_ATTENTE': 'Paiement En Attente',
                'CHARGEMENTS': 'Chargements'
            };
            return tabLabels[tabName] || '';
        }

        // Fonction pour basculer entre les onglets
        function switchTab(activeTab) {
            // Masquer tous les panneaux d'onglets
            document.querySelectorAll('.tab-pane').forEach(pane => {
                pane.classList.add('hidden');
            });

            // Afficher le panneau actif
            const activePane = document.getElementById('tab-' + activeTab);
            if (activePane) {
                activePane.classList.remove('hidden');
            }

            // Mettre à jour les classes CSS des boutons d'onglet
            document.querySelectorAll('.tab-button').forEach(button => {
                button.classList.remove('active-tab', 'text-blue-600', 'border-blue-500');
                if (button.dataset.tab === activeTab) {
                    button.classList.add('active-tab', 'text-blue-600', 'border-blue-500');
                }
            });

            // Obtenir les données du graphique
            let allData = @json($this->getEvolutionData());

            if (allData.error) {
                console.error('Erreur:', allData.error);
                return;
            }

            // Sélectionner les données appropriées selon l'onglet actif
            let chartData;
            // Vérifier d'abord si les données individuelles existent
            if (allData.individual_charts && allData.individual_charts[activeTab]) {
                chartData = allData.individual_charts[activeTab].data;
            } else {
                // Sinon, trouver le dataset correspondant à l'onglet sélectionné
                const targetDataset = allData.datasets.find(dataset => {
                    // Comparer avec le label exact ou une variation
                    return dataset.label.toUpperCase().includes(activeTab.replace('_', ' ').toUpperCase()) ||
                           dataset.label.toUpperCase().includes(activeTab.replace('_', '').toUpperCase());
                });

                if (targetDataset) {
                    chartData = {
                        labels: allData.labels,
                        datasets: [targetDataset]
                    };
                } else {
                    // Fallback: créer un dataset vide
                    chartData = {
                        labels: allData.labels,
                        datasets: [{
                            label: getTabLabel(activeTab),
                            data: Array(allData.labels.length).fill(0),
                            backgroundColor: 'rgba(0, 0, 0, 0.1)',
                            borderColor: 'rgba(0, 0, 0, 0.1)'
                        }]
                    };
                }
            }

            // Créer ou mettre à jour le graphique
            setTimeout(() => {
                createOrUpdateChart(activeTab, chartData);
            }, 10); // Petit délai pour s'assurer que l'élément est visible avant de dessiner le graphique
        }

        // Attendre que le composant soit monté
        document.addEventListener('livewire:load', function () {
            // Récupérer les données via Livewire
            let data = @json($this->getEvolutionData());

            if (data.error) {
                console.error('Erreur:', data.error);
                return;
            }

            // Mettre à jour les informations de la campagne
            if (document.querySelector('[x-ref="campaignInfo"]')) {
                document.querySelector('[x-ref="campaignInfo"]').textContent = data.period.campaign_name;
            }
            if (document.querySelector('[x-ref="periodInfo"]')) {
                document.querySelector('[x-ref="periodInfo"]').textContent =
                    data.period.start + ' au ' + data.period.end;
            }

            // Initialiser le premier onglet (Paiement Effectué)
            switchTab('PAIEMENT_EFFECTUE');

            // Ajouter des écouteurs d'événements aux boutons d'onglet
            document.querySelectorAll('.tab-button').forEach(button => {
                button.addEventListener('click', function() {
                    switchTab(this.dataset.tab);
                });
            });
        });

        // Nettoyer les graphiques quand le composant est supprimé
        document.addEventListener('livewire:navigating', () => {
            Object.keys(charts).forEach(key => {
                if(charts[key]) {
                    charts[key].destroy();
                    charts[key] = null;
                }
            });
        });
    </script>
</div>
