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
            border-radius: 5px;" class="login-wrapper wd-300 wd-xs-400 pd-25 pd-xs-40 bg-white rounded shadow-base">
            <div  class="signin-logo tx-center tx-28 tx-bold tx-inverse"><span class="tx-normal"><img style="width:100px;
    		position: relative;
    		top: 18px;" src="{{asset('assets/images/embleme_civ.png')}}" alt=""></span> </div>
            <div class="tx-centers mg-b-60">
				<span id="logo" style="font-size: 22px;color:#1d2939" ><b>SETBC</b></span> <span class="tx-normal"></span>
                <br>
                <p>
                    {{ date('d/m/Y')}}
                    </br></br>
                    Bonjour,<br><br>
                    prière nous recharger le montant de: {{$data['amount']}} FCFA sur notre compte Push. <br>
                    Vous trouverez la preuve de versement en pièce jointe. <br><br>
                   
                    Nom de la coopérative: {{$data['agribusiness_name']}} <br/>
                  
                    @if(isset($data['delegation'] )) Délégation régionale:   {{ $data['delegation'] }} <br> @endif
                    @if(isset($data['locality'])) Ville / Localité : {{ $data['locality'] }} @endif
                   
                    
                </p>
            </div><br>
        </div><!-- login-wrapper --><br>
        <div style="text-align: center; color:#fff;">© <a style="color:#fff;text-decoration:none" href="https://setbc.ci/" >setbc.ci</a></div>
    </div><!-- d-flex -->

</body>