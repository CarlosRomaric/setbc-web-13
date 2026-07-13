<?php

namespace App\Services\Signup;

use Illuminate\Support\Facades\Redis;

/**
 * ============================================================================
 *  LA VRAIE IMPLÉMENTATION : LES BROUILLONS RANGÉS DANS REDIS
 * ============================================================================
 *
 * Le contrat SignupDraftRepository dit CE QU'IL FAUT SAVOIR FAIRE (ranger,
 * retrouver, supprimer un brouillon). Cette classe-ci dit COMMENT on le fait
 * concrètement : avec Redis.
 *
 * C'est celle qui est utilisée quand l'application tourne pour de vrai. Le
 * branchement « quand on demande le contrat, fournir cette classe » se fait dans
 * AppServiceProvider (cherchez-y la ligne avec « bind »).
 *
 * En test, on branche à la place un faux dépôt en mémoire — et rien d'autre ne
 * change dans l'application.
 *
 * ----------------------------------------------------------------------------
 *  C'EST LA SEULE CLASSE DE TOUT LE PROJET À CONNAÎTRE CES DEUX SECRETS :
 * ----------------------------------------------------------------------------
 *      - le préfixe des clés Redis  (« formCoop: »)
 *      - la durée de vie du brouillon (24 heures)
 *
 * Si ces deux informations fuient ailleurs dans le code, on retombe exactement
 * dans le bug qu'on vient de corriger. Elles restent donc enfermées ici.
 */
class RedisSignupDraftRepository implements SignupDraftRepository
{
    /**
     * Pourquoi préfixer les clés ? Parce que Redis est un grand sac commun,
     * partagé par toute l'application (files d'attente, cache, sessions...).
     * Ranger le brouillon sous « CI-1234 » tout court risquerait d'écraser une
     * donnée d'un autre morceau du code. « formCoop:CI-1234 » lève l'ambiguïté.
     */
    private const PREFIX = 'formCoop:';

    /**
     * Durée de vie du brouillon, en SECONDES : 86 400 s = 24 h.
     *
     * Passé ce délai, Redis supprime la donnée TOUT SEUL. C'est précieux : sans
     * ça, il faudrait écrire quelque part un ménage périodique pour éliminer les
     * inscriptions abandonnées en cours de route.
     */
    private const TTL_SECONDS = 86400;

    /** Fabrique la clé Redis à partir du matricule. Le seul endroit où le préfixe est collé. */
    private function key(string $matricule): string
    {
        return self::PREFIX . $matricule;
    }

    public function save(string $matricule, array $data): void
    {
        // setex = « SET avec EXpiration ». En un seul appel, Redis enregistre la
        // valeur ET programme sa suppression automatique dans 24 h.
        //
        // json_encode transforme le tableau PHP en texte, car Redis ne sait
        // stocker que du texte. C'est find() qui fera la transformation inverse.
        Redis::setex($this->key($matricule), self::TTL_SECONDS, json_encode($data));
    }

    public function find(string $matricule): ?array
    {
        $payload = Redis::get($this->key($matricule));

        // Rien trouvé : soit ce brouillon n'a jamais existé, soit les 24 h sont
        // écoulées et Redis l'a effacé. Pour l'appelant, c'est pareil : null.
        if (empty($payload)) {
            return null;
        }

        // On refait le chemin inverse : le texte redevient un tableau PHP.
        // Le « true » en 2e argument demande un tableau (sinon on obtiendrait un
        // objet, et le reste du code s'attend à un tableau).
        $draft = json_decode($payload, true);

        // Ceinture et bretelles : si la donnée stockée était corrompue,
        // json_decode renvoie null (et non un tableau). On préfère répondre
        // « pas de brouillon » plutôt que laisser filer une valeur douteuse qui
        // ferait planter le code appelant plus loin, dans un endroit obscur.
        return is_array($draft) ? $draft : null;
    }

    public function exists(string $matricule): bool
    {
        // Redis::exists renvoie un nombre (0 ou 1) et non un booléen.
        // Le « (bool) » convertit : 0 devient false, 1 devient true.
        return (bool) Redis::exists($this->key($matricule));
    }

    public function delete(string $matricule): void
    {
        Redis::del($this->key($matricule));
    }
}
