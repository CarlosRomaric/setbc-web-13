<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN"
        "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html lang="fr" xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta name="viewport" content="width=device-width"/>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8"/>
    <title>{{ $isDuplicate ? 'Rappel - Accès SETBC' : 'Identifiants de connexion SETBC' }}</title>
    <style type="text/css">
        /* -------------------------------------
            GLOBAL
            A very basic CSS reset
        ------------------------------------- */
        * {
            margin: 0;
            font-family: "Helvetica Neue", Helvetica, Arial, sans-serif;
            box-sizing: border-box;
            font-size: 14px;
        }
        img {
            max-width: 100%;
        }
        body {
            -webkit-font-smoothing: antialiased;
            -webkit-text-size-adjust: none;
            width: 100% !important;
            height: 100%;
            line-height: 1.6em;
        }
        /* Let's make sure all tables have defaults */
        table td {
            vertical-align: top;
        }
        /* -------------------------------------
            BODY & CONTAINER
        ------------------------------------- */
        body {
            background-color: #f6f6f6;
        }
        .body-wrap {
            background-color: #f6f6f6;
            width: 100%;
        }
        .container {
            display: block !important;
            max-width: 600px !important;
            margin: 0 auto !important;
            /* makes it centered */
            clear: both !important;
        }
        .content {
            max-width: 600px;
            margin: 0 auto;
            display: block;
            padding: 20px;
        }
        /* -------------------------------------
            MAIN CONTENT AREA
        ------------------------------------- */
        .main {
            background-color: #fff;
            border: 1px solid #e9e9e9;
            border-radius: 3px;
        }
        .content-wrap {
            padding: 20px;
        }
        .content-block {
            padding: 0 0 20px;
        }
        /* -------------------------------------
            HEADER
        ------------------------------------- */
        .header {
            background-color: #D2691E;
            padding: 20px;
            text-align: center;
            border-radius: 3px 3px 0 0;
        }
        .header h1 {
            color: #ffffff;
            font-size: 24px;
            margin: 0;
        }
        /* -------------------------------------
            CREDENTIALS BOX
        ------------------------------------- */
        .credentials-box {
            background-color: #FFF8DC;
            border: 2px solid #D2691E;
            border-radius: 5px;
            padding: 20px;
            margin: 20px 0;
        }
        .credentials-box h3 {
            color: #8B4513;
            margin-top: 0;
            margin-bottom: 15px;
            font-size: 18px;
        }
        .credential-item {
            margin: 10px 0;
            padding: 10px;
            background-color: #ffffff;
            border-radius: 3px;
        }
        .credential-label {
            font-weight: bold;
            color: #555;
            display: inline-block;
            width: 120px;
        }
        .credential-value {
            color: #8B4513;
            font-weight: bold;
            font-size: 16px;
        }
        /* -------------------------------------
            BUTTONS
        ------------------------------------- */
        .btn-primary {
            text-decoration: none !important;
            color: #FFFFFF !important;
            background-color: #D2691E !important;
            border: solid #D2691E;
            border-width: 10px 20px;
            line-height: 2em;
            font-weight: bold;
            text-align: center;
            cursor: pointer;
            display: inline-block;
            border-radius: 5px;
            text-transform: capitalize;
        }
        .btn-primary:hover {
            background-color: #B8571A !important;
            color: #FFFFFF !important;
            text-decoration: none !important;
        }
        .btn-primary:visited {
            color: #FFFFFF !important;
        }
        .btn-primary:active {
            color: #FFFFFF !important;
        }
        /* -------------------------------------
            WARNING BOX
        ------------------------------------- */
        .warning-box {
            background-color: #FFF3CD;
            border-left: 4px solid #FFA500;
            padding: 15px;
            margin: 20px 0;
            border-radius: 3px;
        }
        .warning-box p {
            margin: 5px 0;
        }
        /* -------------------------------------
            FOOTER
        ------------------------------------- */
        .footer {
            width: 100%;
            clear: both;
            color: #999;
            padding: 20px;
        }
        .footer p, .footer a, .footer td {
            color: #999;
            font-size: 12px;
        }
        /* -------------------------------------
            TYPOGRAPHY
        ------------------------------------- */
        h1, h2, h3 {
            font-family: "Helvetica Neue", Helvetica, Arial, "Lucida Grande", sans-serif;
            color: #000;
            margin: 40px 0 0;
            line-height: 1.2em;
            font-weight: 400;
        }
        h1 {
            font-size: 32px;
            font-weight: 500;
        }
        h2 {
            font-size: 24px;
        }
        h3 {
            font-size: 18px;
        }
        p, ul, ol {
            margin-bottom: 10px;
            font-weight: normal;
        }
        p li, ul li, ol li {
            margin-left: 5px;
            list-style-position: inside;
        }
        /* -------------------------------------
            RESPONSIVE AND MOBILE FRIENDLY STYLES
        ------------------------------------- */
        @media only screen and (max-width: 640px) {
            body {
                padding: 0 !important;
            }
            h1, h2, h3 {
                font-weight: 800 !important;
                margin: 20px 0 5px !important;
            }
            h1 {
                font-size: 22px !important;
            }
            h2 {
                font-size: 18px !important;
            }
            h3 {
                font-size: 16px !important;
            }
            .container {
                padding: 0 !important;
                width: 100% !important;
            }
            .content {
                padding: 0 !important;
            }
            .content-wrap {
                padding: 10px !important;
            }
        }
    </style>
