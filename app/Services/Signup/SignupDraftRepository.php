<?php

namespace App\Services\Signup;

/**
 * ============================================================================
 *  LE « BROUILLON » D'INSCRIPTION D'UNE COOPÉRATIVE
 * ============================================================================
 *
 * L'inscription d'une coopérative se fait en DEUX étapes, sur deux pages :
 *
 *      Étape 1 : infos de la coopérative (matricule, nom, documents...)
 *      Étape 2 : infos des personnes (gérant, président...)
 *
 * Problème : entre les deux, il faut bien stocker QUELQUE PART ce que
 * l'utilisateur a saisi à l'étape 1. On ne peut pas l'enregistrer en base : la
 * demande n'est pas complète, et elle ne le sera peut-être jamais (l'utilisateur
 * peut abandonner en cours de route).
 *
 * On garde donc un BROUILLON temporaire, qui expire tout seul au bout de 24 h.
 * Dans SETBC, ce brouillon vit dans Redis (une base « clé -> valeur » très
 * rapide, qui sait faire expirer ses données automatiquement).
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI UNE INTERFACE, ET NON DIRECTEMENT DU CODE REDIS ?
 * ----------------------------------------------------------------------------
 *
 * C'est LA question importante de ce fichier. Trois raisons :
 *
 * 1. ON PEUT TESTER SANS REDIS.
 *    Avant, le contrôleur appelait « Redis::get(...) » directement. Résultat :
 *    impossible de tester l'inscription sans un vrai serveur Redis qui tourne.
 *    Maintenant, les tests fournissent une AUTRE implémentation de ce même
 *    contrat, qui range simplement les brouillons dans un tableau PHP en
 *    mémoire (voir tests/Support/ArraySignupDraftRepository.php). Le contrôleur
 *    n'y voit que du feu : il ne connaît que le contrat, pas Redis.
 *
 * 2. LE SECRET DE LA CLÉ RESTE ENFERMÉ ICI.
 *    Dans Redis, un brouillon est rangé sous la clé « formCoop:CI-1234 ». Ce
 *    préfixe « formCoop: » traînait auparavant un peu partout — jusque dans le
 *    JavaScript du formulaire ! Et c'était précisément la CAUSE d'un vrai bug :
 *    le contrôle « cette coopérative est-elle déjà inscrite ? » cherchait en
 *    base un matricule nommé « formCoop:CI-1234 », qui n'existe évidemment pas.
 *    Désormais, une seule classe connaît ce préfixe, et le reste du code ne
 *    manipule QUE le matricule nu (« CI-1234 »).
 *
 * 3. ON POURRAIT CHANGER DE TECHNOLOGIE SANS RIEN CASSER.
 *    Si demain on remplaçait Redis par autre chose, on écrirait une nouvelle
 *    classe respectant ce même contrat. Le contrôleur, lui, ne changerait pas
 *    d'une ligne.
 *
 * Le nom savant de ce principe est le « D » de SOLID (Dependency Inversion) :
 * on dépend d'une IDÉE (« je sais ranger et retrouver un brouillon »), pas d'un
 * OUTIL précis (« j'appelle Redis »).
 */
interface SignupDraftRepository
{
    /**
     * Range (ou remplace) le brouillon de cette coopérative.
     *
     * @param string $matricule Le matricule NU, ex. « CI-1234 » — jamais préfixé.
     * @param array  $data      Tout ce qui a été saisi à l'étape 1.
     */
    public function save(string $matricule, array $data): void;

    /**
     * Retrouve le brouillon de cette coopérative.
     *
     * @return array|null null si le brouillon n'existe pas, ou s'il a expiré.
     */
    public function find(string $matricule): ?array;

    /** Ce brouillon existe-t-il ? (Plus léger que find() quand on veut juste savoir.) */
    public function exists(string $matricule): bool;

    /** Jette le brouillon. On appelle ça une fois l'inscription vraiment enregistrée. */
    public function delete(string $matricule): void;
}
