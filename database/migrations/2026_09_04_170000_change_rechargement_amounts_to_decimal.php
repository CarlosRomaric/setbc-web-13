<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  LES MONTANTS DE RECHARGEMENT PASSENT DE FLOAT À DECIMAL
 * ============================================================================
 *
 * ⚠️ FLOAT ARRONDIT L'ARGENT, ET SANS RIEN DIRE.
 *
 * « float » est un flottant SIMPLE PRÉCISION : environ 7 chiffres significatifs.
 * Au-delà, il ne peut plus représenter chaque entier, et arrondit au plus proche
 * qu'il sait écrire. Mesuré sur la base de développement, avant cette migration :
 *
 *     saisi 16 777 216  ->  enregistré 16 777 200     (-16 F)
 *     saisi 40 000 001  ->  enregistré 40 000 000      (-1 F)
 *     saisi 45 123 456  ->  enregistré 45 123 500     (+44 F)
 *     saisi 99 999 999  ->  enregistré 100 000 000     (+1 F)
 *
 * Aucune erreur n'est levée, aucun message n'apparaît, et l'écran réaffiche la
 * valeur arrondie comme si c'était celle qui avait été saisie. Une demande de
 * rechargement fausse de 44 F est indétectable.
 *
 * Le plafond de saisie du formulaire masquait le problème en pratique : on ne
 * pouvait pas dépasser 40 000 000. Ce plafond est retiré dans le même lot — d'où
 * l'urgence de cette migration, qui doit la PRÉCÉDER. Sans elle, lever la limite
 * revient à autoriser des montants plus grands, donc plus faux.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI decimal(15, 2)
 * ----------------------------------------------------------------------------
 *
 * C'est le type déjà retenu pour la monnaie ailleurs dans le projet — et en
 * particulier pour « total_rechargement » dans daily_statistics_cache, qui
 * agrège précisément ces montants. Deux types différents de part et d'autre
 * d'une somme, c'est un écart qui finit par apparaître.
 *
 * decimal est EXACT : il stocke des chiffres décimaux, pas une approximation
 * binaire. 15 chiffres dont 2 décimales portent jusqu'à 9 999 999 999 999,99 —
 * il n'y a donc plus de plafond au sens pratique du terme.
 *
 * ⚠️ CETTE MIGRATION NE RÉPARE PAS LE PASSÉ. Les demandes déjà enregistrées
 * au-dessus de ~16,7 millions portent une valeur déjà arrondie : la conversion
 * la recopie telle quelle. La valeur d'origine n'existe plus nulle part. Un
 * contrôle des lignes concernées est à faire à part, sur les pièces jointes.
 */
class ChangeRechargementAmountsToDecimal extends Migration
{
    /**
     * Les colonnes à convertir, avec leur définition SQL Server cible.
     *
     * ⚠️ La NULLABILITÉ doit être répétée : sur SQL Server, un « ALTER COLUMN »
     * qui ne dit rien rend la colonne NOT NULL. L'omettre sur « supply_amount »
     * ferait échouer la migration sur la première ligne à NULL — ou, pire,
     * passerait sur une table vide et casserait les insertions plus tard.
     */
    private const COLONNES = [
        'amount' => 'NUMERIC(15, 2) NOT NULL',
        'supply_amount' => 'NUMERIC(15, 2) NULL',
    ];

    public function up()
    {
        $this->convertir(self::COLONNES, function (Blueprint $table) {
            $table->decimal('amount', 15, 2)->change();
            $table->decimal('supply_amount', 15, 2)->nullable()->change();
        });
    }

    /**
     * Le retour arrière RÉINTRODUIT la perte de précision : repasser en float,
     * c'est ré-arrondir les montants au-delà de 16,7 millions. À n'utiliser que
     * si la migration elle-même pose problème, jamais par confort.
     */
    public function down()
    {
        $this->convertir([
            'amount' => 'FLOAT NOT NULL',
            'supply_amount' => 'FLOAT NULL',
        ], function (Blueprint $table) {
            $table->float('amount')->change();
            $table->float('supply_amount')->nullable()->change();
        });
    }

