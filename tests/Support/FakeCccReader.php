<?php

namespace Tests\Support;

use App\Services\Ccc\CccReader;

/**
 * Un faux référentiel du Conseil : tout vit dans des tableaux PHP.
 *
 * Le vrai lecteur passe par un serveur lié SQL Server, lui-même derrière un
 * VPN, et n'est joignable que depuis le serveur de production. Sans cette
 * doublure, aucun test de la reprise des agréments ne pourrait tourner — ni sur
 * un poste de développement (qui est sous MySQL), ni en intégration continue.
 *
 * Injection :
 *
 *     $this->app->instance(CccReader::class, new FakeCccReader());
 */
class FakeCccReader implements CccReader
{
    /** Horodatage d'agrément par défaut, postérieur au dépôt. */
    public const DATE_AGREMENT = '2026-08-31 13:11:33';

    /** @var array<int, array<string, mixed>> */
    public $agrements = [];

    /** @var array<string, array<string, mixed>> */
    public $operateurs = [];

    /** @var array<string, array<int, array<string, mixed>>> */
    public $gerants = [];

    public function agrementsCampagne(int $campagne): array
    {
        return array_values(array_filter($this->agrements, function ($a) use ($campagne) {
            return (int) $a['CAM_CODE'] === $campagne;
        }));
    }

    public function operateurs(array $codesOp): array
    {
        return array_intersect_key($this->operateurs, array_flip($codesOp));
    }

    public function gerants(array $codesOp, int $campagne): array
    {
        return array_intersect_key($this->gerants, array_flip($codesOp));
    }

    /**
     * Une demande DÉPOSÉE, que le Conseil n'a pas encore instruite.
     *
     * ⚠️ `validation_agrement` vaut 1 : ce n'est pas une coquille, c'est ce que
     * SYDORE écrit dès l'insertion de la demande. C'est précisément ce qui rend
     * cette colonne inutilisable comme critère — voir
     * CccAgrementState::estUnAgrementAccorde().
     */
    public function ajouterDemande(string $codeOp, array $surcharges = []): self
    {
        $this->agrements[] = $surcharges + [
            'Agrement_id' => "2026-{$codeOp}-2025",
            'CODE_OP' => $codeOp,
            'CAM_CODE' => 2026,
            'camp_encours' => 2025,
            'DATE_demande' => '2026-08-01 10:00:00',
            'validation_agrement' => 1,
            'date_agrement' => null,
            'control_agrem' => 0,
            'DELEG_ID' => 7,
            'CODE_DEPART' => '07001',
            'nbre_product' => 307,
        ];

        return $this;
    }

    /** Une demande instruite jusqu'au bout : l'agrément est ACCORDÉ. */
    public function ajouterAgrementAccorde(string $codeOp, array $surcharges = []): self
    {
        return $this->ajouterDemande($codeOp, $surcharges + [
            'control_agrem' => 1,
            'date_agrement' => self::DATE_AGREMENT,
        ]);
    }

    /** Le Conseil accorde l'agrément de la n-ième demande, entre deux passages. */
    public function accorder(int $index, string $quand = self::DATE_AGREMENT): self
    {
        $this->agrements[$index]['control_agrem'] = 1;
        $this->agrements[$index]['date_agrement'] = $quand;

        return $this;
    }

    /** Le Conseil revient sur un agrément : la date est effacée SUR PLACE. */
    public function retirerAgrement(int $index): self
    {
        $this->agrements[$index]['date_agrement'] = null;

        return $this;
    }

    /** Ajoute un opérateur complet, documents compris. */
    public function ajouterOperateur(string $codeOp, array $surcharges = []): self
    {
        $this->operateurs[$codeOp] = $surcharges + [
            'OP_ID' => 1,
            'CODE_OP' => $codeOp,
            'NOM_OP' => 'COOPERATIVE DE TEST',
            'SIGLE' => 'CDT',
            'REPRESENTANT' => 'KOUASSI Jean Baptiste',
            'FONCTION' => 'PCA',
            'ADRESSE' => 'Adresse de test',
            'CONTACT' => '0707070707',
            'DELEG_ID' => 7,
            'DEPT_ID' => 1,
            'CODE_DEPART' => '07001',
            'CODE_SP' => '0700101',
            'actif' => 1,
            'chem_rc' => 'rc.pdf',
            'chem_rc2' => null,
            'chem_dfe' => 'dfe.pdf',
            'chem_dfe1' => null,
            'chem_dfe2' => null,
            'chem_pi_rect' => 'pca-recto.jpg',
            'chem_pi_verso' => 'pca-verso.jpg',
            'chem_image' => 'photo.jpg',
        ];

        return $this;
    }

    /** Ajoute un gérant pour cet opérateur. */
    public function ajouterGerant(string $codeOp, array $surcharges = []): self
    {
        $this->gerants[$codeOp][] = $surcharges + [
            'CODE_OP' => $codeOp,
            'CAM_CODE' => 2026,
            'lien_actif' => 1,
            'gerant_actif' => 1,
            'date_lien' => '2026-01-15',
            'gerant_ID' => 'CI008917949',
            'NOM_gerant' => 'TRAORE',
            'PREN_gerant' => 'Awa',
            'TELEPHONE' => '0505050505',
            'email' => 'awa.traore@example.com',
            'NAT_PIECE' => 'CNI',
            'NUM_PIECE' => 'CI0123456789',
            'chem_image' => 'gerant-photo.jpg',
            'chem_pi_rect' => 'gerant-recto.jpg',
            'chem_pi_verso' => 'gerant-verso.jpg',
        ];

        return $this;
    }
}
