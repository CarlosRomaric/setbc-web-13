<?php

namespace App\Services\Ccc;

use App\Models\Certification;
use App\Models\CccLocalisation;
use App\Models\Delegation;
use App\Services\Signup\DemandeCooperative;

/**
 * ============================================================================
 *  FABRIQUER UNE DEMANDE À PARTIR DU RÉFÉRENTIEL DU CONSEIL
 * ============================================================================
 *
 * Ici se joue la traduction : d'un côté des lignes SICOPS et SYDORE, de l'autre
 * la trentaine de colonnes qu'attend `agribusiness_signs`.
 *
 * ----------------------------------------------------------------------------
 *  LA RÈGLE QUI GOUVERNE TOUT CE FICHIER : ON NE DEVINE JAMAIS
 * ----------------------------------------------------------------------------
 *
 * Chaque fois qu'une information manque ou n'est pas lisible, il y a deux
 * attitudes possibles :
 *
 *   a) inventer une valeur plausible et créer la demande quand même ;
 *   b) écarter la coopérative, en disant précisément pourquoi.
 *
 * Ce fichier choisit systématiquement (b) pour tout ce qui compte, et (a)
 * uniquement pour des champs sans conséquence, avec des valeurs qui SE VOIENT.
 *
 * Le raisonnement : une valeur inventée qui a l'air vraie ne sera jamais
 * corrigée, parce que personne ne la soupçonne. Un « 0 » dans « nombre de
 * sections » se remarque ; un numéro de téléphone inventé, non — et il ouvrira
 * un compte coopérative sur le téléphone d'un inconnu.
 *
 * Les motifs d'exclusion ne sont pas des échecs : ce sont des MESURES. Leur
 * décompte, en fin d'exécution, indique exactement ce qu'il reste à faire.
 */
class CccDemandeBuilder
{
    /** @var CccContactNormalizer */
    private $contacts;

    /** @var CccDocumentStore */
    private $documents;

    /**
     * Correspondances département, chargées une fois pour tout le lot.
     *
     * @var array<string, int>|null
     */
    private $localisations;

    /**
     * Délégations indexées par identifiant CCC (« 01 » -> uuid).
     *
     * @var array<string, string>|null
     */
    private $delegations;

    public function __construct(CccContactNormalizer $contacts, CccDocumentStore $documents)
    {
        $this->contacts = $contacts;
        $this->documents = $documents;
    }

