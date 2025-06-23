
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reçu d'Achat - Conseil du Café-Cacao</title>
    <style>
        /* Reset et styles de base */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            background-color: #f5f5f5;
            color: #333;
            line-height: 1.6;
        }

        /* Conteneur principal */
        .receipt-container {
            max-width: 800px;
            margin: 20px auto;
            background-color: white;
            box-shadow: 0 0 20px rgba(0, 0, 0, 0.1);
            border-radius: 8px;
            overflow: hidden;
        }

        /* En-tête */
        .receipt-header {
            padding: 20px;
            border-bottom: 1px solid #e0e0e0;
            text-align: center;
            background-color: #f8f9fa;
        }

        .receipt-title {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 15px;
            margin-bottom: 10px;
        }

        .receipt-title img {
            width: 40px;
            height: 40px;
        }

        .receipt-title h1 {
            font-size: 1.5rem;
            font-weight: 600;
            color: #2c3e50;
        }

        /* Corps du reçu */
        .receipt-content {
            padding: 25px;
        }

        .receipt-section {
            margin-bottom: 25px;
        }

        .receipt-section-title {
            font-size: 1.1rem;
            font-weight: 600;
            color: #2c3e50;
            margin-bottom: 15px;
            padding-bottom: 5px;
            border-bottom: 2px solid #eee;
            text-transform: uppercase;
        }

        .receipt-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
        }

        .receipt-label {
            font-weight: 600;
            color: #555;
            flex: 1;
            text-transform: uppercase;
            font-size: 0.9rem;
        }

        .receipt-value {
            flex: 1;
            text-align: right;
            font-weight: 500;
            color: #333;
        }

        /* Liste des scellés */
        .seals-list {
            margin-top: 10px;
            padding-left: 20px;
        }

        .seal-item {
            margin-bottom: 5px;
            font-size: 0.9rem;
        }

        /* Pied de page */
        .receipt-footer {
            padding: 20px;
            border-top: 1px solid #e0e0e0;
            display: flex;
            justify-content: space-between;
            background-color: #f8f9fa;
        }

        .btn {
            padding: 10px 20px;
            border-radius: 4px;
            font-weight: 500;
            cursor: pointer;
            border: none;
            transition: all 0.3s ease;
        }

        .btn-cancel {
            background-color: #e74c3c;
            color: white;
        }

        .btn-cancel:hover {
            background-color: #c0392b;
        }

        .btn-print {
            background-color: #2ecc71;
            color: white;
        }

        .btn-print:hover {
            background-color: #27ae60;
        }

        /* Mise en valeur des montants */
        .amount {
            font-weight: 700;
            color: #e74c3c;
        }

        /* Responsive */
        @media print {
            body {
                background-color: white;
            }

            .receipt-container {
                box-shadow: none;
                margin: 0;
                max-width: 100%;
            }

            .receipt-footer {
                display: none;
            }
        }

        @media (max-width: 768px) {
            .receipt-row {
                flex-direction: column;
            }

            .receipt-value {
                text-align: left;
                margin-top: 5px;
            }
        }
    </style>
</head>
<body>
    <div class="receipt-container">
        <div class="receipt-header">
            <div class="receipt-title">
                <img src="{{ asset('assets/images/embleme_civ.png') }}" alt="banner" width="30" height="30">
                <h1>Le Conseil du Café-Cacao</h1>
            </div>
        </div>

        <div class="receipt-content">
            <div class="receipt-section">

                <div class="receipt-row">
                    <span class="receipt-label">Achat</span>
                    <span class="receipt-value">
                        @if($purchase->origin=="ONLINE")
                        EN LIGNE
                        @else
                            HORS LIGNE
                        @endif
                    </span>
                </div>
                <div class="receipt-row">
                    <span class="receipt-label">Date: </span>
                    <span class="receipt-value">{{ date('d-m-Y H:i:s', strtotime($purchase->created_at))}}</span>
                </div>
                <div class="receipt-row">
                    <span class="receipt-label">Réf: </span>
                    <span class="receipt-value">{{ $purchase->reference }}</span>
                </div>
                 @if(!empty($purchase->depotventes->toArray()))
                        <?php
                            $depotVente = App\Models\Depotvente::where('purchase_id', $purchase->id)->first();
                        ?>
                    <div class="receipt-row">

                            <span class="receipt-label">Statut du paiement</span>
                            <span class="receipt-value">DEPOT VENTE</span>
                    </div>
                    <div class="receipt-row">
                            <span class="receipt-label">Date d'échéance</span>
                            <span class="receipt-value">{{ date('d-m-Y', strtotime($depotVente->due_date)) }}</span>
                    </div>
                @else
                    <div class="receipt-row">
                            <span class="receipt-label">Statut du paiement</span>
                            <span class="receipt-value">{{ $purchase->status }}</span>
                    </div>

                 @endif
            </div>

            <div class="receipt-section">

                <div class="receipt-row">
                    <span class="receipt-label">Produit: </span>
                    <span class="receipt-value">{{ $purchase->year->speculation->speculation_name }}</span>
                </div>
                <div class="receipt-row">
                    <span class="receipt-label">Certification</span>
                    <span class="receipt-value">{{ $purchase->certifications }}</span>
                </div>
            </div>

            <div class="receipt-section">

                <div class="receipt-row">
                    <span class="receipt-label">Délégué:</span>
                    <span class="receipt-value">{{ $purchase->user->lastname }} {{ $purchase->user->firstname }}</span>
                </div>
                <div class="receipt-row">

                    <span class="receipt-value">Matricule: {{ $purchase->farmer->reference }}</span>
                    <span class="receipt-value">Nom: {{ $purchase->farmer->lastname }}</span>
                    <span class="receipt-value">Prénoms: {{ $purchase->farmer->firstname }}</span>
                </div>
            </div>

            <div class="receipt-section">

                <div class="receipt-row">
                    <span class="receipt-label">Montant à régler: </span>
                    <span class="receipt-value amount">{{ $montantRegler }} FCFA</span>
                </div>
                <div class="receipt-row">
                    <span class="receipt-label">Poids Total</span>
                    <span class="receipt-value">{{ $poidsTotal }} Kg</span>
                </div>
                <div class="receipt-row">
                    <span class="receipt-label">Poids Net: </span>
                    <span class="receipt-value">{{ $poidsNet }} Kg</span>
                </div>
                <div class="receipt-row">
                    <span class="receipt-label">Tare: </span>
                    <span class="receipt-value">1.00 Kg</span>
                </div>
            </div>

            <div class="receipt-section">
                <h2 class="receipt-section-title">Scellés</h2>
                <div class="seals-list">
                    @foreach($purchase->purchaseItems as $item)
                    <div class="seal-item">{{ $item->code }} ({{ number_format($item->weight,2) }} kg)</div>
                    @endforeach
                </div>
            </div>
        </div>


    </div>
</body>
</html>
