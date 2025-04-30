<body>
    <div style="
            background: #1d2939;width: 100%;
            height: 500px;
            padding-top: 100px;"  class="d-flex align-items-center justify-content-center bg-br-primary ht-100v">

        <div  style="
            width: 400px;
            margin: auto;
            background: #fff;
            padding: 30px;
            border-radius: 5px;" class="bg-white rounded login-wrapper wd-300 wd-xs-400 pd-25 pd-xs-40 shadow-base">
            <div  class="signin-logo tx-center tx-28 tx-bold tx-inverse"><span class="tx-normal"><img style="width:100px;
    		position: relative;
    		top: 18px;" src="{{asset('assets/images/embleme_civ.png')}}" alt=""></span> </div>
            <div class="tx-centers mg-b-60">
				<span id="logo" style="font-size: 22px;color:#1d2939" ><b>SETBC</b></span> <span class="tx-normal"></span>
                <br>
                <p>
                    Bonjour <b style="color: #1d2939;">{{$user->lastname.' '.$user->firstname}}</b> <br>
                    Nous avons le plaisir de vous informer que votre compte sur la plateforme de Traçabilité du Conseil du Café-Cacao a été créé avec succès. <br><br>
                    Vous pouvez vous connecter en utilisant les informations suivantes : <br>
                    <ul>
                        <li>Identifiant (login) : {{$user->username}} </li>
                        <li>Mot de passe : {{$password}} </li>
                        <li>URL d’accès : <a href="http://www.setbc.ci" target="_blank">Lien du site SETBC</a> </li>
                    </ul>

                    <br><br>

                    @if(isset($phone_pca))

                        Pour effectuer vos rechargements en points de vente PUSH, veuillez utiliser le numéro suivant: <b>{{$phone_pca}}</b>. <br><br>
                        Cordialement,

                    @endif
                    <br><br>
                    L'équipe support Traçabilité

                </p>

            </div><br>
            <a href="https://setbc.ci/" class="btn btn-info btn-block" style="color: #fff;
            background: #678635;
            padding: 10px;
            border-radius: 5px;
            text-decoration: none;"
            rel="noopener"
            >Aller au site</a>
        </div><!-- login-wrapper --><br>
        <div style="text-align: center; color:#fff;">© <a style="color:#fff;text-decoration:none" href="https://setbc.ci/" rel="noopener"> >setbc.ci</a></div>
    </div><!-- d-flex -->

</body>