    /**
     * @param array<string, mixed> $agrement  Ligne SYDORE agrement_op.
     * @param array<string, mixed> $operateur Ligne SICOPS OPERATEURS.
     * @param array<int, array<string, mixed>> $gerants Lignes GERANT_OP de la campagne.
     *
     * @throws CccIneligibleException dès qu'une information indispensable manque.
     */
    public function construire(array $agrement, array $operateur, array $gerants): DemandeCooperative
    {
        $matricule = strtoupper(trim((string) ($operateur['CODE_OP'] ?? '')));

        $this->verifierMatricule($matricule);

        if ((int) ($operateur['actif'] ?? 0) !== 1) {
            throw new CccIneligibleException('operateur_inactif');
        }

        $delegationId = $this->resoudreDelegation($operateur, $agrement);
        $departementId = $this->resoudreDepartement($operateur, $agrement);
        $gerant = $this->choisirLeGerant($gerants);

        // --- Téléphones -------------------------------------------------------
        //
        // Le téléphone du PCA sert d'identifiant Push ; celui du gérant devient
        // l'identifiant de connexion ET le mot de passe initial du compte
        // coopérative (voir ValidateCooperative). Aucun des deux ne se devine.
        $telPca = $this->contacts->premierMobile($operateur['CONTACT'] ?? null);

        if ($telPca === null) {
            throw new CccIneligibleException('telephone_pca_invalide');
        }

        $telGerant = $this->contacts->premierMobile($gerant['TELEPHONE'] ?? null);

        if ($telGerant === null) {
            throw new CccIneligibleException('telephone_gerant_invalide');
        }

        // ⚠️ On NE refuse PAS un PCA et un gérant qui partagent un numéro : les
        // règles « different:phone » de SignupStepTwoRequest sont commentées,
        // donc le formulaire humain l'autorise. L'automate doit produire des
        // demandes qu'un humain aurait pu déposer — ni plus strictes, ni plus
        // laxistes.

        // --- Emails -----------------------------------------------------------
        //
        // Celui du gérant reçoit vraiment les identifiants à la validation : il
        // doit être authentique. Celui du PCA n'existe nulle part chez le
        // Conseil et n'est utilisé nulle part en aval : on le fabrique.
        $emailGerant = $this->contacts->email($gerant['email'] ?? null);

        if ($emailGerant === null) {
            throw new CccIneligibleException('email_gerant_manquant');
        }

        $domaine = (string) config('ccc.emails.domaine_fabrique');
        $emailPca = $this->contacts->emailFabrique('pca', $matricule, $domaine);

        // Le formulaire exige deux adresses différentes. Si par extraordinaire
        // le gérant portait déjà l'adresse fabriquée, on décale celle du PCA.
        if ($emailPca === $emailGerant) {
            $emailPca = $this->contacts->emailFabrique('pca2', $matricule, $domaine);
        }

        // --- Identité du PCA --------------------------------------------------
        [$nomPca, $prenomsPca] = $this->decouperRepresentant((string) ($operateur['REPRESENTANT'] ?? ''));

        // --- Pièces justificatives -------------------------------------------
        $documents = $this->rangerLesDocuments($operateur, $gerant);

        $departementNom = optional(\App\Models\Departement::find($departementId))->name ?? '';

        return new DemandeCooperative([
            'matricule' => $matricule,
            'name' => $this->assainir((string) ($operateur['NOM_OP'] ?? ''), 100),
            'sigle' => $this->sigle((string) ($operateur['SIGLE'] ?? ''), (string) ($operateur['NOM_OP'] ?? '')),
            'delegation_id' => $delegationId,
            'departement' => (string) $departementId,
            'address' => $this->assainir((string) ($operateur['ADRESSE'] ?? ''), 100) ?: $departementNom,
            'area' => $this->assainir($departementNom, 50),
            'city' => $this->assainir($departementNom, 50),

            'name_pca' => $nomPca,
            'firstname_pca' => $prenomsPca,
            'phone_pca' => $telPca,
            'email_pca' => $emailPca,

            'managerlastname' => $this->assainir((string) ($gerant['NOM_gerant'] ?? ''), 50),
            'managerfistname' => $this->assainir((string) ($gerant['PREN_gerant'] ?? ''), 100),
            'phone' => $telGerant,
            'email' => $emailGerant,
            'type_piece_gerant' => $this->typePiece((string) ($gerant['NAT_PIECE'] ?? '')),

            'sections_number' => (string) config('ccc.defauts.sections_number'),
            'delegue_number' => (string) config('ccc.defauts.delegue_number'),
            'producers_number' => (string) ((int) ($agrement['nbre_product'] ?? 0)),
            'certification_id' => $this->certificationParDefaut(),
            'choice_bank' => json_encode([(string) config('ccc.defauts.banque')]),

            'origine' => DemandeCooperative::ORIGINE_CCC,
            'ccc_agrement_id' => (string) ($agrement['Agrement_id'] ?? ''),
        ] + $documents);
    }

    /**
     * Le matricule doit passer la MÊME expression que dans SignupStepOneRequest.
     *
     * Effet de bord heureux : le préfixe du code porte la nature de l'opérateur.
     * Les traiteurs et exportateurs ont des codes en « T… », qui ne peuvent pas
     * correspondre à « SC + 6 chiffres ». Le filtre « coopératives seulement »
     * est donc déjà contenu dans cette règle, sans avoir besoin du référentiel
     * TYPEOP_ID que notre compte ne peut de toute façon pas lire.
     */
    private function verifierMatricule(string $matricule): void
    {
        if ($matricule === '') {
            throw new CccIneligibleException('matricule_absent');
        }

        if (!preg_match((string) config('ccc.eligibilite.regex_matricule'), $matricule)) {
            throw new CccIneligibleException('matricule_hors_format');
        }

        if (in_array($matricule, (array) config('ccc.eligibilite.liste_noire'), true)) {
            throw new CccIneligibleException('sur_liste_noire');
        }
    }

