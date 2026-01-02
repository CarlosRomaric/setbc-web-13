<div class="purchase-evolution-chart">
    <div class="bg-white rounded-lg shadow-md p-6">
        <h2 class="text-2xl font-bold mb-4 text-gray-800">Évolution des Types d'Achats</h2>
        
        <div class="mb-4">
            <div class="bg-blue-50 border-l-4 border-blue-500 p-3 mb-3">
                <p class="text-blue-700 text-sm"><strong>Campagne:</strong> <span x-ref="campaignInfo"></span></p>
                <p class="text-blue-700 text-sm"><strong>Période:</strong> <span x-ref="periodInfo"></span></p>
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
                                // Rendre les légendes avec des rectangles pleins
                                usePointStyle: true,
                                pointStyle: 'rect',
                                font: {
                                    size: 12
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