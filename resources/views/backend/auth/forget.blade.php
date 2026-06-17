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
			{{-- <div style="box-shadow: 0px 0px 35px #00000029;padding-left: 70px;">
				<img src="{{ asset('assets/images/banner-ham.png') }}" alt="banner"-ham" style="width:55%;padding:10px;" >
			</div>
			<img src="{{ asset('assets/images/Cacao.png') }}" alt="banner" alt="cacao" style="width:100%" > --}}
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

                    </div>
                @endif
                <form method="post" action="{{ route('backend.auth.forget') }}" class="pt-6 pb-8 m-2 ">
                    @csrf
                    <h1 class="font-bold title">Mot de passe oublié</h1>
                        <input class="form-control"
                               id="login" name="email" value="{{ old('email') }}" placeholder="Email">
                        @if($errors->has('email'))
                            <p class="text-sm text-red-500">{{ $errors->first('email') }}</p>
                        @endif
                    <div class="flex items-center justify-between" style="width:100%">
                        <button class="btn-primary focus:outline-none" type="submit">Réinitialiser</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<script src="{{ asset('js/app.js') }}"></script>
</body>
</html>
