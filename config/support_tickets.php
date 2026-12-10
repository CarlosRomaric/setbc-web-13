<?php

/*
 * Listes de valeurs du formulaire « Nouveau ticket » du back-office
 * (/support-tickets/visualization). Elles reprennent les valeurs saisies par
 * l'application mobile Support Call center : les garder alignées avec elle,
 * sinon les graphiques par motif / fonction se scindent en doublons.
 *
 * Les délégations régionales et les coopératives viennent de la base
 * (tables delegations et agribusinesses), pas d'ici.
 */

return [

    'call_types' => [
        'incoming' => 'Entrant',
        'outgoing' => 'Sortant',
        'missed' => 'Manqué',
    ],

    'statuses' => [
        'pending' => 'En attente',
        'done' => 'Terminé',
    ],

    'canaux_contact' => [
        'Appel',
        'WhatsApp',
        'SMS',
        'Mail',
    ],

    'fonctions_appelant' => [
        'Directeur de coopérative',
        'PCA',
        'Délégué',
        'Gestionnaire de chargement',
        'Magasinier',
        'Producteur',
        'Agent CCC',
        'Animateur PUSH',
        'Autres',
    ],

    // Fonctions rattachées à une coopérative : pour elles, la coopérative (et
    // son matricule SCxxxxxx) est obligatoire. Pour les autres, les deux
    // champs sont masqués dans le formulaire et facultatifs côté serveur.
    'fonctions_cooperative' => [
        'Directeur de coopérative',
        'Délégué',
        'Gestionnaire de chargement',
        'Magasinier',
    ],

    'domaines_resolution' => [
        'SUPPORT SETBC',
        'IT SETBC',
        'BO SETBC',
        'SUPPORT PUSH',
        'BO PUSH',
        'NOVA',
        'BO CCC',
        'CRC DOP',
    ],

    'motifs_appel' => [
        'Réinitialisation mot de passe utilisateur',
        'Conformité Scoop',
        'Mise à jour limite transactionnelle producteur',
        'Validation compte délégué',
        'Anomalies Chargement',
        'Anomalies KYC',
        'Anomalies Scellé',
        'Demande d\'information',
        'Demande d\'accès',
        'Demande de numéro de rechargement',
        'Échec de paiement sur carte CCC',
        'Échec retrait DAB/POS',
        'Échec rechargement hors carte CCC',
        'Échec enregistrement producteur',
        'Échec création compte de coopérative',
        'Problème synchronisation données',
        'Échec de connexion',
        'Problème de paiement',
        'Problème d\'appareil',
        'Problème impression reçu',
        'Formation utilisateur',
        'Parcours SETBC',
        'Incohérence BO SETBC',
        'Matricule producteur introuvable',
        'Mise à jour identifiant de connexion',
        'Mise à jour numéro de téléphone',
        'Mise à jour de matricule',
        'Mise à jour application mobile',
        'Statut paiement',
        'Déverrouillage TPE',
        'Blocage compte utilisateur',
        'Configuration terminal POS',
        'Activation de service',
        'Audit des transactions',
        'Transfert erroné',
        'Débit compte SETBC',
        'Doublon de transaction',
        'Réclamation',
        'Réclamation Achat',
        'Assistance',
        'Autres requêtes SETBC',
    ],

    // Pièces jointes : mêmes limites que l'API mobile.
    'attachments' => [
        'mimes' => 'jpeg,png,jpg,gif,pdf,doc,docx',
        'max_kb' => 10240,
        'max_files' => 5,
    ],

    /*
     * Comptes autorisés sur l'API /api/v1/support-tickets (application Support
     * Call center), en plus des développeurs. Identifiants users.id séparés par
     * des virgules dans SUPPORT_TICKET_AGENT_IDS. Vide : développeurs seulement.
     */
    'agent_user_ids' => array_values(array_filter(array_map('trim', explode(',', (string) env('SUPPORT_TICKET_AGENT_IDS', ''))))),

];
