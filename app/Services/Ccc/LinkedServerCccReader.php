<?php

namespace App\Services\Ccc;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * ============================================================================
 *  LECTURE DU RÉFÉRENTIEL DU CONSEIL, À TRAVERS LE SERVEUR LIÉ
 * ============================================================================
 *
 * On ne parle jamais à DATA-VM-2 directement. On parle au SQL Server de SETBC,
 * qui détient une définition de « serveur lié » pointant vers lui :
 *
 *     SETBC (SQL Server) ──serveur lié──▶ DATA-VM-2 ──▶ SICOPS / SYDORE
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI OPENQUERY PARTOUT, ET JAMAIS LE NOMMAGE À QUATRE PARTIES
 * ----------------------------------------------------------------------------
 *
 * On peut écrire « [SERVEUR].SICOPS.dbo.OPERATEURS » dans un FROM. C'est plus
 * lisible, et c'est un piège : avec cette écriture, SQL Server se réserve le
 * droit de RAPATRIER LA TABLE ENTIÈRE avant d'appliquer le WHERE. Sur 12 516
 * opérateurs, à travers un lien lent, pour en retenir trois.
 *
 * OPENQUERY, lui, envoie la requête telle quelle à la machine distante et ne
 * ramène que le résultat. Le filtre s'exécute là-bas. C'est la seule forme qui
 * tienne ses promesses sur un lien de cette nature.
 *
 * ----------------------------------------------------------------------------
 *  LE PRIX À PAYER : PLUS AUCUN PARAMÈTRE LIÉ
 * ----------------------------------------------------------------------------
 *
 * ⚠️ La requête distante voyage comme une CHAÎNE DE CARACTÈRES. On ne peut donc
 * pas y passer de paramètres liés — le « ? » habituel, qui met normalement à
 * l'abri des injections SQL, n'existe plus ici.
 *
 * D'où deux précautions, appliquées ensemble et jamais l'une sans l'autre :
 *
 *   1. tout code opérateur est confronté à une liste blanche de caractères
 *      (lettres et chiffres, dix au maximum) et REJETÉ s'il n'y correspond pas ;
 *   2. les apostrophes sont doublées, comme l'exige la syntaxe.
 *
 * Le premier point est le vrai rempart. Une valeur venue d'une base de données
 * n'est pas pour autant une valeur de confiance : elle a bien été saisie par
 * quelqu'un, quelque part.
 *
 * Et parce que l'argument d'OPENQUERY est un littéral plafonné à 8 000
 * caractères, les listes de codes sont découpées en lots.
 */
class LinkedServerCccReader implements CccReader
{
    /**
     * Taille des lots de codes opérateurs par requête.
     *
     * 200 codes de 8 caractères, apostrophes et virgules comprises, pèsent
     * ~2 400 caractères — très loin des 8 000 admis, avec de la marge pour le
     * reste de la requête.
     */
    private const LOT = 200;

    /** @var string Nom de la connexion à utiliser. */
    private $connexion;

    /** @var string Nom du serveur lié, tel que SQL Server le connaît. */
    private $serveurLie;

    public function __construct(string $connexion, string $serveurLie)
    {
        $this->connexion = $connexion;
        $this->serveurLie = $serveurLie;
    }

    public function agrementsCampagne(int $campagne): array
    {
        // La campagne est un entier natif PHP : aucune injection possible, mais
        // on la reformate quand même en entier pour que ce soit visible ici.
        $campagne = (int) $campagne;

        $distante = "
            SELECT Agrement_id,
                   RTRIM(CODE_OP)      AS CODE_OP,
                   CAM_CODE,
                   camp_encours,
                   DATE_demande,
                   validation_agrement,
                   date_agrement,
                   control_agrem,
                   DELEG_ID,
                   RTRIM(CODE_DEPART)  AS CODE_DEPART,
                   nbre_product
            FROM   SYDORE.dbo.agrement_op
            WHERE  CAM_CODE = {$campagne}
        ";

        return $this->interroger($distante);
    }

