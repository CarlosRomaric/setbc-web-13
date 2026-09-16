<?php

namespace App\Support;

/**
 * ============================================================================
 *  QUI PEUT CONSTITUER UN CHARGEMENT DEPUIS LES ACHATS (SANS SCAN)
 * ============================================================================
 *
 * Une seule permission, rattachée au départ au rôle ADG — le « Gestionnaire de
 * chargement » (voir ChargementDepuisAchatsPermissionSeeder) :
 *
 *   CHARGEMENT DEPUIS ACHATS -> le bouton « Constituer depuis les achats »,
 *                               l'écran de sélection et la validation.
 *
 * ⚠️ UNE PERMISSION À PART, ET NON « CHARGEMENT AJOUT ». Réutiliser la
 * permission de création aurait ouvert ce mode à TOUS les rôles qui créent déjà
 * des chargements, sans que personne ne l'ait décidé. Ici l'accès se donne
 * rôle par rôle, dans l'écran de gestion des rôles, sans redéploiement.
 *
 * ⚠️ CETTE CHAÎNE EST UN IDENTIFIANT EN BASE. Chaque ligne de la table
 * `permissions` devient un Gate au démarrage (AuthServiceProvider). La
 * renommer ici sans la renommer en base retirerait l'accès à tout le monde,
 * sans erreur visible : le bouton disparaîtrait, voilà tout.
 */
class ChargementDepuisAchatsAccess
{
    public const PERMISSION = 'CHARGEMENT DEPUIS ACHATS';

    /** Les permissions du module — lues par le seeder, pour qu'il n'en oublie aucune. */
    public const ALL = [
        self::PERMISSION,
    ];
}
