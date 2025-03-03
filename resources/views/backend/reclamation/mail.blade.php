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
                <p> - <strong>Informations Initiateur :</strong></p>
                <table>
                    <tr>
                        <td style="margin-left: 20px;"><strong>Coopérative :</strong> {{ $data['cooperative'] }}</td>
                        
                    </tr>
                    <tr>
                        <td style="margin-left: 20px;"><strong>Matricule Coopérative :</strong> {{ $data['matriculeCoop'] }}</td>
                        
                    </tr>
                    <tr>
                        <td style="margin-left: 20px;"><strong>Département :</strong> {{ $data['departement'] }}</td>
                        
                    </tr>
                    <tr>
                        <td style="margin-left: 20px;"><strong>Délégation régionale :</strong> {{ $data['delegationRegional'] }}</td>
                       
                    </tr>
                    <tr>
                        <td style="margin-left: 20px;"><strong>Nom :</strong> {{ $data['fullname'] }}</td>
                        
                    </tr>
                    <tr>
                        <td style="margin-left: 20px;"><strong>Contact :</strong> {{ $data['contact'] }}</td>
                        
                    </tr>
                    <tr>
                        <td style="margin-left: 20px;"><strong>Email :</strong> {{ $data['email'] }}</td>
                        
                    </tr>
                </table>

                <br>

                <p> - <strong>Informations sur la transaction :</strong></p>
                <table>
                    <tr>
                        <td style="margin-left: 20px;"><strong>Référence transaction :</strong> {{ $data['reference'] }}</td>
                       
                    </tr>
                    <tr>
                        <td style="margin-left: 20px;"><strong>Date de la transaction :</strong> {{ $data['dateTransaction'] }}</td>
                        
                    </tr>
                    <tr>
                        <td style="margin-left: 20px;"><strong>Produit :</strong> {{ $data['produit'] }} </td>
                       
                    </tr>
                    <tr>
                        <td style="margin-left: 20px;"><strong>Poids :</strong> {{ $data['poids'] }} kg </td>
                        
                    </tr>
                    <tr>
                        <td style="margin-left: 20px;"><strong>Mode d'achat :</strong> {{ $data['modeAchat'] }}</td>
                        
                    </tr>
                    <tr>
                        <td style="margin-left: 20px;"><strong>Type d'achat :</strong> {{ $data['typeAchat'] }}</td>
                        
                    </tr>
                </table>

                <br>

                <p> - <strong>Informations du producteur :</strong></p>
                <table>
                    <tr>
                        <td style="margin-left: 20px;"><strong>Matricule :</strong> {{ $data['matriculeProducteur'] }}</td>
                        
                    </tr>
                    <tr>
                        <td style="margin-left: 20px;"><strong>Producteur :</strong> {{ $data['producteur'] }}</td>
                       
                    </tr>
                    <tr>
                        <td style="margin-left: 20px;"><strong>Contact :</strong> {{ $data['contactProducteur'] }}</td>
                        
                    </tr>
                </table>

                <br>

                <p> - <strong>Informations du délégué :</strong></p>
                <table>
                    <tr>
                        <td style="margin-left: 20px;"><strong>Matricule :</strong> {{ $data['matriculeDelegue'] }}</td>
                        
                    </tr>
                    <tr>
                        <td style="margin-left: 20px;"><strong>Délégué :</strong> {{ $data['delegue'] }}</td>
                       
                    </tr>
                    <tr>
                        <td style="margin-left: 20px;"><strong>Contact :</strong> {{ $data['contactDelegue'] }}</td>
                       
                    </tr>
                </table>

                
                <!-- Additional Description -->
                <p style="margin-top: 20px;">
                    - <strong>Type de réclamation :</strong> {{ $data['objet'] }}<br><br>
                    <table>
                        <tr>
                            <td style="font-weight: bold; vertical-align: top; width:100px;">- Description :</td>
                            <td style="vertical-align: top;">{{ $data['description'] }}</td>
                        </tr>
                    </table>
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