    public function operateurs(array $codesOp): array
    {
        $resultat = [];

        foreach ($this->lots($codesOp) as $lot) {
            // ⚠️ JAMAIS « SELECT * » sur OPERATEURS : sa colonne 18 (PHOTO) est
            // un LOB « image ». Un SELECT * la ferait traverser le lien pour
            // chaque opérateur, alors que personne ne s'en sert.
            $distante = "
                SELECT OP_ID,
                       RTRIM(CODE_OP)       AS CODE_OP,
                       RTRIM(NOM_OP)        AS NOM_OP,
                       RTRIM(SIGLE)         AS SIGLE,
                       RTRIM(REPRESENTANT)  AS REPRESENTANT,
                       RTRIM(FONCTION)      AS FONCTION,
                       RTRIM(ADRESSE)       AS ADRESSE,
                       RTRIM(CONTACT)       AS CONTACT,
                       Type_Ste_ID,
                       TYPEOP_ID,
                       DELEG_ID,
                       DEPT_ID,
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
                FROM   SICOPS.dbo.OPERATEURS
                WHERE  RTRIM(CODE_OP) IN ({$this->listeDeCodes($lot)})
            ";

            foreach ($this->interroger($distante) as $ligne) {
                $resultat[$ligne['CODE_OP']] = $ligne;
            }
        }

        return $resultat;
    }

    public function gerants(array $codesOp, int $campagne): array
    {
        $campagne = (int) $campagne;
        $resultat = [];

        foreach ($this->lots($codesOp) as $lot) {
            // La colonne gerant_ID de CAM_GERANT_OP n'est PAS fiable : elle est
            // tantôt vide, tantôt à « 0 ». Les deux cas se traitent différemment
            // et c'est tout l'objet de cette requête — on tente d'abord de
            // retrouver l'identifiant ailleurs (voir « RETROUVER L'IDENTIFIANT
            // QUE LA COLONNE A PERDU » plus bas), et ce n'est qu'à défaut que la
            // ligne est écartée.
            //
            // ⚠️ POURQUOI LE gerant_ID VIDE EST UN PIÈGE, ET PAS UN CAS LIMITE.
            //
            // GERANT_OP contient EXACTEMENT UNE ligne dont gerant_ID est vide —
            // une personne réelle, avec son téléphone et son adresse email.
            // CAM_GERANT_OP, elle, en contient 425 qui pointent vers ce vide
            // (50 en campagne 2024, 287 en 2025, 88 en 2026).
            //
            // Sans ce filtre, la jointure les apparie toutes à cette unique
            // ligne : 62 coopératives de la seule campagne 2026 se verraient
            // attribuer CE gérant-là, en silence, avec l'air d'une donnée
            // parfaitement normale. Et comme pousserEtNotifier() envoie les
            // identifiants au téléphone ET à l'email du gérant, cette personne
            // recevrait les accès de coopératives qui ne sont pas les siennes.
            //
            // Constaté en production le 2026-09-07, avant qu'aucune demande
            // n'ait été créée par cette voie.
            //
            // ----------------------------------------------------------------
            //  RETROUVER L'IDENTIFIANT QUE LA COLONNE A PERDU
            // ----------------------------------------------------------------
            //
            // La colonne gerant_ID de CAM_GERANT_OP est effacée sur les DEUX
            // TIERS des liens : 731 des 1 080 lignes de la campagne 2026 la
            // portent vide ou à « 0 ». S'en tenir à elle revient à ignorer 567
            // coopératives qui ont pourtant bel et bien un gérant désigné.
            //
            // Mais la clé primaire, elle, l'a gardé. `id_gerant_camp_op` est
            // composée à l'insertion sous la forme :
            //
            //      CODE_OP  -  <identifiant du gérant>  -  CAM_CODE
            //      SC010010 -  ACI001523108             -  2026
            //
            // On la découpe donc par les deux bouts. Par les DEUX BOUTS, et non
            // en coupant sur les tirets : l'identifiant est le numéro de pièce
            // d'identité, et il en contient lui-même (« 1194696/CGMA/CI »,
            // « 003439/21/CGM1/CI »). Compter les caractères depuis la gauche et
            // depuis la droite préserve ce qu'il y a au milieu, quoi qu'il
            // contienne.
            //
            // ⚠️ LA COLONNE GARDE LA PRIORITÉ quand elle est renseignée. Les
            // deux se contredisent parfois — clé « ...-18701614001016J-2026 »
            // contre colonne « 18701614001020 » — et c'est alors la colonne qui
            // porte la correction la plus récente. La clé n'est qu'un recours.
            //
            // Une clé qui ne suit pas ce format (21 lignes en 2026) ou dont le
            // segment du milieu est vide (84 lignes, « A02810108--2026 ») ne
            // donne rien : la ligne est écartée comme avant.
            //
            // ----------------------------------------------------------------
            //
            // Deux autres pièges sont neutralisés ici, à la source :
            //
            //   - CAM_GERANT_OP.date_creation est un texte « AAAAMMJJ » ; d'où le
            //     CONVERT(..., 112). Le NULLIF évite qu'une chaîne vide ne fasse
            //     échouer la conversion pour toute la requête ;
            //   - le gerant_ID VIDE, écarté des deux côtés de la jointure (voir
            //     l'avertissement plus haut).
            //
            // On filtre sur CAM_CODE et NON sur camp_encours : les deux colonnes
            // se contredisent parfois, et c'est CAM_CODE qui fait foi.
            $distante = "
                WITH liens AS (
                    SELECT cg.CODE_OP,
                           cg.CAM_CODE,
                           cg.ACTIF,
                           cg.date_creation,
                           CASE
                               WHEN RTRIM(ISNULL(cg.gerant_ID, '')) NOT IN ('', '0')
                                   THEN RTRIM(cg.gerant_ID)
                               WHEN RTRIM(cg.id_gerant_camp_op)
                                    LIKE RTRIM(cg.CODE_OP) + '-%-' + CAST(cg.CAM_CODE AS varchar(4))
                                   THEN LTRIM(RTRIM(SUBSTRING(
                                            RTRIM(cg.id_gerant_camp_op),
                                            LEN(RTRIM(cg.CODE_OP)) + 2,
                                            LEN(RTRIM(cg.id_gerant_camp_op))
                                                - LEN(RTRIM(cg.CODE_OP))
                                                - LEN(CAST(cg.CAM_CODE AS varchar(4))) - 2)))
                               ELSE NULL
                           END AS gerant_ID
                    FROM   SICOPS.dbo.CAM_GERANT_OP cg
                    WHERE  cg.CAM_CODE = {$campagne}
                      AND  RTRIM(cg.CODE_OP) IN ({$this->listeDeCodes($lot)})
                )
                SELECT RTRIM(l.CODE_OP)       AS CODE_OP,
                       l.CAM_CODE,
                       l.ACTIF                AS lien_actif,
                       CONVERT(date, NULLIF(RTRIM(l.date_creation), ''), 112) AS date_lien,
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
                FROM   liens l
                JOIN   SICOPS.dbo.GERANT_OP g
                       ON RTRIM(g.gerant_ID) = l.gerant_ID
                WHERE  l.gerant_ID > ''
                  AND  RTRIM(ISNULL(g.gerant_ID, '')) <> ''
            ";

            foreach ($this->interroger($distante) as $ligne) {
                $resultat[$ligne['CODE_OP']][] = $ligne;
            }
        }

        return $resultat;
    }

