{{--
    ============================================================================
     ALERTE : UNE DEMANDE DE RECHARGEMENT N'A PAS ATTEINT PANELYS
    ============================================================================

    Cet email a UN SEUL BUT : faire agir. Il dit ce qui s'est passé, ce qui est
    conservé, et ce qu'il reste à faire — rien d'autre. Un message d'alerte qui
    noie l'action dans des explications n'est pas lu jusqu'au bout.

    ⚠️ CE QU'IL NE DOIT PAS LAISSER CROIRE : que la saisie est perdue. Elle ne
    l'est pas — la pièce jointe, le montant et la banque sont enregistrés. Dire
    le contraire, même par omission, ferait ressaisir une demande qui existe
    déjà, et créerait un doublon.
--}}
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN"
        "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html lang="fr" xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta name="viewport" content="width=device-width"/>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8"/>
    <title>Demande de rechargement non transmise</title>
</head>
<body style="margin:0; padding:0; background-color:#f6f6f6; -webkit-font-smoothing:antialiased; font-family:'Helvetica Neue', Helvetica, Arial, sans-serif; font-size:14px; line-height:1.6em;">

<table width="100%" cellpadding="0" cellspacing="0" style="background-color:#f6f6f6; padding:24px 0;">
    <tr>
        <td align="center">
            <table width="600" cellpadding="0" cellspacing="0" style="background-color:#ffffff; border:1px solid #e5e7eb; border-radius:6px;">

                {{-- Le bandeau dit l'essentiel avant même qu'on lise le corps. --}}
                <tr>
                    <td style="background-color:#b45309; color:#ffffff; padding:16px 24px; font-size:16px; font-weight:bold;">
                        Demande de rechargement non transmise
                    </td>
                </tr>

                <tr>
                    <td style="padding:24px;">

                        <p style="margin:0 0 16px 0;">Bonjour {{ $demandeur }},</p>

                        <p style="margin:0 0 16px 0;">
                            Votre demande de rechargement pour <strong>{{ $cooperative }}</strong> a bien été
                            <strong>enregistrée</strong> sur SNT, mais elle <strong>n'a pas pu être transmise</strong>
                            au système de paiement. Elle ne sera donc pas traitée en l'état.
                        </p>

                        <table width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 20px 0; border:1px solid #e5e7eb; border-radius:4px;">
                            <tr>
                                <td style="padding:10px 14px; background-color:#f9fafb; width:40%;">Référence</td>
                                <td style="padding:10px 14px;"><strong>{{ $rechargement->reference }}</strong></td>
                            </tr>
                            <tr>
                                <td style="padding:10px 14px; background-color:#f9fafb;">Montant</td>
                                <td style="padding:10px 14px;">{{ number_format((int) $rechargement->supply_amount, 0, ',', ' ') }} FCFA</td>
                            </tr>
                            <tr>
                                <td style="padding:10px 14px; background-color:#f9fafb;">Banque</td>
                                <td style="padding:10px 14px;">{{ $rechargement->bank }}</td>
                            </tr>
                            <tr>
                                <td style="padding:10px 14px; background-color:#f9fafb;">Date de la demande</td>
                                <td style="padding:10px 14px;">{{ $rechargement->date }}</td>
                            </tr>
                        </table>

                        {{-- L'action attendue, isolée pour qu'elle ne se perde pas dans le texte. --}}
                        <p style="margin:0 0 8px 0;"><strong>Ce que vous devez faire</strong></p>
                        <p style="margin:0 0 16px 0;">
                            Ouvrez l'historique de vos rechargements sur SNT et utilisez le bouton
                            <strong>« Relancer la demande »</strong> en face de cette référence.
                        </p>

                        <p style="margin:0 0 16px 0; padding:12px 14px; background-color:#f9fafb; border-left:3px solid #b45309;">
                            <strong>Ne ressaisissez pas la demande.</strong> Votre pièce jointe, le montant et la
                            banque sont conservés : une nouvelle saisie créerait un doublon.
                        </p>

                        <p style="margin:0 0 16px 0;">
                            Si la relance échoue à son tour, le système de paiement est momentanément indisponible.
                            Réessayez un peu plus tard, et contactez le support si la situation persiste.
                        </p>

                        <p style="margin:0; color:#6b7280; font-size:13px;">
                            Ce message est envoyé automatiquement par SNT. Merci de ne pas y répondre.
                        </p>

                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>

</body>
</html>
