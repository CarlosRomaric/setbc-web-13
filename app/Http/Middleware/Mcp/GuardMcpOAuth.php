<?php

namespace App\Http\Middleware\Mcp;

use App\Models\McpClient;
use App\Services\Mcp\McpLogger;
use App\Support\McpAccess;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * ============================================================================
 *  LES RÈGLES MCP POSÉES SUR LES ROUTES OAUTH DE PASSPORT
 * ============================================================================
 *
 * Passport::routes() reçoit ce middleware sur TOUTES les routes /oauth/* (voir
 * AuthServiceProvider). Il reconnaît les routes par leur NOM (l'URL reçue peut
 * être encodée) et agit sur trois d'entre elles :
 *   - GET et HEAD /oauth/authorize (écran de consentement) ;
 *   - POST et DELETE /oauth/authorize (approuver, refuser) : auth_token exigé ;
 *   - POST /oauth/token.
 *
 * Clients qui ne sont PAS MCP : l'écran de consentement et /oauth/token leur
 * sont fermés, quel que soit le grant (vérification du 11/12/2026, chaîne
 * V5 / V6 rouverte par /oauth/clients). Aucun parcours légitime ne les utilise :
 * les jetons de l'application mobile sont créés par createToken(), qui appelle
 * le serveur d'autorisation en interne, sans passer par la route.
 *
 * Sur /oauth/token, la requête est lue comme league/oauth2-server la lit :
 * corps seulement, client_id du corps ou, à défaut, de l'en-tête HTTP Basic.
 *
 * GET /oauth/authorize, pour un client MCP :
 *   - PKCE OBLIGATOIRE EN S256. Passport exige déjà PKCE des clients publics,
 *     mais il accepte la méthode « plain », qui n'en est pas une (le secret
 *     circule en clair) ;
 *   - scope « mcp » et lui seul (ajouté s'il manque : les clients MCP ne le
 *     demandent pas toujours) ;
 *   - après la page de Passport : un utilisateur SANS la permission MCP ACCES
 *     reçoit un refus au lieu de l'écran de consentement — et la demande en
 *     attente est retirée de sa session, pour qu'il ne puisse pas l'approuver.
 *
 * POST /oauth/token :
 *   - tout client qui n'est pas MCP est refusé (unauthorized_client) ;
 *   - un client MCP n'a droit qu'au code d'autorisation et au renouvellement ;
 *   - le renouvellement est refusé si l'utilisateur ne s'est pas reconnecté
 *     depuis mcp.refresh_token_days : sans cette borne, un jeton de
 *     renouvellement (qui tourne à chaque usage) ouvrirait l'accès pour toujours.
 *
 * Les deux sont journalisées (oauth.authorize, oauth.token), secrets masqués.
 *
 * ⚠️ Ce middleware passe AVANT la session (il est déclaré sur le groupe, autour
 * de « web » et « auth ») : l'utilisateur n'est connu qu'au RETOUR de $next.
 * D'où des contrôles en deux temps.
 */
class GuardMcpOAuth
{
    private McpLogger $logger;

    public function __construct(McpLogger $logger)
    {
        $this->logger = $logger;
    }

    public function handle(Request $request, Closure $next)
    {
        // ⚠️ La route est identifiée par son NOM, jamais par l'URL reçue : le
        // routeur décode l'URL (« /oauth/authoriz%65 » arrive sur
        // /oauth/authorize) mais path() ne le fait pas, et la comparaison de
        // chemin laissait passer la requête sans aucun contrôle. Même défaut
        // que « /logi%6E » au lot 2 (vérification du 11/12/2026).
        $route = optional($request->route())->getName();

        // GET et HEAD : Laravel route HEAD sur l'action GET, et Passport range
        // alors la demande d'autorisation en session. HEAD échappait aux
        // contrôles (revue appsec du 11/12/2026).
        if ($route === 'passport.authorizations.authorize') {
            return $this->authorize($request, $next);
        }

        // Approuver ou refuser une demande : auth_token obligatoire. Passport
        // ne compare le jeton de la session que s'il est présent ; exigé ici,
        // il garantit que la demande a été affichée par GET /oauth/authorize,
        // donc qu'elle est passée par les contrôles ci-dessous.
        if ($route === 'passport.authorizations.approve' || $route === 'passport.authorizations.deny') {
            $authToken = $this->bodyValue($request, 'auth_token');
            if (! is_string($authToken) || $authToken === '') {
                $clientId = $this->bodyValue($request, 'client_id');

                return $this->refuse($request, 'oauth.approve', is_string($clientId) ? $clientId : '', 'invalid_request', 'auth_token is required.');
            }

            return $next($request);
        }

        if ($route === 'passport.token') {
            return $this->token($request, $next);
        }

        return $next($request);
    }