    /**
     * Envoie une requête au serveur distant et rend des tableaux associatifs.
     *
     * Les apostrophes de la requête distante doivent être doublées, puisqu'elle
     * voyage à l'intérieur d'un littéral SQL. C'est fait ici, une fois pour
     * toutes — les requêtes ci-dessus s'écrivent donc normalement, à l'exception
     * des littéraux qu'elles contiennent elles-mêmes (déjà doublés sur place).
     */
    private function interroger(string $requeteDistante): array
    {
        $litteral = str_replace("'", "''", trim($requeteDistante));

        $lignes = DB::connection($this->connexion)
            ->select("SELECT * FROM OPENQUERY([{$this->serveurLie}], '{$litteral}')");

        return array_map(function ($ligne) {
            return (array) $ligne;
        }, $lignes);
    }

    /**
     * Transforme des codes opérateurs en liste SQL sûre : 'SC070965','T1200022'.
     *
     * @param array<int, string> $codes
     * @throws InvalidArgumentException si un code sort de la liste blanche.
     */
    private function listeDeCodes(array $codes): string
    {
        $quotes = [];

        foreach ($codes as $code) {
            $code = trim((string) $code);

            // La liste blanche. C'est ELLE qui protège, pas le doublement des
            // apostrophes : un code opérateur est toujours alphanumérique, tout
            // le reste est soit une donnée corrompue, soit une tentative.
            if (!preg_match('/^[A-Za-z0-9]{1,10}$/', $code)) {
                throw new InvalidArgumentException("Code opérateur refusé : « {$code} »");
            }

            // Apostrophes SIMPLES : c'est interroger() qui les doublera, en
            // même temps que toutes celles de la requête. Les doubler ici aussi
            // en produirait quatre à l'arrivée, et SQL Server refuserait tout.
            $quotes[] = "'".$code."'";
        }

        return implode(',', $quotes);
    }

    /**
     * Découpe les codes en lots, sans doublon ni valeur vide.
     *
     * @param array<int, string> $codes
     * @return array<int, array<int, string>>
     */
    private function lots(array $codes): array
    {
        $codes = array_values(array_unique(array_filter(array_map('trim', $codes))));

        return $codes === [] ? [] : array_chunk($codes, self::LOT);
    }
}
