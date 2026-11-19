<?php

namespace App\Services\Dashboard;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * ============================================================================
 *  LES CARTES DU TABLEAU DE BORD, CALCULÉES D'AVANCE TOUTES LES 10 MINUTES
 * ============================================================================
 *
 * Mesuré le 09/11/2026 sur un profil national : 26 appels en parallèle, 18,3 s
 * avant la dernière carte (« Poids du mois » 17 s, « purchase-stats » 10 s,
 * « Nombre de sacs » 7,7 s…). dashboard:warm-kpis recalcule ces cartes en tâche
 * de fond, une par une, avec le code même des contrôleurs ; l'écran les lit.
 *
 * ----------------------------------------------------------------------------
 *  CE QUI EST MIS EN CACHE, ET CE QUI NE L'EST PAS
 * ----------------------------------------------------------------------------
 *
 * Seulement les profils NATIONAUX (CONSEIL, AUTRES, administrateur,
 * développeur, Panelys) et DELEGATION — ceux qui attendent. Une coopérative
 * reste calculée à la demande : sa requête est bornée à ses délégués, rapide,
 * et il y en a des centaines, qu'on ne réchaufferait pas en 10 minutes.
 *
 * Pas de cache non plus quand une coopérative précise est choisie (session ou
 * paramètre « agribusiness_id ») : c'est une consultation ponctuelle.
 *
 * ----------------------------------------------------------------------------
 *  LA CLÉ : TOUT CE QUE LES CARTES LISENT, RIEN DE PLUS
 * ----------------------------------------------------------------------------
 *
 * Deux utilisateurs partagent une valeur s'ils ont le même « profil » : type,
 * coopérative, délégation et les rôles que StatsService consulte (voir
 * ROLES_LUS) ; plus ce que la session impose (produit, campagne). Les branches
 * de StatsService et de Purchase::stat*() ne lisent rien d'autre. Deux
 * administrateurs voient donc la même entrée ; un DELEGATION n'en partage
 * qu'avec ceux de sa délégation.
 *
 * ⚠️ Une carte qui se mettrait à lire un autre attribut de l'utilisateur doit
 * l'ajouter à profilDe(), sinon un profil verrait le chiffre d'un autre.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI C'EST ACCEPTABLE ALORS QU'UN CACHE A ÉTÉ RETIRÉ LE 16/10/2026
 * ----------------------------------------------------------------------------
 *
 * Le cache de 60 s retiré par 439e6203 pouvait montrer un chiffre ancien SANS
 * QUE RIEN NE LE SIGNALE. Ici chaque réponse porte l'heure de son calcul
 * (en-tête X-Kpi-Calcule-A) : l'écran affiche « Chiffres de HH:MM » et un
 * bouton « Actualiser » qui force le recalcul (?fresh=1). Ce sont les deux
 * conditions posées dans routes/web.php.
 */
class DashboardKpiCache
{
    public const HEADER = 'X-Kpi-Calcule-A';

    private const REGISTRY_KEY = 'dashboard_kpi:registry';
    private const LOCK_KEY = 'dashboard_kpi:registry_lock';
    private const ENTRY_PREFIX = 'dashboard_kpi:v1:';

    // Une vue consultée ne réécrit le registre qu'une fois par 5 minutes : les
    // 26 appels simultanés d'une ouverture n'y touchent qu'une fois.
    private const TRACK_THROTTLE_SECONDS = 300;

    // Les rôles que les cartes consultent (isAdmin, isDeveloper,
    // isPanelysAgent, isAgribusinessAdmin, isAgribusinessAdminSupervieur,
    // isAgribusinessAdg).
    public const ROLES_LUS = [
        'ADMINISTRATEUR',
        'DEVELOPER',
        'PANELYS',
        'ADMIN. COOPERATIVE',
        'ADMIN. COOPERATIVE SUPERVISEUR',
        'ADG',
    ];

    private const ROLES_NATIONAUX = ['ADMINISTRATEUR', 'DEVELOPER', 'PANELYS'];
    private const TYPES_NATIONAUX = ['CONSEIL', 'AUTRES'];

    // Les clés de session lues par les cartes (StatsController, GetSelectedYear).
    private const SESSION_LUE = ['speculation_id', 'year_id'];

    public function enabled(): bool
    {
        return (bool) config('dashboard_kpi.enabled');
    }

    public function store(): Repository
    {
        return Cache::store(config('dashboard_kpi.store'));
    }

    /**
     * Le profil d'un utilisateur, ou null s'il n'est pas mis en cache
     * (profil coopérative).
     */
    public function profilDe(User $user): ?array
    {
        $roles = array_values(array_intersect(
            self::ROLES_LUS,
            $user->roles()->pluck('name')->all()
        ));
        sort($roles);

        $national = in_array($user->type, self::TYPES_NATIONAUX, true)
            || array_intersect(self::ROLES_NATIONAUX, $roles);

        if (! $national && $user->type !== 'DELEGATION') {
            return null;
        }

        return [
            'type' => $user->type,
            'agribusiness_id' => $user->agribusiness_id,
            'delegation_id' => $user->delegation_id,
            'roles' => $roles,
        ];
    }

