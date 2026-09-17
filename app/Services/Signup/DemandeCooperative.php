<?php

namespace App\Services\Signup;

use InvalidArgumentException;

/**
 * ============================================================================
 *  UNE DEMANDE DE CRÉATION DE COOPÉRATIVE, PRÊTE À ÊTRE ENREGISTRÉE
 * ============================================================================
 *
 * Cet objet ne fait rien. Il TRANSPORTE — d'où son nom savant de « DTO »
 * (Data Transfer Object). Il contient exactement les valeurs qui finiront en
 * base dans `agribusiness_signs`, ni plus ni moins.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI CET OBJET EXISTE
 * ----------------------------------------------------------------------------
 *
 * Il y a désormais DEUX façons de créer une demande :
 *
 *   1. une coopérative remplit le formulaire public en deux étapes ;
 *   2. SETBC la fabrique tout seul à partir du référentiel du Conseil, quand
 *      l'agrément de campagne est accordé (voir App\Services\Ccc).
 *
 * La tentation naturelle serait d'écrire deux fois le code d'enregistrement —
 * une fois dans le contrôleur, une fois dans la commande. Ce serait une erreur
 * coûteuse : les deux copies divergeraient, et un jour une demande automatique
 * n'enverrait plus l'appel à Panelys que la demande humaine envoie encore.
 *
 * D'où ce point de convergence. Les deux chemins remplissent le MÊME objet, et
 * le passent au MÊME service (CooperativeSignupService). Il n'existe donc
 * qu'un seul endroit au monde où une demande s'écrit.
 *
 * ----------------------------------------------------------------------------
 *  LES FICHIERS SONT DÉJÀ SUR LE DISQUE
 * ----------------------------------------------------------------------------
 *
 * ⚠️ Les propriétés `photo_*` et `picture_*` contiennent des CHEMINS relatifs au
 * disque « public » (ex. « dfe/9f3a....png »), PAS des fichiers téléversés.
 *
 * C'est délibéré. Le formulaire reçoit des UploadedFile ; l'automate, lui, lit
 * des octets sur un partage réseau. Si ce DTO parlait d'UploadedFile, l'automate
 * devrait en fabriquer de faux pour rien. Chaque appelant range donc ses
 * fichiers COMME IL SAIT LE FAIRE, et ne transmet ici que le chemin obtenu.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI DES CHAMPS OBLIGATOIRES CONTRÔLÉS ICI
 * ----------------------------------------------------------------------------
 *
 * La validation des règles métier (format du matricule, unicité des numéros,
 * taille des images…) reste où elle est : dans les Form Requests pour le
 * formulaire, dans le constructeur de la demande pour l'automate. Ce qui est
 * contrôlé ci-dessous est autre chose — c'est le contrat de structure : « on ne
 * construit pas une demande sans matricule ». Un oubli de clé dans l'un des deux
 * appelants doit exploser tout de suite, à la construction, et pas trois écrans
 * plus loin sous la forme d'une colonne vide en base.
 */
class DemandeCooperative
{
    /**
     * Les clés qu'on refuse de voir manquer.
     *
     * Volontairement court : ce sont celles sans lesquelles la demande n'a aucun
     * sens et ne pourrait de toute façon pas être validée au back-office. Le
     * matricule identifie la coopérative ; le téléphone du gérant devient
     * l'identifiant de connexion du compte créé à la validation (voir
     * App\Nova\Actions\ValidateCooperative).
     */
    private const OBLIGATOIRES = ['matricule', 'name', 'delegation_id', 'phone', 'phone_pca'];

