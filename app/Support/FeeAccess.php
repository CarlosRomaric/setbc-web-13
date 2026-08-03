<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * ============================================================================
 *  QUI PEUT MODIFIER LE BARÈME DES FRAIS
 * ============================================================================
 *
 * Une seule question — « cet utilisateur peut-il gérer les frais ? » — posée à
 * TROIS endroits : le contrôleur qui ouvre la page, le composant tableau et le
 * formulaire en popup. D'où cette classe : une seule définition, aucune
 * divergence possible entre les trois.
 *
 * L'accès est piloté par une PERMISSION, attribuée aux rôles dans l'écran de
 * gestion des rôles — et non par un rôle écrit en dur. Un administrateur peut
 * donc confier la mise à jour des frais à qui il veut sans qu'on redéploie.
 *
 * ⚠️ Ce n'est pas un détail cosmétique : ces montants s'affichent à des milliers
 * de producteurs. Une valeur fausse, et c'est la parole de la coopérative qui est
 * en jeu sur le terrain.
 */
class FeeAccess
{
    /** Permission pour consulter ET modifier le barème des frais. */
    public const PERMISSION_MANAGE = 'FRAIS GESTION';

    /**
     * Cet utilisateur peut-il gérer les frais ?
     *
     * Gate::forUser plutôt que Gate::allows : la question doit pouvoir être posée
     * sur un utilisateur donné (dans un test, par exemple), pas seulement sur
     * celui qui est connecté.
     */
    public static function canManage(?User $user): bool
    {
        return $user !== null && Gate::forUser($user)->allows(self::PERMISSION_MANAGE);
    }
}
