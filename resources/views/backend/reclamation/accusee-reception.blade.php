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
            <div class="tx-centers mg-b-60">
                <span id="logo" style="font-size: 22px;color:#1d2939"><b>SETBC</b></span> <span
                    class="tx-normal"></span>
                <br>
                <p>
                    Objet : Accusé de Réception de <br>
                    Bonjour, {{$data['fullname']}},
                </p>
                <p>
                    Nous accusons réception de votre réclamation en date du
                    {{ \Carbon\Carbon::now()->format('d/m/Y H:i:s') }}.
                </p>
                @if(isset($data['canal']) && $data['canal'] === 'BO Reclamation')
                <p>
                    <strong>Coopérative :</strong> {{ $data['cooperative'] }}<br>
                    <strong>Matricule :</strong> {{ $data['matriculeCoop'] }}<br>
                    <strong>Département :</strong> {{ $data['departement'] }}<br>
                    <strong>Délégation :</strong> {{ $data['delegation'] }}<br>
                </p>
                @if(!empty($data['motif']))
                <p><strong>Motif :</strong> {{ $data['motif'] }}</p>
                @endif
                @endif
                <p>
                    Nos équipes l'examinent, et nous vous tiendrons informés de son traitement.
                </p>
                <p>
                    Pour toute question, merci de nous contacter à : setbc@push-ci.com<br>
                    Cordialement,
                </p>
                <p>
                    Le Support Traçabilité.
                </p>
            </div><br>
        </div><!-- login-wrapper --><br>
        <div style="text-align: center; color:#fff;">© <a style="color:#fff;text-decoration:none"
                href="https://setbc.ci/">setbc.ci</a></div>
    </div><!-- d-flex -->
</body>