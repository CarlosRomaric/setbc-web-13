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
				<span id="logo" style="font-size: 22px;color:#1d2939" ><b>SETBC</b></span> <span class="tx-normal"></span>
                <br>
                <p>
                    
                    Bonjour, {{$data['fullname']}}, 
                </p>
                <p>
                    Nous vous informons que votre réclamation {{ $data['reference'] }} a été traitée et résolue.
                </p>
                <p>
                    Résumé de l’intervention : <br>
                    {{ $data['comment'] }}
                </p>
                <p>
                    Nous espérons que cette solution répond à votre attente. Si vous avez d’autres questions, n’hésitez pas à nous contacter.<br>
                    Merci de votre confiance. <br>
                    Cordialement,
                </p>
            </div><br>
        </div><!-- login-wrapper --><br>
        <div style="text-align: center; color:#fff;">© <a style="color:#fff;text-decoration:none" href="https://setbc.ci/" >setbc.ci</a></div>
    </div><!-- d-flex -->
</body>
