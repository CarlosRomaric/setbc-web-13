<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Reçu - Conseil du Café-Cacao</title>
    <style>
        @page {
            size: A4;
            margin: 20mm;
        }

        body {
            font-family: 'Helvetica Neue', Arial, sans-serif;
            font-size: 8px;
            line-height: 1.3;
            color: #333;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .receipt-container {
            max-width: 700px;
            margin: auto;
            padding: 10px;
        }

        .receipt-header {
            background: linear-gradient(to right, #678635, #8BA854);
            padding: 6px 8px;
            text-align: center;
            margin-bottom: 12px;
            border-radius: 3px;
        }

        .logo-title {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
        }

        .logo-title img {
            width: 22px;
            height: 22px;
            filter: brightness(0) invert(1);
        }

        .logo-title h1 {
            font-size: 10px;
            font-weight: 700;
            margin: 0;
            color: rgb(16, 15, 15) !important;
        }

        .section-title {
            font-size: 8px;
            font-weight: 700;
            color: #678635;
            margin-bottom: 4px;
            text-transform: uppercase;
        }

        .receipt-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-bottom: 10px;
        }

        .receipt-section {
            border-bottom: 1px dashed #e0e0e0;
            padding-bottom: 4px;
        }

        .data-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 4px;
        }

        .data-label {
            font-weight: 600;
            color: #555;
            width: 48%;
            font-size: 7.5px;
        }

        .data-value {
            font-weight: 500;
            text-align: right;
            width: 52%;
            color: #222;
            font-size: 7.5px;
        }

        .highlight {
            color: #e74c3c;
            font-weight: 700;
        }

        .seals-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(120px, 1fr));
            gap: 4px;
            margin-top: 4px;
        }

        .seal-badge {
            background: #f8f9fa;
            padding: 2px 3px;
            font-size: 7px;
            border-left: 2px solid #678635;
            border-radius: 2px;
            line-height: 1.2;
        }

        .receipt-footer {
            font-size: 7px;
            color: #888;
            text-align: center;
            padding-top: 6px;
            border-top: 1px solid #eee;
            margin-top: 12px;
        }


    </style>
</head>
<body>
    <div class="receipt-container">

    <!-- En-tête -->
    <div class="receipt-header">
        <div class="logo-title">
            <img src="data:image/png;base64,{{ $logo }}" alt="Logo">
            <h1>Le Conseil du Café-Cacao</h1>
        </div>
    </div>

    <!-- Ligne 1 : Transaction / Produit -->
    <div class="receipt-grid">
        <!-- Transaction -->
        <div class="receipt-section">
            <div class="section-title">Transaction</div>
            <div class="data-row">
                <span class="data-label">Type d'achat:</span>
                <span class="data-value">@if($purchase->origin=="ONLINE") EN LIGNE @else HORS LIGNE @endif</span>
            </div>
            <div class="data-row">
                <span class="data-label">Référence:</span>
                <span class="data-value">{{ $purchase->reference }}</span>
            </div>
            <div class="data-row">
                <span class="data-label">Date:</span>
                <span class="data-value">{{ date('d/m/Y H:i', strtotime($purchase->created_at)) }}</span>
            </div>
            @if(!empty($purchase->depotventes->toArray()))
                <div class="data-row">
                    <span class="data-label">Statut:</span>
                    <span class="data-value">DÉPÔT-VENTE</span>
                </div>
                <div class="data-row">
                    <?php $depotVente = $purchase->depotventes->first(); ?>
                    <span class="data-label">Échéance:</span>
                    <span class="data-value">{{ date('d/m/Y', strtotime($depotVente->due_date)) }}</span>
                </div>
            @else
                <div class="data-row">
                    <span class="data-label">Statut:</span>
                    <span class="data-value">{{ $purchase->status }}</span>
                </div>
                <div class="data-row">
                    <span class="data-label">Type de paiement:</span>
                    <span class="data-value">{{ $typePaiement }}</span>
                </div>
            @endif
        </div>

        <!-- Produit -->
        <div class="receipt-section">
            <div class="section-title">Produit</div>
            <div class="data-row">
                <span class="data-label">Type:</span>
                <span class="data-value">{{ $purchase->year->speculation->speculation_name }}</span>
            </div>
            <div class="data-row">
                <span class="data-label">Certification:</span>
                <span class="data-value">{{ $purchase->certifications }}</span>
            </div>
        </div>
    </div>

    <!-- Ligne 2 : Participants / Détails -->
    <div class="receipt-grid">
        <!-- Participants -->
        <div class="receipt-section">
            <div class="section-title">Participants</div>
            <div class="data-row">
                <span class="data-label">Délégué:</span>
                <span class="data-value">{{ $purchase->user->lastname }} {{ $purchase->user->firstname }}</span>
            </div>
            <div class="data-row">
                <span class="data-label">Nom du producteur:</span>
                <span class="data-value">{{ $purchase->farmer->lastname }}</span>
            </div>
            <div class="data-row">
                <span class="data-label">Prénoms du producteur:</span>
                <span class="data-value">{{ $purchase->farmer->firstname }}</span>
            </div>
            <div class="data-row">
                <span class="data-label">Matricule:</span>
                <span class="data-value">{{ $purchase->farmer->identifier }}</span>
            </div>
        </div>

        <!-- Détails -->
        <div class="receipt-section">
            <div class="section-title">Détails</div>
            <div class="data-row">
                <span class="data-label">Montant:</span>
                <span class="data-value highlight">{{ $montantRegler }} FCFA</span>
            </div>
            <div class="data-row">
                <span class="data-label">Poids total:</span>
                <span class="data-value">{{ $poidsTotal }} kg</span>
            </div>
            <div class="data-row">
                <span class="data-label">Poids net:</span>
                <span class="data-value">{{ $poidsNet }} kg</span>
            </div>
            <div class="data-row">
                <span class="data-label">Tare:</span>
                <span class="data-value">1.00 kg</span>
            </div>
        </div>
    </div>

    <!-- Ligne 3 : Scellés -->
    <div class="receipt-section">
        <div class="section-title">Scellés</div>
        <div class="seals-grid">
            @foreach($purchase->purchaseItems as $item)
            <div class="seal-badge">{{ $item->code }} ({{ number_format($item->weight,2) }} kg)</div>
            @endforeach
        </div>
    </div>

    <!-- Pied de page -->
    <div class="receipt-footer">
        Reçu généré le {{ date('d/m/Y à H:i') }} | © CCC
    </div>

</div>
</body>
</html>
