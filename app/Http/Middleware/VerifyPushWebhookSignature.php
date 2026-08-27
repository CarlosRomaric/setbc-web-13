<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * ============================================================================
 *  VÉRIFICATION DE LA SIGNATURE DES WEBHOOKS PUSH
 * ============================================================================
 *
 * Push signe chaque webhook :
 *
 *   X-Webhook-Signature : sha256=<hmac hexadécimal minuscule>
 *   X-Webhook-Timestamp : <secondes epoch>
 *
 * avec  hmac_sha256(secret, "<timestamp>.<corps brut>").
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ LE CORPS BRUT, ET RIEN D'AUTRE
 * ----------------------------------------------------------------------------
 *
 * `$request->getContent()` — jamais un tableau ré-encodé. Push signe exactement
 * les octets produits par son sérialiseur Java, qui contient notamment la clé
 * « StatusMessage » avec une majuscule et un instant ISO. Un aller-retour par
 * json_encode() de PHP change les octets, et TOUTES les signatures échouent.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ DÉPLOYER D'ABORD EN MODE JOURNAL (producer-payout.webhook_verify = false)
 * ----------------------------------------------------------------------------
 *
 * Tant que `webhook_verify` est faux, les écarts sont journalisés mais rien
 * n'est rejeté. On ne bascule à true qu'après avoir constaté des journaux
 * propres pendant plusieurs jours.
 *
 * La raison est concrète : le secret est saisi côté Push, dans `t_webhook.secret`,
 * et Push NE SAIT PAS le modifier ensuite (son PATCH refuse tout corps contenant
 * « secret »). Un secret mal recopié couperait donc d'un coup TOUS les
 * événements, et le seul recours serait une écriture directe en base côté Push.
 * Autant s'en apercevoir en lisant un journal plutôt qu'en perdant les messages.
 */
class VerifyPushWebhookSignature
{
    public function handle(Request $request, Closure $next)
    {
        $enforce = (bool) config('producer-payout.webhook_verify', false);
        $secret = (string) config('producer-payout.webhook_secret', '');

        // Pas de secret configuré : il n'y a rien à vérifier. On le dit une fois,
        // clairement, plutôt que de laisser croire que la vérification est active.
        if ($secret === '') {
            Log::warning('webhook Push : aucun secret configuré, signature non vérifiée');

            return $next($request);
        }

        $signatureHeader = (string) $request->header('X-Webhook-Signature', '');
        $timestamp = (string) $request->header('X-Webhook-Timestamp', '');

        $failure = $this->verify($secret, $signatureHeader, $timestamp, $request->getContent());

        if ($failure === null) {
            return $next($request);
        }

        if (!$enforce) {
            Log::warning('webhook Push : signature invalide (mode journal, requête acceptée)', [
                'reason' => $failure,
                'path' => $request->path(),
            ]);

            return $next($request);
        }

        Log::error('webhook Push : signature invalide, requête rejetée', [
            'reason' => $failure,
            'path' => $request->path(),
        ]);

        return response()->json([
            'status' => false,
            'message' => 'Invalid webhook signature.',
        ], 401);
    }

    /** Retourne null quand la signature est valide, sinon la raison du rejet. */
    private function verify(string $secret, string $signatureHeader, string $timestamp, string $rawBody): ?string
    {
        if ($signatureHeader === '' || $timestamp === '') {
            return 'en-tête de signature ou horodatage manquant';
        }

        if (!ctype_digit($timestamp)) {
            return 'horodatage non numérique';
        }

        // Fenêtre de tolérance : sans elle, un message capté resterait rejouable
        // indéfiniment, sa signature étant parfaitement valide.
        $tolerance = (int) config('producer-payout.webhook_tolerance', 300);
        if (abs(time() - (int) $timestamp) > $tolerance) {
            return 'horodatage hors tolérance';
        }

        $provided = $signatureHeader;
        if (strpos($provided, 'sha256=') === 0) {
            $provided = substr($provided, 7);
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret);

        // hash_equals et non === : la comparaison doit être à temps constant.
        if (!hash_equals($expected, strtolower($provided))) {
            return 'signature non concordante';
        }

        return null;
    }
}
