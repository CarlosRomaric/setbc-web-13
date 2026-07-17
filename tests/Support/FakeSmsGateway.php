<?php

namespace Tests\Support;

use App\Services\Sms\SmsGateway;
use App\Services\Sms\SmsGatewayException;

/**
 * ============================================================================
 *  UNE PASSERELLE SMS QUI N'ENVOIE RIEN, MAIS SE SOUVIENT DE TOUT
 * ============================================================================
 *
 * Elle prend la place de PanelysSmsGateway dans les tests. Au lieu d'appeler le
 * service externe (qui enverrait — et facturerait — de vrais SMS), elle note ce
 * qu'on lui demande. Le test peut ensuite l'interroger : « qu'as-tu envoyé, et à
 * qui ? »
 *
 * Injection dans un test :
 *
 *     $sms = new FakeSmsGateway();
 *     $this->app->instance(SmsGateway::class, $sms);
 *
 * Tout code qui reçoit un SmsGateway par injection tombera dessus, sans le savoir
 * et sans qu'on touche au code de production. C'est là tout l'intérêt d'avoir
 * défini une interface.
 */
class FakeSmsGateway implements SmsGateway
{
    /** @var array<int, array{phone: string, message: string}> */
    public array $sent = [];

    /**
     * Quand ce drapeau est levé, tout envoi échoue.
     *
     * Indispensable pour tester le chemin d'erreur : « quand la passerelle est en
     * panne, l'API répond-elle SMS_SEND_FAILED, et surtout — ne prétend-elle pas
     * qu'un code a été envoyé ? » Un chemin d'erreur qu'on ne sait pas déclencher
     * est un chemin d'erreur qu'on n'a jamais testé.
     */
    public bool $shouldFail = false;

    public function send(string $phone, string $message): void
    {
        if ($this->shouldFail) {
            throw new SmsGatewayException('Panne simulée de la passerelle SMS.');
        }

        $this->sent[] = ['phone' => $phone, 'message' => $message];
    }

    /** Tous les numéros ayant reçu un message, dans l'ordre. */
    public function recipients(): array
    {
        return array_column($this->sent, 'phone');
    }

    /** Le contenu du dernier message (ou null si rien n'est parti). */
    public function lastMessage(): ?string
    {
        $last = end($this->sent);

        return $last === false ? null : $last['message'];
    }

    /**
     * Le code à 5 chiffres contenu dans le dernier SMS.
     *
     * Le test ne PEUT pas connaître le code autrement : il est tiré au hasard et
     * n'existe en clair nulle part ailleurs (en base il est haché, et la réponse
     * HTTP ne le contient pas — c'est tout l'objet du dispositif). Le seul moyen
     * de le lire est donc de le prendre là où le producteur le lit : dans le SMS.
     */
    public function lastCode(): ?string
    {
        preg_match('/\b(\d{5})\b/', (string) $this->lastMessage(), $matches);

        return $matches[1] ?? null;
    }
}