    /**
     * Les colonnes de `agribusiness_signs` que ce DTO sait porter, avec la valeur
     * retenue quand l'appelant ne la fournit pas.
     *
     * Cette liste EST le contrat. Une colonne absente d'ici ne sera jamais écrite
     * par le service, quel que soit l'appelant — c'est ce qui garantit que le
     * chemin automatique ne peut pas remplir en douce un champ que le formulaire
     * laisse vide.
     *
     * Les colonnes `delegue*` et « point focal » n'y figurent pas : seul l'ancien
     * API\RegisterController les enregistrait. Le formulaire web ne les affiche
     * plus du tout depuis le retrait du code mort de signup-step-2 : leur
     * balisage était commenté et aucune règle de validation ne les couvrait.
     * On ne réintroduit pas ici un comportement que le parcours réel a abandonné.
     *
     * @var array<string, string|null>
     */
    private const COLONNES = [
        // --- Coopérative (étape 1 du formulaire) ---
        'matricule' => '',
        'name' => '',
        'sigle' => '',
        'delegation_id' => null,
        'departement' => '',
        'address' => '',
        'area' => '',
        'city' => '',
        'photo_commercial_register' => '',
        'photo_dfe' => '',
        'certification_id' => '[""]',
        'choice_bank' => '[""]',
        'sections_number' => '',
        'producers_number' => '',
        'delegue_number' => '',
        'producers_file' => '',
        'sub_prefecture' => '',

        // --- PCA, président du conseil d'administration (étape 2) ---
        'name_pca' => '',
        'firstname_pca' => '',
        'phone_pca' => '',
        'email_pca' => '',
        'picture_front_identity_document_pca' => '',
        'picture_back_identity_document_pca' => '',

        // --- Gérant (étape 2) ---
        'managerlastname' => '',
        'managerfistname' => '',
        'phone' => '',
        'email' => '',
        'type_piece_gerant' => '',
        'portrait_photo_manager' => '',
        'picture_front_identity_document_manager' => '',
        'picture_back_identity_document_manager' => '',

        // --- Provenance (voir la migration add_origine_to_agribusiness_signs) ---
        'origine' => self::ORIGINE_FORMULAIRE,
        'ccc_agrement_id' => null,
    ];

    /** Saisie par un humain dans le formulaire public. */
    public const ORIGINE_FORMULAIRE = 'formulaire';

    /** Recopiée du référentiel du Conseil par la commande ccc:import-agrements. */
    public const ORIGINE_CCC = 'ccc';

    /** @var array<string, mixed> */
    private $donnees;

    /**
     * @param array<string, mixed> $donnees Colonnes à écrire, cf. self::COLONNES.
     *
     * @throws InvalidArgumentException si une clé obligatoire manque ou est vide,
     *                                  ou si une clé inconnue est fournie.
     */
    public function __construct(array $donnees)
    {
        // Une clé inconnue est presque toujours une faute de frappe — et une faute
        // de frappe silencieuse, ici, se traduit par une colonne vide en base que
        // personne ne remarquera avant la validation au back-office. Mieux vaut
        // refuser tout de suite. Le pluriel des noms de colonnes de cette table est
        // piégeux (« managerfistname » manque bel et bien son « r »).
        $inconnues = array_diff(array_keys($donnees), array_keys(self::COLONNES));
        if ($inconnues !== []) {
            throw new InvalidArgumentException(
                'Colonnes inconnues pour une demande de coopérative : '.implode(', ', $inconnues)
            );
        }

        foreach (self::OBLIGATOIRES as $cle) {
            if (!isset($donnees[$cle]) || $donnees[$cle] === '') {
                throw new InvalidArgumentException("La demande de coopérative n'a pas de « {$cle} ».");
            }
        }

        $this->donnees = $donnees + self::COLONNES;
    }

    /** Le matricule, seul identifiant lisible d'une demande avant son écriture. */
    public function matricule(): string
    {
        return (string) $this->donnees['matricule'];
    }

    /** Cette demande a-t-elle été fabriquée à partir du référentiel du Conseil ? */
    public function vientDuConseil(): bool
    {
        return $this->donnees['origine'] === self::ORIGINE_CCC;
    }

    /**
     * Les chemins de fichiers portés par cette demande, sans les vides.
     *
     * Sert au nettoyage : quand l'enregistrement échoue, l'appelant automatique
     * supprime les fichiers qu'il venait d'écrire plutôt que de les laisser
     * orpheliner sur le disque.
     *
     * @return array<int, string>
     */
    public function fichiers(): array
    {
        $colonnes = [
            'photo_commercial_register',
            'photo_dfe',
            'producers_file',
            'picture_front_identity_document_pca',
            'picture_back_identity_document_pca',
            'portrait_photo_manager',
            'picture_front_identity_document_manager',
            'picture_back_identity_document_manager',
        ];

        $chemins = [];
        foreach ($colonnes as $colonne) {
            if (!empty($this->donnees[$colonne])) {
                $chemins[] = (string) $this->donnees[$colonne];
            }
        }

        return $chemins;
    }

    /**
     * Les colonnes à écrire, prêtes pour le modèle.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->donnees;
    }
}
