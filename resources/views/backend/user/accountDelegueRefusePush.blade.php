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
                    Bonjour</b> <br>
                    la demande de création du délégué<br><br>
					Nom <b>{{$data['lastname']}} {{$data['firstname']}}</b><br>
					Numero Telephone <b>{{$data['phone']}}</b>
                    <br>la cause de ce refus est : {{ $data['raison'] }}
                    <br> a été réfusé par le ccc contacter le service client pour plus d'information
                </p>
            </div><br>
            <a href="https://setbc.ci/" class="btn btn-info btn-block" style="color: #fff;
            background: #678635;
            padding: 10px;
            border-radius: 5px;
            text-decoration: none;">Aller au site</a>
        </div><!-- login-wrapper --><br>
        <div style="text-align: center; color:#fff;">© <a style="color:#fff;text-decoration:none" href="https://setbc.ci/" >setbc.ci</a></div>
    </div><!-- d-flex -->

</body>