<div class="purchase-evolution-chart">
    <div class="p-6 bg-white rounded-lg shadow-md">
        <h2 class="mb-4 text-2xl font-bold text-gray-800">Évolution des Types d'Achats</h2>

        <div class="mb-4">
            <div class="p-3 mb-3 border-l-4 border-blue-500 bg-blue-50">
                <p class="text-sm text-blue-700"><strong>Campagne:</strong> <span x-ref="campaignInfo"></span></p>
                <p class="text-sm text-blue-700"><strong>Période:</strong> <span x-ref="periodInfo"></span></p>
            </div>
        </div>

        <div class="mb-6">
            <canvas x-ref="chartCanvas" width="400" height="200"></canvas>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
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

            // Créer le graphique
            const ctx = document.querySelector('[x-ref="chartCanvas"]').getContext('2d');
            if(window.purchaseEvolutionChart) {
                window.purchaseEvolutionChart.destroy(); // Détruire l'ancien graphique s'il existe
            }
            window.purchaseEvolutionChart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: data.labels,
                    datasets: data.datasets
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        title: {
                            display: true,
                            text: 'Évolution des Types d\'Achats (en tonnes)',
                            font: {
                                size: 18,  // Augmenter la taille de la police du titre
                                weight: 'bold'
                            }
                        },
                        legend: {
                            display: true,
                            position: 'top',
                            labels: {
                                // Utiliser la couleur de fond (backgroundColor) pour les légendes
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
                                            fillStyle: dataset.backgroundColor, // Utiliser la couleur de fond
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
        });

        // Nettoyer le graphique quand le composant est supprimé
        document.addEventListener('livewire:navigating', () => {
            if(window.purchaseEvolutionChart) {
                window.purchaseEvolutionChart.destroy();
                window.purchaseEvolutionChart = null;
            }
        });
    </script>
</div>
