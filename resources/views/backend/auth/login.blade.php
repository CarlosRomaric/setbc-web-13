<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }} - Connexion</title>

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
    	text-transform: capitalize;
    	font-size: 41px;
	    padding-bottom: 28px;
		width: 100%;
	}

	.form-control {
        margin-bottom: 24px;
    	box-shadow: 0 0 6px #00000029;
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
                <img src="{{ asset('assets/images/banner-hm-3.png') }}" alt="banner"" style="width:45%; transform: scaleX(1.5);" >
            </div>


            <div class="flex-col justify-center w-full min-h-screen px-24 align-items-start pd-top" style="min-height: 80vh;">
                @if(session()->has('message') && session()->get('status'))
                    <div class="{{ session()->get('status') === 'error' ? 'bg-red-400 border border-red-400 text-white px-4 py-3 my-2 rounded relative max-w-3xl' : 'bg-green-400 border border-green-400 text-white px-4 py-3 my-2 rounded relative max-w-3xl' }}" role="alert" >
                        <span class="block sm:inline">{{ session()->get('message') }}</span>
{{--                        <span class="absolute top-0 bottom-0 right-0 px-4 py-3">--}}
{{--                            <svg class="w-6 h-6 text-gray-600 fill-current" role="button" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">--}}
{{--                                <title>Close</title>--}}
{{--                                <path d="M14.348 14.849a1.2 1.2 0 0 1-1.697 0L10 11.819l-2.651 3.029a1.2 1.2 0 1 1-1.697-1.697l2.758-3.15-2.759-3.152a1.2 1.2 0 1 1 1.697-1.697L10 8.183l2.651-3.031a1.2 1.2 0 1 1 1.697 1.697l-2.758 3.152 2.758 3.15a1.2 1.2 0 0 1 0 1.698z" />--}}
{{--                            </svg>--}}
{{--                        </span>--}}
                    </div>
                @endif
                @if($errors->has('throttle'))
                    <div class="relative max-w-3xl px-4 py-3 my-2 text-white bg-red-400 border border-red-400 rounded" role="alert">
                        <span class="block sm:inline">{!! $errors->first('throttle') !!}</span>
                    </div>
                @endif
                <form method="post" action="{{ route('backend.auth.login') }}" class="pt-6 pb-8 m-2 ">
                    @csrf
                    <h1 class="font-bold title">Connexion</h1>
                        <input class="form-control"
                               id="login" name="login" value="{{ old('login') }}" placeholder="Identifiant">
                        @if($errors->has('login'))
                            <p class="text-sm text-red-500">{!! $errors->first('login') !!}</p>
                        @endif
                        <div style="display:flex">
                            <input  class="form-control"
                               id="password" name="password" type="password" id="password" placeholder="Mot de passe">
                               <div class="btn-eyes">
                                    <button type="button" class="show full"><i class="fa fa-eye"></i></button>
                                    <button type="button" class="hidden hide full"><i class="fa fa-eye-slash"></i></button>
                                </div>
                        </div>
                        @if($errors->has('password'))
                            <p class="text-sm text-red-500">{!! $errors->first('password') !!}</p>
                        @endif
                    <div class="flex items-center justify-between" style="width:100%">
                        <button class="btn-primary focus:outline-none" type="submit">Se connecter</button>
                    </div>
                   	<p style="text-align: center;margin-top: 10px;font-size: 19px;font-weight: 400;color: #060606;"><a style="color:#070707" href="{{ route('backend.auth.showForgetForm') }}"  >Mot de passe oublié</a></p>
                </form>
            </div>
        </div>
    </div>
</div>
<script src="{{ asset('js/app.js').'?asset_version='.config('app.asset_version') }}"></script>
<script src="https://code.jquery.com/jquery-3.6.3.js" integrity="sha256-nQLuAZGRRcILA+6dMBOvcRh5Pe310sBpanc6+QBmyVM=" crossorigin="anonymous"></script>
<script>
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
</script>
</body>
</html>
