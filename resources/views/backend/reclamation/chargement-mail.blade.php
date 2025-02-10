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
                    
                    - <strong>Nom :</strong> {{ $data['fullname'] }}<br>
                    - <strong>Contact :</strong> {{ $data['contact'] }}<br>
                    - <strong>Email :</strong> {{ $data['email'] }} <br>
                </p>
                </p>
                
              
                <p>
                    <strong>Informations du chargement :</strong><br><br>

                    - <strong>Référence du chargement :</strong> {{ $data['referenceChargement'] }}<br>
                    - <strong>Quantité demandé :</strong> {{ $data['poids'] }} kg<br>
                    - <strong>Statut :</strong> {{ $data['statut'] }}<br>
                    - <strong>Produit :</strong> {{ $data['produit'] }}<br>
                    - <strong>Magasin :</strong> {{ $data['storage'] }}<br>
                    - <strong>Matricule Coopérative :</strong> {{ $data['matriculeCooperative'] }}<br>
                    - <strong>cooperative :</strong> {{ $data['cooperative'] }}<br>
                   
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
