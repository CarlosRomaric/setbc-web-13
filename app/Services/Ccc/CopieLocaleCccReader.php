<?php

namespace App\Services\Ccc;

use Illuminate\Support\Facades\DB;

/**
 * ============================================================================
 *  LE RÉFÉRENTIEL DU CONSEIL, LU DANS UNE COPIE LOCALE
 * ============================================================================
 *
 * Même contrat que LinkedServerCccReader, mais les données sont lues dans deux
 * bases MySQL locales — `sicops` et `sydore` — recopiées depuis le Conseil par
 * scripts/ccc-backup/.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI CETTE TROISIÈME IMPLÉMENTATION
 * ----------------------------------------------------------------------------
 *
 * Il en existait deux : celle qui passe par le serveur lié, et celle qui ne
 * renvoie rien. Autrement dit, sur un poste de développement, la reprise des
 * agréments ne pouvait ÊTRE QUE inerte — impossible de la voir travailler.
 *
 * Les doublures de tests, elles, ne suffisent pas : elles renvoient des données
 * que nous avons nous-mêmes écrites, donc propres. Elles ne contiennent ni les
 * matricules avec un espace en fin de valeur, ni les sigles de trente
 * caractères, ni les téléphones à huit chiffres — c'est-à-dire précisément ce
 * qui fait échouer un traitement en production.
 *
 * Cette classe donne le troisième terme qui manquait : des données RÉELLES,
 * en local, sans VPN, autant de fois qu'on veut.
 *
 * ----------------------------------------------------------------------------
 *  CE QU'ELLE N'EST PAS
 * ----------------------------------------------------------------------------
 *
 * ⚠️ Ce n'est pas un raccourci pour la production. La copie est un INSTANTANÉ,
 * et rien ne la rafraîchit toute seule : un agrément approuvé après la copie
 * n'y figure pas. Elle sert à mettre au point et à mesurer, jamais à décider.
 *
 * ⚠️ Les types diffèrent parfois de la production. Sur le serveur de test,
 * `CAM_GERANT_OP.date_creation` est une vraie date, alors qu'en production
 * c'est un texte « AAAAMMJJ ». Le lecteur du serveur lié convertit ; celui-ci
 * n'a rien à convertir. C'est normal : deux sources, deux implémentations.
 */
class CopieLocaleCccReader implements CccReader
{
    /** @var string Connexion Laravel qui atteint les deux bases copiées. */
    private $connexion;

    /** @var string Nom de la base contenant la copie de SICOPS. */
    private $sicops;

    /** @var string Nom de la base contenant la copie de SYDORE. */
    private $sydore;

    public function __construct(string $connexion, string $sicops, string $sydore)
    {
        $this->connexion = $connexion;
        $this->sicops = $sicops;
        $this->sydore = $sydore;
    }

