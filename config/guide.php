<?php

/**
 * ============================================================================
 *  CONFIGURATION DU GUIDE INTERACTIF
 * ============================================================================
 *
 * Le guide affiche des questions ciblées par PUBLIC. Ce fichier est la source
 * unique de vérité de la liste des publics : le schéma de base ne la connaît
 * pas, le résolveur (App\Support\GuideAudience) et l'écran de gestion la lisent
 * ici. Ajouter un public = une ligne de plus, nulle part ailleurs.
 *
 * La CLÉ (« COOPERATIVE ») est ce qu'on stocke en base et ce sur quoi on filtre ;
 * la VALEUR (« Coopérative ») est le libellé lisible affiché au gestionnaire.
 */
return [

    'audiences' => [
        'COOPERATIVE' => 'Coopérative (admin)',
        'ADG' => 'ADG',
    ],

];
