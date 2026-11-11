<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }} - Réinitialisation</title>

    <link rel="shortcut icon" type="image/png" href="{{ asset('assets/images/favicon.png') }}" alt="banner" />

    <!-- Fonts -->
    <link href="https://fonts.googleapis.com/css?family=Nunito:200,600" rel="stylesheet">

    <link href="{{ asset('css/app.css') }}" rel="stylesheet">
    <link href="{{ asset('css/custom.css') }}" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.3.0/css/all.min.css" integrity="sha512-SzlrxWUlpfuzQ+pcUCosxcglQRNAq/DZjVsC0lE40xsADsfeQoEypE+enwcOiGjk/bSuGGKHEyjSoQ1zVisanQ==" crossorigin="anonymous" referrerpolicy="no-referrer" />
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap-5.1.3/css/bootstrap.min.css') }}">
    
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
          font-size: 17px;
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
    	margin-top:50px
    }
    .btn-eyes{
        width: 58px;
        height: 57px;
        right: 5%;
        text-align: center;
        background:#768801;
        border-radius: 0px 5px 5px 0px;
        color:#fff;
    }
    .full{
        height: 57px;
        padding: 17px;
        width: 58px;
    }
    
</style>
<body>
<div id="app" class="">
    <div class=" row">
        
        <div class="col-md-8" >
			<div style="box-shadow: 0px 0px 35px #00000029;padding-left: 70px;">
				<img src="{{ asset('assets/images/banner-ham.png') }}" alt="banner"-ham" style="width:55%;padding:10px;" >
			</div>
			<img src="{{ asset('assets/images/Cacao.png') }}" alt="banner" alt="cacao" style="width:100%" >
        </div>
        <div class="col-md-4">

		    <div class="justify-center flex">
                <img src="{{ asset('assets/images/banner-hm-3.png') }}" alt="banner" style="width:45%; transform: scaleX(1.5);" >
            </div>

           

            <div class="w-full  flex-col justify-center align-items-start min-h-screen px-24 pd-top" style="min-height: 60vh;">
            <div class="text-center mt-3">
                <a href="{{ route('backend.auth.logout') }}" class="btn-primary font-bold" style="text-decoration:none;">Se connecter</a>
            </div>
                <form method="post" action="{{ route('backend.changePassword') }}" class="pt-6 pb-8 m-2 ">
                    @csrf
                    <h4 class="font-bold title">Modifier son mot de passe </h4>
                    {{-- Prévenir AVANT la validation : le mot de passe donné par le
                         support cessera de fonctionner. Sans cette phrase, l'utilisateur
                         croyait que son mot de passe « avait été cassé » à la 2e connexion. --}}
                    <p class="text-sm" style="margin-bottom: 0.75rem;">
                        Après validation, seul le <strong>nouveau</strong> mot de passe fonctionnera,
                        sur le site comme sur l'application mobile. Notez-le avant de continuer.
                    </p>
                        <div style="display:flex">
                            <input class="form-control"
                            id="oldPassword"  name="oldPassword" value="{{ old('oldPassword') }}" placeholder="Mot de passe actuel" type="password">
                            <div class="btn-eyes">
                                    <button type="button" class="showOldPassword full"><i class="fa fa-eye"></i></button>
                                    <button type="button" class="hideOldPassword full hidden"><i class="fa fa-eye-slash"></i></button>
                            </div>
                        </div>  
                        @if($errors->has('oldPassword'))
                            <p class="text-red-500 text-sm">{{ $errors->first('oldPassword') }}</p>
                        @endif

                        <div style="display:flex">
                            <input class="form-control"
                            id="password" name="password" type="password" value="{{ old('password') }}" placeholder="Nouveau mot de passe">
                            <div class="btn-eyes">
                                    <button type="button" class="show full"><i class="fa fa-eye"></i></button>
                                    <button type="button" class="hide full hidden"><i class="fa fa-eye-slash"></i></button>
                            </div>
                        </div>

                       
                        @if($errors->has('password'))
                            <p class="text-red-500 text-sm">{{ $errors->first('password') }}</p>
                        @endif
                        <div style="display:flex">
                        <input class="form-control"
                            id="passwordConfirm" type="password" name="password_confirmation"  value="{{ old('password_confirmation') }}" placeholder="Confirmer le mot de passe">
                            <div class="btn-eyes">
                                    <button type="button" class="showPasswordConfirm full"><i class="fa fa-eye"></i></button>
                                    <button type="button" class="hidePasswordConfirm full hidden"><i class="fa fa-eye-slash"></i></button>
                            </div>
                        </div>
						
                        @if($errors->has('password_confirmation'))
                            <p class="text-red-500 text-sm">{{ $errors->first('password_confirmation') }}</p>
                        @endif
                    <div class="flex items-center justify-between" style="width:100%">
                        <button class="btn-primary focus:outline-none" type="submit">Valider</button>
                    </div>
                   
                </form>
            </div>
        </div>
    </div>
</div>
<script src="{{ asset('js/app.js') }}"></script>

<script src="https://code.jquery.com/jquery-3.6.3.js" integrity="sha256-nQLuAZGRRcILA+6dMBOvcRh5Pe310sBpanc6+QBmyVM=" crossorigin="anonymous"></script>
<script>


	$('.showOldPassword').on('click',()=> {
        $('.showOldPassword').addClass('hidden');
        $('.hideOldPassword').removeClass('hidden');
        $('#oldPassword').attr('type','text');
    });

    $('.hideOldPassword').on('click',() => {
        $('.hideOldPassword').addClass('hidden');
        $('.showOldPassword').removeClass('hidden');
        $('#oldPassword').attr('type','password');
    });

    $('.show').on('click',()=> {
        $('.show').addClass('hidden');
        $('.hide').removeClass('hidden');
        $('#password').attr('type','text');
    });

    $('.hide').on('click',() => {
        $('.hide').addClass('hidden');
        $('.show').removeClass('hidden');
        $('#password').attr('type','password');
    });

    $('.showPasswordConfirm').on('click',()=> {
        $('.showPasswordConfirm').addClass('hidden');
        $('.hidePasswordConfirm').removeClass('hidden');
        $('#passwordConfirm').attr('type','text');
    });

    $('.hidePasswordConfirm').on('click',() => {
        $('.hidePasswordConfirm').addClass('hidden');
        $('.showPasswordConfirm').removeClass('hidden');
        $('#passwordConfirm').attr('type','password');
    });

</script>

</body>
</html>