    private function authorize(Request $request, Closure $next)
    {
        $clientId = (string) $request->query('client_id', '');
        $scopes = $this->scopes((string) $request->query('scope', ''));
        $isMcp = McpClient::isMcpClient($clientId);

        if (! $isMcp) {
            if (in_array(config('mcp.scope'), $scopes, true)) {
                return $this->refuse($request, 'oauth.authorize', $clientId, 'invalid_scope', 'The mcp scope is reserved to MCP clients.');
            }

            // Seuls les clients MCP approuvés passent par l'écran de
            // consentement. Un client ordinaire — dont ceux qu'un compte web a
            // pu créer par /oauth/clients avant la fermeture de cette route —
            // aurait obtenu le consentement d'un autre utilisateur sans aucune
            // approbation (chaîne V5 / V6 du pentest).
            return $this->refuse($request, 'oauth.authorize', $clientId, 'unauthorized_client', 'Only approved MCP clients may use the authorization endpoint.');
        }

        if (! config('mcp.enabled')) {
            abort(404);
        }

        // Pentest V5 : un client enregistré mais pas encore approuvé par un
        // administrateur n'obtient pas l'écran de consentement. Passport n'est
        // pas appelé : aucune demande n'est rangée en session, rien à approuver.
        if (! McpClient::isApprovedClient($clientId)) {
            $this->log($request, 'oauth.pending', $clientId, null, 403, ['error' => 'client awaiting approval']);

            return response()->view('mcp.pending-approval', [
                'clientName' => McpClient::where('oauth_client_id', $clientId)->value('client_name'),
            ], 403);
        }

        if ($request->query('code_challenge', '') === '' || $request->query('code_challenge_method') !== 'S256') {
            return $this->refuse($request, 'oauth.authorize', $clientId, 'invalid_request', 'PKCE with code_challenge_method=S256 is required.');
        }

        if ($scopes === []) {
            $request->query->set('scope', config('mcp.scope'));
        } elseif ($scopes !== [config('mcp.scope')]) {
            return $this->refuse($request, 'oauth.authorize', $clientId, 'invalid_scope', 'Only the mcp scope may be requested.');
        }

        $response = $next($request);

        $user = Auth::guard('web')->user();
        if ($user !== null && ! McpAccess::canConnect($user)) {
            // La demande que Passport vient de ranger en session est retirée :
            // sans elle, un POST d'approbation fabriqué à la main échoue. La
            // session a déjà été enregistrée par StartSession (qui passe après
            // nous) : on la ré-enregistre.
            if ($request->hasSession()) {
                $request->session()->forget(['authRequest', 'authToken']);
                $request->session()->save();
            }
            $this->log($request, 'oauth.denied', $clientId, $user->getKey(), 403, ['error' => 'missing permission ' . McpAccess::ACCESS]);

            return response()->view('mcp.access-denied', [], 403);
        }

        if ($user !== null) {
            $this->log($request, 'oauth.authorize', $clientId, $user->getKey(), $response->getStatusCode(), null);
        }

        return $response;
    }

