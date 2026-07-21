<?php

namespace App\Services\Sms;

/**
 * ============================================================================
 *  « ENVOIE CE MESSAGE À CE NUMÉRO » — ET RIEN D'AUTRE
 * ============================================================================
 *
 * Cette interface décrit le SEUL besoin que l'application a d'un service de SMS.
 * Pas de token, pas d'URL, pas de tableau de destinataires : un numéro, un texte.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI UNE INTERFACE PLUTÔT QU'APPELER Sms::send() DIRECTEMENT
 * ----------------------------------------------------------------------------
 *
 * Trois raisons, dans l'ordre d'importance :
 *
 * 1. LE JOUR OÙ ON CHANGE DE PASSERELLE. Aujourd'hui c'est Panelys ; demain ce
 *    sera peut-être un autre fournisseur. Avec cette interface, on écrit une
 *    classe et on change une ligne dans AppServiceProvider. Sans elle, il faut
 *    retrouver tous les endroits qui parlent SMS.
 *
 * 2. LES TESTS. On ne veut ni envoyer de vrais SMS, ni les payer, ni dépendre du
 *    réseau. Les tests injectent Tests\Support\FakeSmsGateway, qui note au lieu
 *    d'envoyer.
 *
 * 3. L'ÉCHEC DEVIENT VISIBLE. C'est le point le plus important, et il justifie à
 *    lui seul de ne pas réutiliser SendSmsJob : ce dernier part en file d'attente
 *    et AVALE les exceptions (catch + Log::error). Personne ne peut donc savoir
 *    si le SMS est parti. Pour un reçu d'achat, c'est acceptable. Pour un OTP,
 *    non : répondre « code envoyé » alors que rien n'est parti laisse le délégué
 *    et le producteur attendre un SMS qui n'arrivera jamais, sans comprendre.
 *    Ici, un échec lève SmsGatewayException, et l'API peut le dire honnêtement.
 *
 * C'est pour cette même raison que l'envoi est SYNCHRONE : on ne peut pas
 * promettre ce qu'on n'a pas vérifié.
 */
interface SmsGateway
{
    /**
     * Envoie un message à un numéro, et échoue bruyamment si ça ne marche pas.
     *
     * @throws SmsGatewayException si le message n'a PAS pu être remis à la
     *                             passerelle. Ne rien lever signifie que la
     *                             passerelle a accepté le message — pas que le
     *                             téléphone l'a reçu, ce que personne ne peut
     *                             garantir.
     */
    public function send(string $phone, string $message): void;
}
