<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }} - Inscription indisponible</title>

    <link rel="shortcut icon" type="image/png" href="{{ asset('assets/images/favicon.png') }}" alt="banner" />

    <!-- Fonts -->
    <link href="https://fonts.googleapis.com/css?family=Nunito:200,600" rel="stylesheet">

    <link href="{{ asset('css/app.css').'?asset_version='.config('app.asset_version') }}" rel="stylesheet">
    <link href="{{ asset('css/custom.css').'?asset_version='.config('app.asset_version') }}" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.3.0/css/all.min.css" integrity="sha512-SzlrxWUlpfuzQ+pcUCosxcglQRNAq/DZjVsC0lE40xsADsfeQoEypE+enwcOiGjk/bSuGGKHEyjSoQ1zVisanQ==" crossorigin="anonymous" referrerpolicy="no-referrer" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" integrity="sha384-1BmE4kWBq78iYhFldvKuhfTAU6auU8tT94WrHftjDbrCEXSU1oBoqyl2QvZ6jIW3" crossorigin="anonymous">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;700;800&display=swap" rel="stylesheet">

</head>
<style>
	.title {
    	text-align: center!important;
    	color: #768801 !important;
    	font-size: 41px;
		padding-bottom: 28px;
		width: 100%;
	}

	.notice {
		font-size: 20px;
		line-height: 1.6;
		color: #060606;
		text-align: center;
	}

	.notice strong {
		color: #768801;
	}

	.btn-primary{
    	background: #768801;
    	width: 233px;
    	font-size: 20px;
    	height: 54px;
	    margin: auto;
		border: none;
		display: block;
		line-height: 54px;
		text-align: center;
		color: #fff;
		text-decoration: none;
	}

	.btn-primary:hover{
    	background: #454f07;
		color: #fff;
		text-decoration: none;
	}

	@media only screen and (max-width: 600px) {

		.px-24 {
			padding-left: 2rem;
			padding-right: 2rem;
		}

		.title {
			font-size: 30px;
		}

		.notice {
			font-size: 17px;
		}
	}
</style>
<body>
<div id="app" class="">
    <div class=" row">

        <div class="col-md-8" >
			<div style="box-shadow: 0px 0px 35px #00000029; display: flex; align-items: center; padding-left: 70px;">
                <img src="{{ asset('assets/images/amoiries.png') }}" alt="banner" style="width:12%; padding:10px;">
                <span style="font-size: 35px; font-weight: 800; color: #768801; margin-left: 10px; font-family: 'Poppins', sans-serif;" class="uppercase">
                    Système national de traçabilité
                </span>
            </div>
			<img src="{{ asset('assets/images/Cacao.png') }}" alt="banner" alt="cacao" style="width:100%" >
        </div>
        <div class="col-md-4">
            <div class="flex justify-center">
                <img src="{{ asset('assets/images/banner-hm-3.png') }}" alt="banner" style="width:45%; transform: scaleX(1.5);" >
            </div>

            <div class="flex-col justify-center w-full min-h-screen px-24 align-items-start pd-top" style="min-height: 80vh;">
                <div class="pt-6 pb-8 m-2">
                    <h1 class="font-bold title">Inscription indisponible</h1>

                    <p class="notice">
                        Le formulaire d'inscription n'est plus disponible.
                    </p>

                    <p class="notice">
                        Les nouvelles coopératives sont désormais intégrées au
                        <strong>Système National de Traçabilité</strong> directement depuis le
                        <strong>SIDORE</strong>.
                    </p>

                    <p class="notice" style="margin-bottom: 32px;">
                        Veuillez contacter la <strong>Délégation Régionale du Conseil du Café-Cacao</strong>
                        dont vous dépendez.
                    </p>

                    <a class="btn-primary focus:outline-none" href="{{ route('backend.auth.showLoginForm') }}">Retour à la connexion</a>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="{{ asset('js/app.js').'?asset_version='.config('app.asset_version') }}"></script>
</body>
</html>