</head>

<body itemscope itemtype="http://schema.org/EmailMessage">

<table class="body-wrap">
    <tr>
        <td></td>
        <td class="container" width="600">
            <div class="content">
                <table class="main" width="100%" cellpadding="0" cellspacing="0">
                    <tr>
                        <td class="header">
                            <h1>SETBC - Système d'enregistrement des transactions bord champ</h1>
                        </td>
                    </tr>
                    <tr>
                        <td class="content-wrap">
                            <table width="100%" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td class="content-block">
                                        <p>Bonjour <strong>{{ $prenom }} {{ $nom }}</strong>,</p>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="content-block">
                                        @if($isDuplicate)
                                            <p>Nous vous rappelons que vous disposez déjà d'un compte actif sur la plateforme SETBC pour la délégation <strong>{{ $delegation }}</strong>.</p>
                                            <p>Pour accéder à votre compte, veuillez utiliser vos identifiants existants.</p>
                                        @else
                                            <p>Votre compte utilisateur pour la délégation <strong>{{ $delegation }}</strong> a été créé avec succès sur la plateforme SETBC.</p>
                                            <p>Vous pouvez dès maintenant accéder à la plateforme en utilisant les identifiants ci-dessous :</p>
                                        @endif
                                    </td>
                                </tr>
                                <tr>
                                    <td class="content-block">
                                        <div class="credentials-box">
                                            <h3>{{ $isDuplicate ? 'Informations de connexion' : 'Vos identifiants de connexion' }}</h3>

                                            <div class="credential-item">
                                                <span class="credential-label">URL d'accès :</span>
                                                <span class="credential-value">{{ $loginUrl }}</span>
                                            </div>

                                            <div class="credential-item">
                                                <span class="credential-label">Nom d'utilisateur :</span>
                                                <span class="credential-value">{{ $username }}</span>
                                            </div>

                                            @if(!$isDuplicate && $password)
                                            <div class="credential-item">
                                                <span class="credential-label">Mot de passe :</span>
                                                <span class="credential-value">{{ $password }}</span>
                                            </div>
                                            @endif

                                            <div class="credential-item">
                                                <span class="credential-label">Délégation :</span>
                                                <span class="credential-value">{{ $delegation }}</span>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                                @if(!$isDuplicate)
                                <tr>
                                    <td class="content-block">
                                        <div class="warning-box">
                                            <p><strong>⚠️ Identifiants temporaires</strong></p>
                                            <p>Ces identifiants sont <strong>temporaires</strong>. Vous serez invité à changer votre mot de passe lors de votre première connexion si vous ne vous êtes pas encore connecté.</p>
                                        </div>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="content-block">
                                        <p><strong>⚠️ Recommandations de sécurité :</strong></p>
                                        <ul>
                                            <li>Conservez ces identifiants en lieu sûr</li>
                                            <li>Ne partagez pas votre mot de passe</li>
                                            <li>Changez votre mot de passe lors de votre première connexion</li>
                                        </ul>
                                    </td>
                                </tr>
                                @endif
                                <tr>
                                    <td class="content-block" align="center">
                                        <a href="{{ $loginUrl }}" class="btn-primary" style="text-decoration: none; color: #FFFFFF; background-color: #D2691E; border: solid #D2691E; border-width: 10px 20px; line-height: 2em; font-weight: bold; text-align: center; display: inline-block; border-radius: 5px;">Accéder à SETBC</a>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="content-block">
                                        <p><strong>En cas de difficulté :</strong></p>
                                        <p>Si vous rencontrez des problèmes de connexion ou si vous avez besoin d'assistance, n'hésitez pas à contacter le support technique.</p>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="content-block">
                                        <p>Cordialement,<br/>
                                        <strong>L'équipe SETBC</strong><br/>
                                        Conseil du Café-Cacao</p>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                </table>
                <div class="footer">
                    <table width="100%">
                        <tr>
                            <td class="content-block" style="text-align: center;">
                                <p>© {{ date('Y') }} Conseil du Café-Cacao - SETBC</p>
                                <p>Cet email a été envoyé automatiquement, merci de ne pas y répondre.</p>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>
        </td>
        <td></td>
    </tr>
</table>

</body>
</html>
