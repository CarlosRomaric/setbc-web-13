<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Qui entre dans Nova (/admin).
 *
 * ⚠️ AVANT (pentest V8) : une liste de noms d'utilisateur écrite en dur dans
 * NovaServiceProvider. Ajouter ou retirer quelqu'un demandait un déploiement,
 * et l'équipe support partageait un seul compte faute de mieux.
 *
 * MAINTENANT : la permission NOVA ACCES, portée par le rôle technique NOVA que
 * l'on coche, EN PLUS du rôle métier, sur l'écran « rôles » d'un utilisateur.
 * Un rôle dédié et non un rôle existant : en production, les comptes Nova sont
 * DEVELOPER (9 comptes) et ADMINISTRATEUR (19 comptes) ; donner la permission à
 * ces rôles aurait ouvert Nova à des comptes qui n'y avaient pas accès.
 */
class NovaAccess
{
    public const PERMISSION = 'NOVA ACCES';

    public const ROLE = 'NOVA';

    public static function allows(?User $user): bool
    {
        return $user !== null && Gate::forUser($user)->allows(self::PERMISSION);
    }

    /**
     * ⚠️ NOMS RÉSERVÉS (contre-revue appsec). Les portes sont déclarées d'après
     * le NOM des permissions et les écrans filtrent le rôle NOVA par son nom :
     * renommer « USER LISTE » en « NOVA ACCES », ou « NOVA » en un rôle proposé,
     * aurait ouvert Nova depuis le back-office. Ces noms ne se créent, ne se
     * renomment et ne se suppriment donc pas depuis l'interface.
     */
    public static function isReservedName(?string $name): bool
    {
        $name = mb_strtoupper(trim((string) $name));

        return in_array($name, [self::PERMISSION, self::ROLE], true);
    }

    /** Règle de validation : refuse un nom réservé. */
    public static function notReservedRule(): \Closure
    {
        return function ($attribute, $value, $fail) {
            if (self::isReservedName($value)) {
                $fail('Ce nom est réservé.');
            }
        };
    }
}