    private function token(Request $request, Closure $next)
    {
        // ⚠️ Lire la requête COMME league/oauth2-server, sinon le contrôle porte
        // sur autre chose que ce que Passport exécute : corps de la requête
        // seulement (jamais la query string), et identifiant du client pris
        // dans l'en-tête HTTP Basic quand le corps n'en a pas. Avant ce
        // correctif, un renouvellement MCP envoyé avec « Authorization: Basic
        // <client>: » et sans client_id dans le corps passait pour un client
        // non MCP : ni délai de reconnexion, ni approbation, ni contrôle du
        // scope (vérification du 11/12/2026, appsec et QA).
        $clientId = $this->tokenClientId($request);

        if ($clientId === null) {
            return $this->refuse($request, 'oauth.token', '', 'invalid_request', 'Ambiguous or invalid client_id.');
        }

        $grant = is_string($this->bodyValue($request, 'grant_type')) ? $this->bodyValue($request, 'grant_type') : '';
        $isMcp = McpClient::isMcpClient($clientId);

        // /oauth/token ne sert qu'aux clients MCP. L'application mobile n'y
        // passe pas : ses jetons sont créés en interne par createToken(), qui
        // appelle le serveur d'autorisation sans passer par cette route. Les
        // grants password, client_credentials et personal_access restaient
        // ouverts à quiconque détenait un secret client (secrets en clair en
        // base ; le personal_access prend l'utilisateur dans la requête).
        if (! $isMcp) {
            return $this->refuse($request, 'oauth.token', $clientId, 'unauthorized_client', 'Only approved MCP clients may use the token endpoint.');
        }

        if (! config('mcp.enabled')) {
            abort(404);
        }

        if (! in_array($grant, ['authorization_code', 'refresh_token'], true)) {
            return $this->refuse($request, 'oauth.token', $clientId, 'unsupported_grant_type', 'MCP clients may only use authorization_code and refresh_token.');
        }

        // Un renouvellement qui précise un scope ne peut demander que « mcp ».
        // Sans ce contrôle, « scope= » vide rendait un jeton sans aucun scope,
        // que rien ne distinguait plus d'un jeton mobile (revue appsec, V6).
        if ($grant === 'refresh_token' && $request->request->has('scope')
            && (! is_string($this->bodyValue($request, 'scope')) || $this->scopes($this->bodyValue($request, 'scope')) !== [config('mcp.scope')])) {
            return $this->refuse($request, 'oauth.token', $clientId, 'invalid_scope', 'Only the mcp scope may be requested.');
        }

        $client = McpClient::where('oauth_client_id', $clientId)->first();

        // null : client supprimé (refusé) entre-temps.
        if ($client === null || ! $client->isApproved()) {
            return $this->refuse($request, 'oauth.token', $clientId, 'invalid_client', 'This MCP client is awaiting approval by a SETBC administrator.');
        }

        if ($grant === 'refresh_token' && ($client->last_authorized_at === null
            || $client->last_authorized_at->lt(now()->subDays(config('mcp.refresh_token_days'))))) {
            return $this->refuse($request, 'oauth.token', $clientId, 'invalid_grant', 'Sign in again: the last authorization is too old.');
        }

        $response = $next($request);
        $this->log($request, 'oauth.token', $clientId, null, $response->getStatusCode(), $response->getContent());

        if ($grant === 'authorization_code' && $response->getStatusCode() === 200) {
            $client->forceFill(['last_authorized_at' => now()])->save();
        }

        return $response;
    }

    /**
     * Valeur brute d'un champ du corps, tableau compris. Depuis Symfony 6
     * (Laravel 9), InputBag::get() lève une BadRequestException — donc une
     * erreur 500 — si on lui envoie client_id[]=… ; on lit la valeur telle
     * quelle et les contrôles is_string() ci-dessus répondent 400.
     *
     * @return mixed
     */
    private function bodyValue(Request $request, string $key)
    {
        return $request->request->all()[$key] ?? null;
    }

    /**
     * L'identifiant du client tel que league/oauth2-server le lira
     * (AbstractGrant::getClientCredentials) : client_id du corps, sinon
     * utilisateur de l'en-tête HTTP Basic. null si la requête est ambiguë
     * (corps et Basic qui diffèrent) ou si client_id n'est pas une chaîne :
     * on refuse plutôt que de deviner.
     */
    private function tokenClientId(Request $request): ?string
    {
        $fromBody = $this->bodyValue($request, 'client_id');
        $fromBasic = $request->getUser();

        if ($fromBody !== null && ! is_string($fromBody)) {
            return null;
        }

        if ($fromBody !== null && $fromBasic !== null && $fromBody !== $fromBasic) {
            return null;
        }

        return (string) ($fromBody ?? $fromBasic ?? '');
    }

    /** @return array<int, string> */
    private function scopes(string $scope): array
    {
        return array_values(array_filter(preg_split('/[\s+]+/', $scope) ?: []));
    }

    private function refuse(Request $request, string $event, string $clientId, string $error, string $description): JsonResponse
    {
        $body = ['error' => $error, 'error_description' => $description];
        $this->log($request, $event, $clientId, null, 400, $body);

        return new JsonResponse($body, 400);
    }

    /**
     * Le journal OAuth ne doit pas faire tomber la connexion : à la différence
     * de /mcp, aucune donnée n'est rendue ici, seulement un jeton.
     */
    private function log(Request $request, string $event, string $clientId, $userId, int $status, $response): void
    {
        try {
            $this->logger->record($request, $event, [
                'user_id' => $userId !== null ? (string) $userId : null,
                'oauth_client_id' => $clientId !== '' ? substr($clientId, 0, 36) : null,
                'request' => $this->logger->encode($request->isMethod('GET') ? $request->query() : $request->except([]), true),
                'response' => $this->logger->encode($response, true),
                'http_status' => $status,
                'is_error' => $status >= 400,
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
