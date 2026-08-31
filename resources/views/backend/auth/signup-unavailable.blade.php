<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }} - Inscription au Système National de Traçabilité</title>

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
	/* Bandeau d'en-tête, repris de la page de connexion pour garder la même
	   identité : armoiries + intitulé, sur toute la largeur puisque la photo
	   qui occupait la colonne de gauche a été retirée. */
	.entete {
		box-shadow: 0px 0px 35px #00000029;
		display: flex;
		align-items: center;
		padding-left: 70px;
		padding-right: 16px;
	}

	.entete img {
		width: 90px;
		padding: 10px;
	}

	.entete span {
		font-size: 35px;
		font-weight: 800;
		color: #768801;
		margin-left: 10px;
		font-family: 'Poppins', sans-serif;
		/* Sans min-width, un élément flex refuse de descendre sous la largeur
		   de son texte : l'intitulé sur une seule ligne élargissait alors toute
		   la page sur mobile, et le contenu débordait vers la droite. */
		min-width: 0;
		overflow-wrap: break-word;
	}

	.contenu {
		max-width: 760px;
		margin: 0 auto;
		padding: 48px 24px 64px;
		text-align: center;
	}

	.logo-conseil {
		width: 320px;
		max-width: 80%;
		margin-bottom: 32px;
	}

	.title {
		color: #768801;
		font-size: 32px;
		font-weight: 700;
		line-height: 1.3;
		margin-bottom: 32px;
	}

	.notice {
		font-size: 19px;
		line-height: 1.65;
		color: #060606;
		margin-bottom: 20px;
	}

	.notice strong {
		color: #768801;
	}

	/* Le texte est centré par flex plutôt que par une line-height égale à la
	   hauteur : sur un <a>, la line-height se conjugue au padding hérité de
	   Bootstrap et décale le libellé vers le haut. */
	.btn-primary {
		display: inline-flex;
		align-items: center;
		justify-content: center;
		min-width: 233px;
		min-height: 54px;
		padding: 12px 28px;
		margin-top: 20px;
		background: #768801;
		border: none;
		font-size: 20px;
		line-height: 1.2;
		color: #fff;
		text-decoration: none;
	}

	.btn-primary:hover,
	.btn-primary:focus {
		background: #454f07;
		color: #fff;
		text-decoration: none;
	}

	@media only screen and (max-width: 600px) {

		.entete {
			padding-left: 16px;
		}

		.entete img {
			width: 56px;
		}

		.entete span {
			font-size: 17px;
			line-height: 1.25;
		}

		.title {
			font-size: 24px;
		}

		.notice {
			font-size: 17px;
		}
	}
</style>
<body>
<div id="app">

    <div class="entete">
        <img src="{{ asset('assets/images/amoiries.png') }}" alt="Armoiries de la Côte d'Ivoire">
        <span class="uppercase">Système national de traçabilité</span>
    </div>

    <div class="contenu">
        <img class="logo-conseil" src="{{ asset('assets/images/banner-hm-3.png') }}" alt="Le Conseil du Café-Cacao">

        <h1 class="title">Inscription au Système National de Traçabilité</h1>

        <p class="notice">
            Le formulaire d’inscription au <strong>Système National de Traçabilité (SNT)</strong>
            est indisponible.
        </p>

        <p class="notice">
            Pour créer votre compte sur la plateforme SNT, veuillez finaliser votre demande
            d’agrément auprès du <strong>Conseil du Café-Cacao</strong>.
        </p>

        <p class="notice">
            Pour toute information complémentaire, nous vous invitons à contacter la
            <strong>Délégation régionale du Conseil du Café-Cacao</strong>.
        </p>

        <a class="btn-primary" href="{{ route('backend.auth.showLoginForm') }}">Retour à la connexion</a>
    </div>

</div>
<script src="{{ asset('js/app.js').'?asset_version='.config('app.asset_version') }}"></script>
</body>
</html>