    /**
     * La vue = profil + session. null si la requête n'est pas mise en cache.
     */
    public function vueDe(User $user, Store $session): ?array
    {
        if (! is_null($session->get('agribusiness_id'))) {
            return null;
        }

        $profil = $this->profilDe($user);
        if (is_null($profil)) {
            return null;
        }

        // On garde l'ABSENCE d'une clé : plusieurs cartes lisent
        // session('speculation_id') sans défaut, et null n'y vaut pas 'tout'.
        $session_lue = [];
        foreach (self::SESSION_LUE as $cle) {
            if ($session->has($cle)) {
                $session_lue[$cle] = $session->get($cle);
            }
        }

        return ['profil' => $profil, 'session' => $session_lue];
    }

    public function cleDeVue(array $vue): string
    {
        return sha1(json_encode($vue));
    }

    /** Les chemins réchauffés pour une vue. */
    public function chemins(?Carbon $maintenant = null): array
    {
        $annee = ($maintenant ?? Carbon::now())->year;
        $chemins = config('dashboard_kpi.paths', []);

        foreach (config('dashboard_kpi.year_paths', []) as $modele) {
            foreach ([$annee, $annee - 1] as $a) {
                $chemins[] = str_replace('{year}', (string) $a, $modele);
            }
        }

        return $chemins;
    }

    /** Ce chemin est-il une carte mise en cache ? */
    public function estUneCarte(string $chemin): bool
    {
        if (in_array($chemin, config('dashboard_kpi.paths', []), true)) {
            return true;
        }

        foreach (config('dashboard_kpi.year_paths', []) as $modele) {
            $motif = '#^' . str_replace('\{year\}', '\d{4}', preg_quote($modele, '#')) . '$#';
            if (preg_match($motif, $chemin)) {
                return true;
            }
        }

        return false;
    }

    public function lire(array $vue, string $chemin): ?array
    {
        $valeur = $this->store()->get($this->cleEntree($vue, $chemin));

        return is_array($valeur) ? $valeur : null;
    }

    /** Range une réponse réussie ; renvoie l'heure de calcul posée. */
    public function ranger(array $vue, string $chemin, Response $reponse): ?string
    {
        if ($reponse->getStatusCode() !== 200) {
            return null;
        }

        $calculeA = Carbon::now()->toIso8601String();

        $this->store()->put($this->cleEntree($vue, $chemin), [
            'content' => $reponse->getContent(),
            'content_type' => $reponse->headers->get('Content-Type', 'application/json'),
            'calcule_a' => $calculeA,
        ], (int) config('dashboard_kpi.ttl_seconds', 1500));

        return $calculeA;
    }

    public function enReponse(array $entree): Response
    {
        return new Response($entree['content'], 200, [
            'Content-Type' => $entree['content_type'],
            self::HEADER => $entree['calcule_a'],
        ]);
    }

    /**
     * Inscrit une vue consultée, avec l'utilisateur qui servira à la
     * recalculer. Ne lève jamais : un échec ne doit pas casser l'écran.
     */
    public function inscrire(array $vue, string $userId): void
    {
        try {
            $cle = $this->cleDeVue($vue);
            $maintenant = Carbon::now()->getTimestamp();
            $registre = $this->store()->get(self::REGISTRY_KEY, []);

            if (($registre[$cle]['vu_a'] ?? 0) > $maintenant - self::TRACK_THROTTLE_SECONDS) {
                return;
            }

            $this->modifierRegistre(function (array $registre) use ($cle, $vue, $userId, $maintenant) {
                $registre[$cle] = ['vue' => $vue, 'user_id' => $userId, 'vu_a' => $maintenant];

                return $registre;
            });
        } catch (\Throwable $e) {
            Log::warning('dashboard_kpi: inscription de la vue impossible', ['message' => $e->getMessage()]);
        }
    }

    /**
     * Les vues à réchauffer : consultées dans le délai de rétention, les plus
     * récentes d'abord, au plus max_views. Les vues échues sont retirées.
     *
     * @return array<string, array{vue: array, user_id: string, vu_a: int}>
     */
    public function vuesARechauffer(): array
    {
        $limite = Carbon::now()->subHours((int) config('dashboard_kpi.retention_hours', 24))->getTimestamp();
        $vues = [];

        $this->modifierRegistre(function (array $registre) use ($limite, &$vues) {
            $registre = array_filter($registre, fn ($v) => ($v['vu_a'] ?? 0) >= $limite);
            $vues = $registre;

            return $registre;
        });

        uasort($vues, fn ($a, $b) => $b['vu_a'] <=> $a['vu_a']);

        return array_slice($vues, 0, (int) config('dashboard_kpi.max_views', 60), true);
    }

    public function oublierVue(string $cle): void
    {
        $this->modifierRegistre(function (array $registre) use ($cle) {
            unset($registre[$cle]);

            return $registre;
        });
    }

    private function cleEntree(array $vue, string $chemin): string
    {
        return self::ENTRY_PREFIX . $this->cleDeVue($vue) . ':' . $chemin;
    }

    private function modifierRegistre(callable $modifier): void
    {
        $this->store()->lock(self::LOCK_KEY, 10)->block(3, function () use ($modifier) {
            $registre = $this->store()->get(self::REGISTRY_KEY, []);
            // Pas d'expiration courte : la rétention est gérée à la lecture.
            $this->store()->put(self::REGISTRY_KEY, $modifier($registre), 7 * 24 * 3600);
        });
    }
}
