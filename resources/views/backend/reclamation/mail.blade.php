<body>
    <div style="
            background: #f4f4f9;
            width: 100%;
            padding: 30px 0;
            font-family: Arial, sans-serif;
            color: #333;">
        <div style="
            max-width: 600px;
            margin: auto;
            background: #fff;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);">
            
            <!-- Logo Section -->
            <div style="text-align: center; margin-bottom: 20px;">
                <img src="{{ asset('assets/images/embleme_civ.png') }}" alt="Logo" style="width: 80px;">
                <h1 style="color: #1d2939; margin: 10px 0;">SETBC</h1>
            </div>
            
            <!-- Email Content -->
            <div style="line-height: 1.6; font-size: 16px;">
                <p style="margin-bottom: 20px;">
                    Bonjour,<br><br>
                    M. <strong>{{ $data['fullname'] }}</strong> a émis une réclamation. Vous trouverez ci-dessous les détails de cette demande :
                </p>

                <p>
                <p>
                    <strong>Informations du démandeur :</strong><br><br>
                    
                    - <strong>Coopérative :</strong> {{ $data['cooperative'] }}<br>
                    - <strong>Matricule Coopérative :</strong> {{ $data['matriculeCoop'] }}<br>
                    - <strong>Departement :</strong> {{ $data['departement'] }}<br>
                    - <strong>Délégation régionale :</strong> {{ $data['delegationRegional'] }}<br>
                    - <strong>Nom :</strong> {{ $data['fullname'] }}<br>
                    - <strong>Contact :</strong> {{ $data['contact'] }}<br>
                    - <strong>Email :</strong> {{ $data['email'] }} <br>
                </p>
                </p>
                
                <!-- Transaction Details -->
                <p>
                    <strong>Informations sur la transaction :</strong><br><br>

                    - <strong>Référence transaction :</strong> {{ $data['reference'] }}<br>
                    - <strong>Date de la transaction :</strong> {{ $data['dateTransaction'] }}<br>
                    - <strong>Produit :</strong> {{ $data['produit'] }} <br>
                    - <strong>Poids :</strong> {{ $data['poids'] }} kg<br>
                    - <strong>Mode d'achat :</strong> {{ $data['modeAchat'] }} <br>
                    - <strong>Type d'achat :</strong> {{ $data['typeAchat'] }} <br>
                </p>
                <p>
                    <strong>Informations du producteur :</strong><br><br>

                    - <strong>Matricule :</strong> {{ $data['matriculeProducteur'] }}<br>
                    - <strong>Producteur :</strong> {{ $data['producteur'] }}<br>
                    - <strong>Contact :</strong> {{ $data['contactProducteur'] }}<br>
                </p>
                <p>
                    <strong>Informations du délégué :</strong><br><br>

                    - <strong>Matricule :</strong> {{ $data['matriculeDelegue'] }}<br>
                    - <strong>Délégué ayant effectué l'achat :</strong> {{ $data['delegue'] }}<br>
                    - <strong>Contact </strong>: {{ $data['contactDelegue'] }}
                </p>
                
                <!-- Additional Description -->
                <p style="margin-top: 20px;">
                    - <strong>Type de réclamation :</strong> {{ $data['objet'] }}<br><br>
                    - <strong>Description :</strong>{{ $data['description'] }}
                </p>
                
                <p style="margin-top: 30px;">Cordialement,</p>
            </div>
        </div>

        <!-- Footer Section -->
        <div style="text-align: center; margin-top: 20px; font-size: 14px; color: #999;">
            © <a href="https://setbc.ci/" style="color: #1d2939; text-decoration: none;">setbc.ci</a> | Tous droits réservés.
        </div>
    </div>
</body>
