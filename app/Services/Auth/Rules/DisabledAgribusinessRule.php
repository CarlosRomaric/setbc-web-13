<?php

namespace App\Services\Auth\Rules;

use App\Models\User;
use App\Services\Auth\LoginDenial;
use App\Services\Auth\LoginRule;

/**
 * ============================================================================
 *  RÈGLE : LA COOPÉRATIVE DE L'UTILISATEUR EST-ELLE ENCORE ACTIVE ?
 * ============================================================================
 *
 * Un utilisateur peut être rattaché à une coopérative (une « agribusiness »
 * dans le vocabulaire du code). Si cette coopérative est désactivée, alors TOUS
 * ses employés perdent l'accès — même si leur compte personnel, lui, est
 * parfaitement valide.
 *
 * Autrement dit : on ferme la porte de l'entreprise, pas celle du salarié.
 *
 * C'est la PREMIÈRE règle exécutée (voir l'ordre dans AppServiceProvider), et
 * ce n'est pas un hasard : elle est plus « large » que la suivante. Un compte
 * personnel actif dans une coopérative fermée doit être refusé au titre de la
 * coopérative, avec le message qui correspond.
 */
class DisabledAgribusinessRule implements LoginRule
{
    public const MESSAGE = 'Votre compte a été désactivé, merci de vous renseigner auprès de votre coopérative.';

    public function denialFor(User $user): ?LoginDenial
    {
        // Deux vérifications, et l'ordre compte :
        //
        //   1. isset($user->agribusiness) : cet utilisateur a-t-il seulement une
        //      coopérative ? Un administrateur national, par exemple, n'en a
        //      aucune — la relation vaut alors null. Sans ce test, la ligne
        //      suivante planterait avec « Attempt to read property on null ».
        //
        //   2. ->status == 0 : la coopérative existe, mais est-elle désactivée ?
        //      (0 = désactivée, 1 = active.)
        //
        // Ces deux conditions sont liées par « && » : si la première est fausse,
        // PHP n'évalue même pas la seconde. C'est ce qui nous protège du plantage.
        if (isset($user->agribusiness) && $user->agribusiness->status == 0) {
            return LoginDenial::halting(self::MESSAGE);
        }

        return null;
    }
}
