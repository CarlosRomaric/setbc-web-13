<?php

namespace App\Console\Commands;

use App\Models\ProducerPayoutStatus;
use App\Services\PanelysPushClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * ============================================================================
 *  RESYNCHRONISER L'ÉTAT DU PAIEMENT PRODUCTEUR DEPUIS PUSH
 * ============================================================================
 *
 *   php artisan push:sync-producer-payout-status
 *
 * Push nous prévient normalement par le webhook
 * `producer_payout.availability_changed`. Cette commande n'est PAS un doublon :
 * elle est le filet.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI UN FILET EST NÉCESSAIRE
 * ----------------------------------------------------------------------------
 *
 * Le client webhook de Push envoie le message sans attendre d'accusé de
 * réception (il souscrit et passe à la suite). Concrètement : si notre serveur
 * est indisponible, si le jeton d'authentification a expiré, ou si le message se
 * perd, PERSONNE ne le sait — ni Push, ni nous. Et rien ne le rattrapera : le
 * prochain message n'arrivera qu'au prochain basculement d'interrupteur, qui
 * peut être dans plusieurs semaines.
 *
 * Sans cette commande, une seule livraison manquée nous laisserait afficher aux
 * délégués l'inverse de la réalité pendant toute une campagne.
 *
 * ⚠️ À exécuter UNE FOIS À LA MAIN après le déploiement, avant d'exposer
 * l'endpoint mobile : sinon la table est vide et l'application ne saurait rien.
 */
class SyncProducerPayoutStatus extends Command
{
    protected $signature = 'push:sync-producer-payout-status';

    protected $description = "Relit chez Push l'état du paiement producteur et la disponibilité des opérateurs Mobile Money";

    public function handle(PanelysPushClient $pushClient)
    {
        $response = $pushClient->producerPayoutStatus();

        if (!empty($response['network_error'])) {
            $this->error('Push injoignable : '.($response['message'] ?? 'erreur réseau'));
            Log::error('push:sync-producer-payout-status | Push injoignable', [
                'message' => $response['message'] ?? null,
            ]);

            return 1;
        }

        if (empty($response['success']) || empty($response['object'])) {
            $this->error('Réponse Push inexploitable (HTTP '.($response['http_status'] ?? '?').') : '
                .($response['message'] ?? 'sans message'));
            Log::error('push:sync-producer-payout-status | réponse inexploitable', [
                'http_status' => $response['http_status'] ?? null,
                'code' => $response['code'] ?? null,
                'message' => $response['message'] ?? null,
            ]);

            return 1;
        }

        $applied = ProducerPayoutStatus::applySnapshot($response['object'], ProducerPayoutStatus::SOURCE_PULL);

        if (!$applied) {
            // L'instantané lu est plus ancien que celui déjà enregistré : le webhook
            // nous avait déjà informés. Ce n'est pas une anomalie.
            $this->info('Déjà à jour (instantané plus ancien que celui enregistré).');

            return 0;
        }

        $snapshot = ProducerPayoutStatus::snapshotForApi();
        $open = ($snapshot['payment_open'] ?? false) ? 'OUVERT' : 'FERMÉ';
        $available = collect($snapshot['operators'] ?? [])->where('available', true)->pluck('code')->implode(', ');

        $this->info("Paiement producteur : {$open}");
        $this->info('Opérateurs disponibles : '.($available !== '' ? $available : 'aucun'));

        return 0;
    }
}