    /** L'identifiant de délégation du Conseil est un entier ; le nôtre, « 01 ».. « 13 ». */
    private function resoudreDelegation(array $operateur, array $agrement): string
    {
        $delegId = $operateur['DELEG_ID'] ?? $agrement['DELEG_ID'] ?? null;

        if ($delegId === null || $delegId === '') {
            throw new CccIneligibleException('delegation_absente');
        }

        $identifiant = str_pad((string) (int) $delegId, 2, '0', STR_PAD_LEFT);

        if ($this->delegations === null) {
            $this->delegations = Delegation::pluck('id', 'identifier')->all();
        }

        if (!isset($this->delegations[$identifiant])) {
            throw new CccIneligibleException('delegation_inconnue');
        }

        return (string) $this->delegations[$identifiant];
    }

    /**
     * ⚠️ Champ BLOQUANT, et pas par excès de prudence.
     *
     * ValidateCooperative fait « Departement::find(...)->name » sans aucun garde
     * contre le null. Un département non résolu ne produirait donc pas un
     * message d'erreur, mais une erreur fatale au visage de l'agent qui valide.
     */
    private function resoudreDepartement(array $operateur, array $agrement): int
    {
        $code = trim((string) ($operateur['CODE_DEPART'] ?? $agrement['CODE_DEPART'] ?? ''));

        if ($code === '') {
            throw new CccIneligibleException('departement_absent');
        }

        if ($this->localisations === null) {
            $this->localisations = CccLocalisation::pluck('departement_id', 'code_depart')
                ->map(function ($id) {
                    return (int) $id;
                })
                ->all();
        }

        if (!isset($this->localisations[$code])) {
            throw new CccIneligibleException('departement_inconnu');
        }

        return $this->localisations[$code];
    }

    /**
     * Choisit le gérant de la campagne, et REFUSE de choisir au hasard.
     *
     * Un opérateur peut présenter plusieurs gérants pour une même campagne. On
     * préfère le lien actif et le gérant actif, puis le plus récent. Si
     * l'ambiguïté demeure, on écarte la coopérative : se tromper de gérant, ici,
     * c'est envoyer les identifiants de la coopérative à la mauvaise personne.
     *
     * @param array<int, array<string, mixed>> $gerants
     * @return array<string, mixed>
     */
    private function choisirLeGerant(array $gerants): array
    {
        if ($gerants === []) {
            throw new CccIneligibleException('gerant_introuvable');
        }

        $actifs = array_values(array_filter($gerants, function ($g) {
            return (int) ($g['lien_actif'] ?? 0) === 1 && (int) ($g['gerant_actif'] ?? 0) === 1;
        }));

        $retenus = $actifs !== [] ? $actifs : $gerants;

        if (count($retenus) > 1) {
            // Départage par la date de lien la plus récente, quand elle existe.
            usort($retenus, function ($a, $b) {
                return strcmp((string) ($b['date_lien'] ?? ''), (string) ($a['date_lien'] ?? ''));
            });

            $premiere = (string) ($retenus[0]['date_lien'] ?? '');
            $seconde = (string) ($retenus[1]['date_lien'] ?? '');

            if ($premiere === '' || $premiere === $seconde) {
                throw new CccIneligibleException('gerants_multiples');
            }
        }

        return $retenus[0];
    }

    /**
     * Découpe « KOUASSI Jean Baptiste » en nom et prénoms.
     *
     * ⚠️ C'est une HEURISTIQUE, pas une vérité : le Conseil ne stocke qu'un seul
     * champ « REPRESENTANT ». L'usage ivoirien place le nom de famille en tête,
     * ce qui est vrai la plupart du temps et faux parfois. C'est précisément le
     * genre de valeur que la colonne `origine` invite le back-office à relire.
     *
     * @return array{0:string, 1:string}
     */
    private function decouperRepresentant(string $representant): array
    {
        $representant = $this->assainir($representant, 150);

        if ($representant === '') {
            throw new CccIneligibleException('representant_absent');
        }

        $morceaux = preg_split('/\s+/', $representant);

        $nom = array_shift($morceaux);
        $prenoms = implode(' ', $morceaux);

        return [
            substr($nom, 0, 50),
            // Le formulaire rend les prénoms obligatoires ; un « - » visible vaut
            // mieux qu'un champ vide qu'on croirait perdu.
            substr($prenoms === '' ? '-' : $prenoms, 0, 100),
        ];
    }

