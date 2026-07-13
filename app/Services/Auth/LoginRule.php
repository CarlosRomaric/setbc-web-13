<?php

namespace App\Services\Auth;

use App\Models\User;

/**
 * ============================================================================
 *  QU'EST-CE QU'UNE « INTERFACE » ?
 * ============================================================================
 *
 * Une interface est un CONTRAT. Elle ne contient aucun code : elle dit
 * seulement « toute classe qui se déclare LoginRule DOIT savoir répondre à la
 * question denialFor($user) ». Le code qui utilise une LoginRule n'a donc pas
 * besoin de savoir laquelle il manipule : il sait juste qu'il peut lui poser
 * cette question.
 *
 * ----------------------------------------------------------------------------
 *  À QUOI ÇA SERT ICI ?
 * ----------------------------------------------------------------------------
 *
 * Une « règle de connexion » répond à une seule question :
 *
 *      « Cet utilisateur, dont le mot de passe est DÉJÀ vérifié, a-t-il le
 *        droit d'entrer dans l'espace d'administration ? »
 *
 * Attention à bien distinguer les deux étapes, on les confond souvent :
 *
 *   1. AUTHENTIFICATION = « es-tu bien celui que tu prétends être ? »
 *      (c'est le mot de passe ; c'est Laravel qui s'en charge)
 *   2. AUTORISATION     = « maintenant qu'on sait qui tu es, as-tu le droit
 *      d'être ici ? » (compte désactivé ? coopérative fermée ? mauvais rôle ?)
 *
 * Les LoginRule s'occupent UNIQUEMENT de l'étape 2.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI SE DONNER CE MAL PLUTÔT QUE D'ÉCRIRE DES « if » ?
 * ----------------------------------------------------------------------------
 *
 * Avant, le contrôleur enchaînait les `if` : un `if` par motif de refus. Pour
 * ajouter un motif, il fallait ROUVRIR la méthode login() et la modifier — donc
 * risquer de casser la connexion de tout le monde à chaque nouveau besoin.
 *
 * Avec ce contrat, ajouter un motif = créer UNE nouvelle classe et l'inscrire
 * dans AppServiceProvider. Ni LoginGuard ni le contrôleur ne bougent.
 *
 * C'est ce que les développeurs appellent le « O » de SOLID (Open/Closed) :
 * le code doit être OUVERT à l'extension (on peut ajouter des comportements)
 * mais FERMÉ à la modification (sans réécrire l'existant).
 */
interface LoginRule
{
    /**
     * Cet utilisateur doit-il être refusé ?
     *
     * Convention de retour (importante, tout le reste en dépend) :
     *   - on renvoie un LoginDenial  => l'utilisateur est REFUSÉ, et l'objet
     *     porte le message à lui afficher ;
     *   - on renvoie null            => cette règle n'a rien à redire, on peut
     *     passer à la règle suivante.
     *
     * Le « ? » devant LoginDenial signifie « soit un LoginDenial, soit null ».
     */
    public function denialFor(User $user): ?LoginDenial;
}
