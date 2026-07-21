<?php

namespace App\Services\Sms;

use Illuminate\Http\Client\Response;
use Panelys\Sms\Facades\Sms;
use Throwable;

/**
 * ============================================================================
 *  L'IMPLÉMENTATION RÉELLE : LA PASSERELLE PANELYS
 * ============================================================================
 *
 * C'est le seul endroit de la fonctionnalité OTP qui sait que les SMS passent par
 * Panelys. Tout le reste ne connaît que SmsGateway. Changer de fournisseur =
 * écrire une autre classe et changer une ligne dans AppServiceProvider.
 *
 * Cette classe est un ADAPTATEUR : elle traduit notre besoin (« un numéro, un
 * texte, et préviens-moi si ça rate ») dans le langage de la classe historique
 * Panelys\Sms\Sms (« un tableau de contacts, un contenu, et débrouille-toi avec la
 * réponse HTTP »).
 */
class PanelysSmsGateway implements SmsGateway
{
    public function send(string $phone, string $message): void
    {
        $recipient = $this->resolveRecipient($phone);

        try {
            // La classe historique attend un TABLEAU de contacts : c'est ainsi que
            // toute l'application l'appelle (PurchaseController, FarmerController…).
            // On lui en donne un, avec un seul numéro — et un seul.
            $response = Sms::send([$recipient], $message);
        } catch (Throwable $e) {
            // Réseau injoignable, DNS, timeout… Peu importe la cause : le message
            // n'est pas parti, et l'appelant doit le savoir.
            throw new SmsGatewayException(
                "La passerelle SMS est injoignable : {$e->getMessage()}",
                0,
                $e
            );
        }

        // Sans exception, il reste à regarder ce que la passerelle a RÉPONDU. Un
        // HTTP 500 n'est pas une exception pour le client HTTP de Laravel : c'est
        // une réponse comme une autre. Sans ce contrôle, un refus de la passerelle
        // passerait pour un succès — l'erreur qu'on cherche précisément à éviter.
        if ($response instanceof Response && ! $response->successful()) {
            throw new SmsGatewayException(
                "La passerelle SMS a refusé le message (HTTP {$response->status()})."
            );
        }
    }

    /**
     * À qui envoyer réellement ?
     *
     * En qualité, on redirige TOUS les SMS vers un numéro de test : on ne veut
     * pour rien au monde écrire à de vrais producteurs pendant qu'on essaie des
     * parcours. En production, la configuration est vide et le message part au
     * vrai destinataire.
     *
     * Cette redirection existe déjà ailleurs dans l'application, mais écrite en
     * dur sous la forme « if (env('APP_ENV') == 'qa') { $addresses = ['07…']; } ».
     * On reprend l'intention, pas la méthode : voir config/sms.php pour la raison
     * (env() ne fonctionne plus dès que la configuration est mise en cache — la
     * redirection cesserait alors silencieusement, et la qualité enverrait de
     * vrais SMS).
     */
    private function resolveRecipient(string $phone): string
    {
        $redirectAllTo = config('sms.redirect_all_to');

        return empty($redirectAllTo) ? $phone : $redirectAllTo;
    }
}
