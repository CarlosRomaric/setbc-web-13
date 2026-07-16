<?php

namespace Tests\Unit\Sms;

use App\Services\Sms\PanelysSmsGateway;
use App\Services\Sms\SmsGatewayException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * ============================================================================
 *  LA PASSERELLE PANELYS DIT-ELLE LA VÉRITÉ ?
 * ============================================================================
 *
 * Ce fichier teste l'adaptateur qui parle réellement à Panelys. Aucun SMS ne part
 * pour autant : on utilise Http::fake(), qui intercepte les requêtes HTTP de
 * Laravel et répond ce qu'on veut. On teste donc le VRAI code — la vraie classe
 * Panelys\Sms\Sms comprise — sans réseau.
 *
 * ----------------------------------------------------------------------------
 *  CE QUI EST VRAIMENT EN JEU ICI
 * ----------------------------------------------------------------------------
 *
 * Le comportement historique de l'application est d'envoyer les SMS via
 * SendSmsJob, qui fait ceci :
 *
 *     try { Sms::send(...); } catch (Exception $e) { Log::error(...); }
 *
 * Autrement dit : quoi qu'il arrive, l'appelant croit que le SMS est parti.
 * L'erreur finit dans un fichier de log que personne ne lit. Pour un reçu
 * d'achat, c'est un choix défendable. Pour un OTP, c'est inacceptable : répondre
 * « code envoyé » quand rien n'est parti, c'est laisser un délégué et un
 * producteur attendre côte à côte un SMS qui n'arrivera jamais.
 *
 * Les tests ci-dessous vérifient donc surtout une chose : que l'échec est
 * BRUYANT.
 */
class PanelysSmsGatewayTest extends TestCase
{
    private function gateway(): PanelysSmsGateway
    {
        return new PanelysSmsGateway();
    }

    // ------------------------------------------------------------------------
    // LE CAS NORMAL
    // ------------------------------------------------------------------------

    public function test_un_envoi_accepte_par_la_passerelle_ne_leve_rien(): void
    {
        Http::fake(['*' => Http::response(['status' => 'ok'], 200)]);

        $this->gateway()->send('0700000001', 'Votre code est 12345');

        Http::assertSentCount(1);
    }

    /** Le numéro demandé est bien celui transmis à la passerelle. */
    public function test_le_message_part_au_numero_demande(): void
    {
        Http::fake(['*' => Http::response([], 200)]);
        config(['sms.redirect_all_to' => null]);

        $this->gateway()->send('0700000001', 'Votre code est 12345');

        Http::assertSent(function ($request) {
            return $request['phone_number'] === ['0700000001']
                && $request['content'] === 'Votre code est 12345';
        });
    }

    // ------------------------------------------------------------------------
    // LES ÉCHECS — LE CŒUR DU SUJET
    // ------------------------------------------------------------------------

    /**
     * Un refus de la passerelle (HTTP 500) DOIT lever une exception.
     *
     * C'est le piège le plus vicieux du client HTTP de Laravel : un code 500
     * n'est PAS une exception, c'est une réponse comme une autre. Sans contrôle
     * explicite de « successful() », le code continuerait tranquillement et
     * l'API répondrait « SMS envoyé » après un refus franc de la passerelle.
     */
    public function test_un_refus_de_la_passerelle_leve_une_exception(): void
    {
        Http::fake(['*' => Http::response(['error' => 'quota dépassé'], 500)]);

        $this->expectException(SmsGatewayException::class);

        $this->gateway()->send('0700000001', 'Votre code est 12345');
    }

    /** Un 4xx aussi : refusé reste refusé. */
    public function test_une_requete_rejetee_leve_une_exception(): void
    {
        Http::fake(['*' => Http::response(['error' => 'numéro invalide'], 400)]);

        $this->expectException(SmsGatewayException::class);

        $this->gateway()->send('0700000001', 'Votre code est 12345');
    }

    /** Passerelle injoignable (réseau coupé, DNS, timeout) : même traitement. */
    public function test_une_passerelle_injoignable_leve_une_exception(): void
    {
        Http::fake(function () {
            throw new \Illuminate\Http\Client\ConnectionException('Timeout');
        });

        $this->expectException(SmsGatewayException::class);

        $this->gateway()->send('0700000001', 'Votre code est 12345');
    }

    // ------------------------------------------------------------------------
    // LA REDIRECTION DE QUALITÉ
    // ------------------------------------------------------------------------

    /**
     * En qualité, TOUS les SMS partent vers le numéro de test.
     *
     * Sans cela, essayer le parcours OTP en qualité enverrait de vrais SMS à de
     * vrais producteurs — qui recevraient un code sans rien avoir demandé. La
     * redirection existe déjà ailleurs dans l'application (écrite en dur avec
     * env('APP_ENV') == 'qa'), on la reprend proprement, pilotée par la config.
     */
    public function test_la_redirection_de_qualite_detourne_tous_les_sms(): void
    {
        Http::fake(['*' => Http::response([], 200)]);
        config(['sms.redirect_all_to' => '0710245525']);

        $this->gateway()->send('0700000001', 'Votre code est 12345');

        Http::assertSent(function ($request) {
            return $request['phone_number'] === ['0710245525'];
        });
    }

    /** Configuration vide (production) : le message part au vrai destinataire. */
    public function test_sans_redirection_le_message_part_au_vrai_destinataire(): void
    {
        Http::fake(['*' => Http::response([], 200)]);
        config(['sms.redirect_all_to' => '']);

        $this->gateway()->send('0700000001', 'Votre code est 12345');

        Http::assertSent(function ($request) {
            return $request['phone_number'] === ['0700000001'];
        });
    }
}