    /** Le sigle n'accepte que des lettres, dix au maximum (règle du formulaire). */
    private function sigle(string $sigle, string $nom): string
    {
        $lettres = preg_replace('/[^A-Za-z]/', '', $sigle);

        if ($lettres === null || $lettres === '') {
            $lettres = preg_replace('/[^A-Za-z]/', '', $nom);
        }

        $lettres = strtoupper(substr((string) $lettres, 0, 10));

        return $lettres === '' ? 'COOP' : $lettres;
    }

    /** Ramène la nature de pièce du Conseil sur la liste du formulaire. */
    private function typePiece(string $nature): string
    {
        $nature = strtoupper(trim($nature));

        if ($nature === '') {
            return 'CNI';
        }

        if (strpos($nature, 'PASSE') !== false) {
            return 'passeport';
        }

        foreach (['CNI', 'PID-CEDEAO', 'ADI', 'CCC', 'CC', 'CR', 'PC'] as $connu) {
            if (strpos($nature, $connu) !== false) {
                return $connu;
            }
        }

        return 'CNI';
    }

    /** @return array<string, string> */
    private function rangerLesDocuments(array $operateur, array $gerant): array
    {
        // Le Conseil photographie le RC en deux pages et le DFE en trois : toutes
        // les pages vont dans un seul PDF, sinon Push reçoit une pièce tronquée.
        $rc = [$operateur['chem_rc'] ?? null, $operateur['chem_rc2'] ?? null];
        $dfe = [$operateur['chem_dfe'] ?? null, $operateur['chem_dfe1'] ?? null, $operateur['chem_dfe2'] ?? null];

        return [
            'photo_commercial_register' => $this->documents->rangerJustificatifMultiPages(
                $rc, 'commercial-register', 'photo_commercial_register'
            ),
            'photo_dfe' => $this->documents->rangerJustificatifMultiPages(
                $dfe, 'dfe', 'photo_dfe'
            ),
            'picture_front_identity_document_pca' => $this->documents->rangerObligatoire(
                $operateur['chem_pi_rect'] ?? null, 'piece-recto-identite-pca',
                CccDocumentStore::REGLE_IMAGE, 'picture_front_identity_document_pca'
            ),
            'picture_back_identity_document_pca' => $this->documents->rangerFacultatif(
                $operateur['chem_pi_verso'] ?? null, 'piece-verso-identite-pca',
                CccDocumentStore::REGLE_IMAGE, 'picture_back_identity_document_pca'
            ),
            'portrait_photo_manager' => $this->documents->rangerObligatoire(
                $gerant['chem_image'] ?? null, 'photo-portrait-manager',
                CccDocumentStore::REGLE_IMAGE, 'portrait_photo_manager'
            ),
            'picture_front_identity_document_manager' => $this->documents->rangerObligatoire(
                $gerant['chem_pi_rect'] ?? null, 'piece-recto-identite-manager',
                CccDocumentStore::REGLE_IMAGE, 'picture_front_identity_document_manager'
            ),
            'picture_back_identity_document_manager' => $this->documents->rangerFacultatif(
                $gerant['chem_pi_verso'] ?? null, 'piece-verso-identite-manager',
                CccDocumentStore::REGLE_IMAGE, 'picture_back_identity_document_manager'
            ),
        ];
    }

    /** La certification « aucune », ou la valeur vide que le formulaire emploie. */
    private function certificationParDefaut(): string
    {
        $nom = (string) config('ccc.defauts.certification');
        $certification = Certification::where('name', $nom)->first();

        return $certification === null ? '[""]' : json_encode([$certification->id]);
    }

    /**
     * Nettoie un texte libre venu du Conseil, et le tronque.
     *
     * ⚠️ CE NETTOYAGE N'EST PAS COSMÉTIQUE. AgribusinessSign::post construit le
     * corps JSON envoyé à Panelys PAR CONCATÉNATION DE CHAÎNES, sans échappement.
     * Une guillemet double, un antislash ou un retour à la ligne dans un nom de
     * coopérative produirait un JSON invalide, et l'appel échouerait en silence.
     *
     * Les champs saisis au formulaire sont relativement propres ; ceux d'un
     * référentiel rempli à la main sur des années le sont beaucoup moins.
     */
    private function assainir(string $texte, int $longueurMax): string
    {
        $texte = str_replace(['"', '\\'], '', $texte);
        $texte = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $texte);
        $texte = preg_replace('/\s+/u', ' ', (string) $texte);

        return trim(mb_substr((string) $texte, 0, $longueurMax));
    }
}
