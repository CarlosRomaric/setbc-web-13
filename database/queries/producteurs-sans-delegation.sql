-- ===========================================================================
--  PRODUCTEURS SANS DÉLÉGATION RÉGIONALE — REQUÊTES DE CONSTAT, LECTURE SEULE
-- ===========================================================================
--
--  Ces quatre requêtes ne contiennent QUE des SELECT. Aucune écriture, aucune
--  modification de structure. Elles peuvent être exécutées sur la production
--  sans précaution particulière autre que l'horaire.
--
--  Elles sont écrites pour être valides à la fois sur SQL Server (qualité et
--  production) et sur MySQL (développement) : pas de TOP, pas de LIMIT, pas de
--  fonction propre à un moteur.
--
-- ---------------------------------------------------------------------------
--  COMMENT LE LIEN EST FAIT — ET POURQUOI IL PEUT SE ROMPRE
-- ---------------------------------------------------------------------------
--
--  Un producteur n'a PAS de clé étrangère vers sa délégation. La colonne
--  `farmers.delegation` est un simple varchar qui contient le NOM de la
--  délégation (« ABENGOUROU », « DALOA »…), et le rapprochement se fait sur
--  `delegations.delegation_name` :
--
--      Delegation::farmers() = hasMany(Farmer, 'delegation', 'delegation_name')
--
--  Un lien par le nom et non par l'identifiant se casse de DEUX façons
--  différentes, qu'il faut compter séparément :
--
--    1. LA COLONNE EST VIDE — NULL, chaîne vide, ou uniquement des espaces.
--       Le producteur n'est rattaché à rien.
--
--    2. LA COLONNE CONTIENT UN NOM QUI N'EXISTE PAS au référentiel : faute de
--       frappe, ancien libellé, délégation renommée depuis. Le producteur
--       SEMBLE rattaché — l'écran affiche un texte — mais aucune jointure ne
--       remonte, et il disparaît de tout rapport filtré par délégation.
--
--  Le cas 2 est le plus coûteux à ignorer : il ne se voit pas à l'œil nu.
--  C'est pourquoi la requête 1 les compte à part et la requête 4 les liste.
--
-- ---------------------------------------------------------------------------
--  LE RECOURS : LA DÉLÉGATION DE LA COOPÉRATIVE
-- ---------------------------------------------------------------------------
--
--  Contrairement au producteur, la coopérative est rattachée par un IDENTIFIANT
--  (`agribusinesses.delegation_id` → `delegations.id`). Quand un producteur n'a
--  pas de délégation mais que sa coopérative en a une, la valeur manquante est
--  donc déductible sans rien deviner. Les requêtes 2 et 3 affichent cette
--  délégation de recours : c'est elle qui dira si le chantier est réparable en
--  masse ou s'il faut instruire les cas un par un.
--
-- ---------------------------------------------------------------------------
--  DEUX PRÉCAUTIONS D'ÉCRITURE
-- ---------------------------------------------------------------------------
--
--  ⚠️ LES ESPACES COMPTENT. Une colonne contenant un ou plusieurs espaces n'est
--  ni NULL ni égale à '' : sans LTRIM(RTRIM(...)), ces lignes passent pour
--  renseignées. C'est le cas typique d'un import.
--
--  ⚠️ `farmers.kyc` SE COMPARE EN CHAÎNE, JAMAIS EN ENTIER. La colonne est du
--  texte et la production contient des lignes valant LITTÉRALEMENT '(NULL)'.
--  Comparer à un entier force SQL Server à convertir toute la colonne et la
--  requête tombe avant d'avoir lu une ligne :
--
--      SQLSTATE[22018] Conversion failed when converting the nvarchar
--      value '(NULL)' to data type int.
--
--  Ici kyc n'est que RESTITUÉ, jamais filtré — mais si vous ajoutez un filtre,
--  gardez les quotes : kyc = '-2' et non kyc = -2.
--
-- ===========================================================================


-- ---------------------------------------------------------------------------
--  REQUÊTE 1 — SYNTHÈSE : COMBIEN, ET DE QUEL TYPE
-- ---------------------------------------------------------------------------
--  À exécuter en premier : elle donne la volumétrie en une ligne et distingue
--  les deux ruptures de lien décrites plus haut. Les trois derniers nombres
--  s'additionnent pour donner le total.
-- ---------------------------------------------------------------------------