    /**
     * ============================================================================
     *  ⚠️ POURQUOI SQL SERVER A BESOIN D'UN CHEMIN À PART
     * ============================================================================
     *
     * 🐞 CETTE MIGRATION ÉCHOUAIT EN RECETTE :
     *
     *     La objet 'DF__rechargem__suppl__056F97C1' dépend de colonne 'supply_amount'
     *
     * SQL Server REFUSE d'altérer une colonne dont dépend une contrainte DEFAULT.
     * Il faut la supprimer, altérer, puis la reposer. Ni « change() » ni
     * doctrine/dbal ne le font — ils émettent l'ALTER seul.
     *
     * ⚠️ Et la contrainte en question n'est PAS déclarée dans les migrations :
     * la création de la table (2023_04_04_000033) ne pose aucun défaut sur ces
     * colonnes. Son nom auto-généré — « DF__table__colonne__empreinte » — indique
     * qu'elle a été ajoutée DIRECTEMENT SUR LA BASE, à la main. Elle n'existe donc
     * ni en local ni dans le dump de schéma : impossible de reproduire la panne
     * ailleurs qu'en recette ou en production.
     *
     * C'est pourquoi on ne code en dur NI son nom NI sa valeur : on les LIT dans
     * sys.default_constraints. Une autre base pourra en porter une différente, ou
     * aucune, sans que cette migration ait à changer.
     *
     * ----------------------------------------------------------------------------
     *  LA CONTRAINTE EST REPOSÉE AVEC UN NOM EXPLICITE
     * ----------------------------------------------------------------------------
     *
     * Un nom auto-généré est précisément ce qui a rendu cet incident impossible à
     * anticiper : il diffère sur chaque base, et aucun code ne peut le prévoir.
     * On la recrée donc sous « df_rechargements_<colonne> ». La prochaine
     * migration qui touchera ces colonnes pourra la nommer.
     *
     * ----------------------------------------------------------------------------
     *  ⚠️ CETTE MIGRATION EST REJOUABLE
     * ----------------------------------------------------------------------------
     *
     * L'échec initial s'est produit APRÈS la conversion réussie de « amount ».
     * La grammaire SQL Server de Laravel enveloppe les migrations dans une
     * transaction (SqlServerGrammar::$transactions = true), donc tout a été
     * annulé — mais on ne s'en remet pas à cette garantie : altérer une colonne
     * vers le type qu'elle a déjà est sans effet, et la contrainte n'est reposée
     * que si elle existait.
     *
     * @param array<string, string> $colonnes    colonne => définition SQL Server
     * @param callable              $pourLesAutres le chemin « change() » des autres bases
     */
    private function convertir(array $colonnes, callable $pourLesAutres): void
    {
        if (! $this->estSqlServer()) {
            // MySQL et SQLite n'ont pas ce problème : une contrainte DEFAULT y
            // est un attribut de colonne, pas un objet séparé.
            Schema::table('rechargements', $pourLesAutres);

            return;
        }

        foreach ($colonnes as $colonne => $definition) {
            $defaut = $this->contrainteDeDefaut($colonne);

            if ($defaut !== null) {
                DB::statement('ALTER TABLE rechargements DROP CONSTRAINT [' . $defaut->nom . ']');
            }

            DB::statement('ALTER TABLE rechargements ALTER COLUMN [' . $colonne . '] ' . $definition);

            if ($defaut !== null) {
                // « definition » revient de SQL Server déjà parenthésée — par
                // exemple « ((0)) » : on la réinjecte telle quelle.
                DB::statement(
                    'ALTER TABLE rechargements ADD CONSTRAINT [df_rechargements_' . $colonne . ']'
                    . ' DEFAULT ' . $defaut->definition . ' FOR [' . $colonne . ']'
                );
            }
        }
    }

    /**
     * La contrainte DEFAULT posée sur cette colonne, ou null s'il n'y en a pas.
     *
     * ⚠️ On interroge le catalogue plutôt que de deviner : le nom est
     * auto-généré et diffère d'une base à l'autre.
     *
     * @return object{nom: string, definition: string}|null
     */
    private function contrainteDeDefaut(string $colonne)
    {
        $ligne = DB::selectOne(
            "SELECT dc.name AS nom, dc.definition AS definition
               FROM sys.default_constraints dc
               JOIN sys.columns c
                 ON c.object_id = dc.parent_object_id
                AND c.column_id = dc.parent_column_id
              WHERE dc.parent_object_id = OBJECT_ID('rechargements')
                AND c.name = ?",
            [$colonne]
        );

        return $ligne ?: null;
    }

    /** « dblib » autant que « sqlsrv » : le même SQL Server, par le pilote FreeTDS. */
    private function estSqlServer(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['sqlsrv', 'dblib'], true);
    }
}
