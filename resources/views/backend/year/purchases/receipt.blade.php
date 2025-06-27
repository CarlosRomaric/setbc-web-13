<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Reçu - Conseil du Café-Cacao</title>
    <style>
        @page {
            margin: 0;
            size: 58mm 250mm;
        }
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        body {
            font-family: 'Helvetica Neue', Arial, sans-serif;
            font-size: 8px; /* Réduit de 9px à 8px */
            line-height: 1.3; /* Réduit de 1.4 à 1.3 */
            padding: 2mm 3mm; /* Réduit le padding */
            margin: 0;
            color: #333;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        /* En-tête compact */
        .receipt-header {
            background: linear-gradient(to right, #678635, #8BA854);
            padding: 6px 8px; /* Réduit le padding */
            text-align: center;
            margin-bottom: 6px; /* Réduit la marge */
            border-radius: 3px;
        }
        .logo-title {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
        }
        .logo-title img {
            width: 22px; /* Réduit de 28px */
            height: 22px;
            filter: brightness(0) invert(1);
        }
        .logo-title h1 {
            font-size: 10px; /* Réduit de 12px */
            font-weight: 700;
            margin: 0;
            color: rgb(16, 15, 15) !important;
        }

        /* Styles des données ultra-compacts */
        .data-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 4px; /* Réduit de 6px */
        }
        .data-label {
            font-weight: 600;
            color: #555;
            width: 48%;
            font-size: 7.5px; /* Légèrement plus petit */
        }
        .data-value {
            font-weight: 500;
            text-align: right;
            width: 52%;
            color: #222;
            font-size: 7.5px;
        }

        /* Sections plus serrées */
        .receipt-section {
            margin-bottom: 6px; /* Réduit de 10px */
            padding-bottom: 4px; /* Réduit de 8px */
            border-bottom: 1px dashed #e0e0e0;
        }
        .section-title {
            font-size: 8px; /* Réduit de 10px */
            font-weight: 700;
            color: #678635;
            margin-bottom: 4px; /* Réduit de 6px */
            text-transform: uppercase;
        }

        /* Mise en valeur */
        .highlight {
            color: #e74c3c;
            font-weight: 700;
        }

        /* Scellés optimisés */
        .seals-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 3px; /* Réduit de 4px */
            margin-top: 4px; /* Réduit de 6px */
        }
        .seal-badge {
            background: #f8f9fa;
            padding: 2px 3px; /* Réduit de 4px */
            font-size: 7px; /* Réduit de 8px */
            border-left: 2px solid #678635; /* Réduit de 3px */
            border-radius: 2px;
            line-height: 1.2;
        }

        /* Pied de page minimal */
        .receipt-footer {
            font-size: 7px; /* Réduit de 8px */
            color: #888;
            text-align: center;
            padding: 4px 0 0; /* Réduit de 8px */
            margin-top: 6px; /* Réduit de 10px */
            border-top: 1px solid #eee;
        }

        /* Optimisation d'impression */
        @media print {
            body {
                padding: 1mm 2mm;
            }
        }
    </style>
</head>
<body>
    <!-- En-tête compact -->
    <div class="receipt-header">
        <div class="logo-title">
            <img src="data:image/png;base64,{{ $logo }}" alt="Logo">
            <h1>Le Conseil du Café-Cacao</h1>
        </div>
    </div>

    <!-- Corps du reçu ultra-optimisé -->
    <div>
        <!-- Section Transaction -->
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

        <!-- Section Produit -->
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

        <!-- Section Participants -->
        <div class="receipt-section">
            <div class="section-title">Participants</div>
            <div class="data-row">
                <span class="data-label">Délégué:</span>
                <span class="data-value">{{ $purchase->user->lastname }} {{ $purchase->user->firstname }}</span>
            </div>
            <div class="data-row">
                <span class="data-label">Matricule:</span>
                <span class="data-value">{{ $purchase->farmer->identifier }}</span>
            </div>
            <div class="data-row">
                <span class="data-label">Nom:</span>
                <span class="data-value">{{ $purchase->farmer->lastname }} {{ $purchase->farmer->firstname }}</span>
            </div>
            <div class="data-row">
                <span class="data-label">Prénoms:</span>
                <span class="data-value">{{ $purchase->farmer->firstname }}</span>
            </div>

        </div>

        <!-- Section Détails -->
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

        <!-- Section Scellés optimisée -->
        <div class="receipt-section" style="margin-bottom: 2px;">
            <div class="section-title">Scellés</div>
            <div class="seals-grid">
                @foreach($purchase->purchaseItems as $item)
                <div class="seal-badge">{{ $item->code }} ({{ number_format($item->weight,2) }} kg)</div>
                @endforeach
            </div>
        </div>
    </div>

    <!-- Pied de page compact -->
    <div class="receipt-footer">
        Reçu généré le {{ date('d/m/Y à H:i') }} | © CCC
    </div>
</body>
</html>
