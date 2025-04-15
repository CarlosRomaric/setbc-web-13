<!DOCTYPE html>
<html lang="fr" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }} - Réinitialisation</title>

    <link rel="shortcut icon" type="image/png" href="{{ asset('assets/images/favicon.png') }}" alt="banner" />

    <!-- Fonts -->
    <link href="https://fonts.googleapis.com/css?family=Nunito:200,600" rel="stylesheet">

    <link href="{{ asset('css/app.css') }}" rel="stylesheet">
    <link href="{{ asset('css/custom.css') }}" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" integrity="sha384-1BmE4kWBq78iYhFldvKuhfTAU6auU8tT94WrHftjDbrCEXSU1oBoqyl2QvZ6jIW3" crossorigin="anonymous">

</head>
<style>
	.title{
    	text-align: center!important;
    	color: #768801 !important;
    	text-transform: none;
    	font-size: 30px;
	    padding-bottom: 28px;
		width: 100%;
	}
	.form-control{
        margin-bottom: 24px;
    	box-shadow: 0px 0px 6px #00000029;
    	height: 57px;
    	border-bottom: 3px solid #778801;
        font-size:20px;
    }
	::placeholder {
  		color: #768801 !important;
	}

	.btn-primary{
    	background: #768801;
    	width: 233px;
    	font-size: 20px;
    	height: 54px;
	    margin: auto;
	}

	.btn-primary:hover{
    	background: #454f07;
    	width: 233px;
    	font-size: 20px;
    	height: 54px;
	    margin: auto;
	}


        .expired-container {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f5f5f5;
            text-align: center;
        }

        .expired-box {
            background: white;
            padding: 50px;
            border-radius: 10px;
            box-shadow: 0px 0px 20px #ccc;
        }

        .expired-title {
            color: #768801;
            font-size: 32px;
            margin-bottom: 20px;
        }

        .expired-text {
            font-size: 18px;
            color: #333;
        }

	@media only screen and (max-width: 600px) {

		.px-24 {
    		padding-left: 2rem;
    		padding-right: 2rem;
		}
		.pd-top{
    		margin-top:10px  !important;
    	}
	}

	.pd-top{
    	margin-top:150px
    }

</style>
<body>
<div id="app" class="">
    <div class=" row">

        <div class="col-md-8" >
			<div style="box-shadow: 0px 0px 35px #00000029;padding-left: 70px;">
				<img src="{{ asset('assets/images/banner-ham.png') }}" alt="banner" style="width:55%;padding:10px;" >
			</div>
			<img src="{{ asset('assets/images/Cacao.png') }}" alt="banner" style="width:100%" >
        </div>
        <div class="col-md-4">
			<img src="{{ asset('assets/images/banner-hm-2.png') }}" alt="banner" style="width:100%" >

            <div class="flex-col justify-center w-full min-h-screen px-24 align-items-start pd-top" style="min-height: 85vh;">
                <div class="expired-container">
                    <div class="expired-box">
                        <h1 class="expired-title">Lien expiré ⏳</h1>
                        <p class="expired-text">
                            Le lien de réinitialisation de mot de passe a expiré.<br>
                            Veuillez effectuer une nouvelle demande de reinitialisation de mot de passe.
                        </p>
                    </div>
                </div>

            </div>
        </div>
    </div>
</div>
<script src="{{ asset('js/app.js') }}"></script>
</body>
</html>