SELECT
    COUNT(*) AS producteurs_total,

    SUM(CASE
            WHEN f.delegation IS NULL OR LTRIM(RTRIM(f.delegation)) = ''
            THEN 1 ELSE 0
        END) AS sans_delegation,

    SUM(CASE
            WHEN f.delegation IS NOT NULL
             AND LTRIM(RTRIM(f.delegation)) <> ''
             AND NOT EXISTS (
                    SELECT 1 FROM delegations d
                    WHERE LTRIM(RTRIM(d.delegation_name)) = LTRIM(RTRIM(f.delegation))
                 )
            THEN 1 ELSE 0
        END) AS delegation_inconnue_au_referentiel,

    SUM(CASE
            WHEN f.delegation IS NOT NULL
             AND LTRIM(RTRIM(f.delegation)) <> ''
             AND EXISTS (
                    SELECT 1 FROM delegations d
                    WHERE LTRIM(RTRIM(d.delegation_name)) = LTRIM(RTRIM(f.delegation))
                 )
            THEN 1 ELSE 0
        END) AS delegation_valide
FROM farmers f;


-- ---------------------------------------------------------------------------
--  REQUÊTE 2 — LA LISTE DEMANDÉE : LES PRODUCTEURS SANS DÉLÉGATION
-- ---------------------------------------------------------------------------
--  C'est la requête à exporter. Elle couvre LES DEUX ruptures de lien, et la
--  colonne `motif` dit laquelle s'applique à chaque ligne.
--
--  `delegation_de_la_cooperative` est la valeur de recours : quand elle est
--  renseignée, la ligne est réparable sans enquête.
-- ---------------------------------------------------------------------------

SELECT
    f.identifier                        AS matricule_producteur,
    f.lastname                          AS nom,
    f.firstname                         AS prenoms,
    f.phone                             AS telephone,
    f.kyc,
    f.departement,
    f.sub_prefecture                    AS sous_prefecture,
    f.delegation                        AS delegation_portee_par_le_producteur,
    a.reference                         AS reference_cooperative,
    a.sigle                             AS sigle_cooperative,
    dcoop.delegation_name               AS delegation_de_la_cooperative,
    f.created_at                        AS cree_le,
    CASE
        WHEN f.delegation IS NULL OR LTRIM(RTRIM(f.delegation)) = ''
        THEN 'colonne vide'
        ELSE 'nom absent du referentiel'
    END                                 AS motif
FROM farmers f
LEFT JOIN agribusinesses a
       ON a.id = f.agribusiness_id
LEFT JOIN delegations dcoop
       ON dcoop.id = a.delegation_id
WHERE
    f.delegation IS NULL
 OR LTRIM(RTRIM(f.delegation)) = ''
 OR NOT EXISTS (
        SELECT 1 FROM delegations d
        WHERE LTRIM(RTRIM(d.delegation_name)) = LTRIM(RTRIM(f.delegation))
    )
ORDER BY
    a.reference,
    f.lastname,
    f.firstname;


-- ---------------------------------------------------------------------------
--  REQUÊTE 3 — RÉPARTITION PAR COOPÉRATIVE : OÙ EST LE CHANTIER
-- ---------------------------------------------------------------------------
--  Dit si le problème est diffus (quelques producteurs partout) ou concentré
--  sur quelques coopératives — deux situations qui n'appellent pas le même
--  traitement. La dernière colonne indique si la délégation de recours existe.
-- ---------------------------------------------------------------------------

SELECT
    a.reference                 AS reference_cooperative,
    a.sigle                     AS sigle_cooperative,
    a.departement               AS departement_cooperative,
    dcoop.delegation_name       AS delegation_de_la_cooperative,
    COUNT(*)                    AS producteurs_sans_delegation
FROM farmers f
LEFT JOIN agribusinesses a
       ON a.id = f.agribusiness_id
LEFT JOIN delegations dcoop
       ON dcoop.id = a.delegation_id
WHERE
    f.delegation IS NULL
 OR LTRIM(RTRIM(f.delegation)) = ''
 OR NOT EXISTS (
        SELECT 1 FROM delegations d
        WHERE LTRIM(RTRIM(d.delegation_name)) = LTRIM(RTRIM(f.delegation))
    )
GROUP BY
    a.reference,
    a.sigle,
    a.departement,
    dcoop.delegation_name
ORDER BY
    COUNT(*) DESC;


-- ---------------------------------------------------------------------------
--  REQUÊTE 4 — LES LIBELLÉS ORPHELINS, UN PAR LIGNE
-- ---------------------------------------------------------------------------
--  Les valeurs présentes chez des producteurs mais absentes du référentiel.
--  Très courte en principe : si elle renvoie « DALOA » avec un espace final ou
--  une casse différente, le correctif est une mise à jour de libellé et non un
--  rattachement producteur par producteur.
-- ---------------------------------------------------------------------------

SELECT
    f.delegation    AS libelle_porte_par_les_producteurs,
    COUNT(*)        AS producteurs_concernes
FROM farmers f
WHERE
    f.delegation IS NOT NULL
AND LTRIM(RTRIM(f.delegation)) <> ''
AND NOT EXISTS (
        SELECT 1 FROM delegations d
        WHERE LTRIM(RTRIM(d.delegation_name)) = LTRIM(RTRIM(f.delegation))
    )
GROUP BY f.delegation
ORDER BY COUNT(*) DESC;