    public function agrementsCampagne(int $campagne): array
    {
        $lignes = DB::connection($this->connexion)
            ->table($this->sydore.'.agrement_op')
            ->selectRaw('
                Agrement_id,
                RTRIM(CODE_OP)     AS CODE_OP,
                CAM_CODE,
                camp_encours,
                DATE_demande,
                validation_agrement,
                date_agrement,
                control_agrem,
                DELEG_ID,
                RTRIM(CODE_DEPART) AS CODE_DEPART,
                nbre_product
            ')
            ->where('CAM_CODE', $campagne)
            ->get();

        return $lignes->map(function ($l) {
            return (array) $l;
        })->all();
    }

    public function operateurs(array $codesOp): array
    {
        $codesOp = $this->nettoyer($codesOp);

        if ($codesOp === []) {
            return [];
        }

        // ⚠️ Jamais PHOTO : la colonne binaire ne sert à rien ici et pèse.
        // Le RTRIM n'est pas décoratif — certains CODE_OP portent réellement un
        // espace en fin de valeur, dans une colonne pourtant à longueur variable.
        $lignes = DB::connection($this->connexion)
            ->table($this->sicops.'.OPERATEURS')
            ->selectRaw('
                OP_ID,
                RTRIM(CODE_OP)       AS CODE_OP,
                RTRIM(NOM_OP)        AS NOM_OP,
                RTRIM(SIGLE)         AS SIGLE,
                RTRIM(REPRESENTANT)  AS REPRESENTANT,
                RTRIM(FONCTION)      AS FONCTION,
                RTRIM(ADRESSE)       AS ADRESSE,
                RTRIM(CONTACT)       AS CONTACT,
                Type_Ste_ID, TYPEOP_ID, DELEG_ID, DEPT_ID,
                RTRIM(LOC_ID)        AS LOC_ID,
                RTRIM(NUM_AGREMENT)  AS NUM_AGREMENT,
                actif,
                RTRIM(CODE_DEPART)   AS CODE_DEPART,
                RTRIM(CODE_SP)       AS CODE_SP,
                RTRIM(chem_image)    AS chem_image,
                RTRIM(chem_pi_rect)  AS chem_pi_rect,
                RTRIM(chem_pi_verso) AS chem_pi_verso,
                RTRIM(chem_dfe)      AS chem_dfe,
                RTRIM(chem_dfe1)     AS chem_dfe1,
                RTRIM(chem_dfe2)     AS chem_dfe2,
                RTRIM(chem_rc)       AS chem_rc,
                RTRIM(chem_rc2)      AS chem_rc2
            ')
            ->whereIn(DB::raw('RTRIM(CODE_OP)'), $codesOp)
            ->get();

        $resultat = [];

        foreach ($lignes as $ligne) {
            $resultat[$ligne->CODE_OP] = (array) $ligne;
        }

        return $resultat;
    }

    public function gerants(array $codesOp, int $campagne): array
    {
        $codesOp = $this->nettoyer($codesOp);

        if ($codesOp === []) {
            return [];
        }

        $lignes = DB::connection($this->connexion)
            ->table($this->sicops.'.CAM_GERANT_OP as cg')
            ->join($this->sicops.'.GERANT_OP as g', DB::raw('RTRIM(g.gerant_ID)'), '=', DB::raw('RTRIM(cg.gerant_ID)'))
            ->selectRaw('
                RTRIM(cg.CODE_OP)      AS CODE_OP,
                cg.CAM_CODE,
                cg.ACTIF               AS lien_actif,
                cg.date_creation       AS date_lien,
                RTRIM(g.gerant_ID)     AS gerant_ID,
                RTRIM(g.NOM_gerant)    AS NOM_gerant,
                RTRIM(g.PREN_gerant)   AS PREN_gerant,
                RTRIM(g.TELEPHONE)     AS TELEPHONE,
                RTRIM(g.email)         AS email,
                RTRIM(g.NAT_PIECE)     AS NAT_PIECE,
                RTRIM(g.NUM_PIECE)     AS NUM_PIECE,
                g.ACTIF                AS gerant_actif,
                RTRIM(g.chem_image)    AS chem_image,
                RTRIM(g.chem_pi_rect)  AS chem_pi_rect,
                RTRIM(g.chem_pi_verso) AS chem_pi_verso
            ')
            ->where('cg.CAM_CODE', $campagne)
            ->where(DB::raw('RTRIM(cg.gerant_ID)'), '<>', '0')
            ->whereIn(DB::raw('RTRIM(cg.CODE_OP)'), $codesOp)
            ->get();

        $resultat = [];

        foreach ($lignes as $ligne) {
            $resultat[$ligne->CODE_OP][] = (array) $ligne;
        }

        return $resultat;
    }

    /**
     * Écarte les codes vides et les doublons.
     *
     * Pas de liste blanche de caractères ici, contrairement au lecteur du
     * serveur lié : les valeurs partent en paramètres liés, donc aucune
     * concaténation de requête n'a lieu.
     *
     * @param array<int, string> $codes
     * @return array<int, string>
     */
    private function nettoyer(array $codes): array
    {
        return array_values(array_unique(array_filter(array_map('trim', $codes))));
    }
}
