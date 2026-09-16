<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * ============================================================================
 *  LES DÉPARTEMENTS DE CÔTE D'IVOIRE
 * ============================================================================
 *
 * Les 81 départements, chargés depuis database/data/departements.csv.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI UN FICHIER, ET PAS 81 LIGNES DE CODE
 * ----------------------------------------------------------------------------
 *
 * La version précédente de ce seeder écrivait les départements à la main, et
 * elle était SILENCIEUSEMENT FAUSSE :
 *
 *      Departement::create(['name' => 'Abidjan', '1']);
 *
 * Le « '1' » n'a pas de clé : PHP le range sous la clé numérique 0, et non sous
 * « delegation_id » ou « region_id ». Ces deux colonnes n'étaient donc jamais
 * renseignées — et comme `delegation_id` est NOT NULL, ce seeder n'aurait même
 * pas pu s'exécuter. Il n'était d'ailleurs appelé nulle part.
 *
 * C'est le genre d'erreur qu'un tableau de données rend impossible : ici, chaque
 * valeur est nommée par l'en-tête du fichier, et une colonne manquante se voit
 * immédiatement.
 *
 * ----------------------------------------------------------------------------
 *  L'ORDRE ET LES IDENTIFIANTS SONT CEUX DU FICHIER
 * ----------------------------------------------------------------------------
 *
 * Les `id` du fichier sont repris TELS QUELS, et les lignes insérées dans
 * l'ordre où elles y figurent. Ce n'est pas un détail : ces identifiants sont
 * déjà utilisés ailleurs (le formulaire d'inscription enregistre l'id du
 * département du siège, `sub_prefectures.departement_id` y pointe). Laisser la
 * base les réattribuer casserait ces références.
 *
 * Remarquez d'ailleurs que le fichier a des trous — 1, 2, 4, 5... Le 3 n'existe
 * pas. C'est normal, et c'est même la raison d'être de cette précaution.
 *
 * ----------------------------------------------------------------------------
 *  À LANCER APRÈS LES RÉGIONS
 * ----------------------------------------------------------------------------
 *
 * `departements.region_id` porte une clé étrangère vers `regions`. Si la table
 * des régions est vide, chaque insertion est rejetée. Le seeder le vérifie et
 * le dit clairement, plutôt que de laisser tomber une erreur SQL brute.
 */
class DepartementsTableSeeder extends Seeder
{
    /** Le fichier de référence, versionné avec le code. */
    private const FICHIER = 'database/data/departements.csv';

    /** Les colonnes attendues, dans l'ordre du fichier. */
    private const COLONNES = ['id', 'name', 'delegation_id', 'code_ccc', 'region_id', 'created_at', 'updated_at'];

    public function run(): void
    {
        $chemin = base_path(self::FICHIER);

        if (! is_readable($chemin)) {
            throw new RuntimeException("Fichier introuvable : " . self::FICHIER);
        }

        $lignes = $this->lireLeFichier($chemin);

        $this->verifierLesRegions($lignes);
        $this->verifierLesDelegations($lignes);

        // `sub_prefectures` pointe vers `departements` : un TRUNCATE serait refusé
        // tant que cette clé étrangère existe, même si la table est vide. On la
        // met en pause le temps du remplacement, pas plus longtemps.
        Schema::disableForeignKeyConstraints();

        try {
            DB::table('departements')->truncate();

            // Par paquets : une seule requête de 81 lignes passerait sans peine,
            // mais ce découpage reste valable si le fichier grossit un jour.
            foreach (array_chunk($lignes, 50) as $paquet) {
                DB::table('departements')->insert($paquet);
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        $this->command->info(count($lignes) . ' départements importés depuis ' . self::FICHIER . '.');
    }

    /**
     * Lit le fichier et rend des lignes prêtes à insérer.
     *
     * @return array<int, array<string, mixed>>
     */
    private function lireLeFichier(string $chemin): array
    {
        $flux = fopen($chemin, 'r');
        $entete = fgetcsv($flux, 0, ';');

        // Un fichier produit par Excel commence souvent par un BOM invisible, qui
        // collerait à « id » et ferait échouer la comparaison ci-dessous.
        if (is_array($entete) && isset($entete[0])) {
            $entete[0] = preg_replace('/^\xEF\xBB\xBF/', '', $entete[0]);
        }

        if ($entete !== self::COLONNES) {
            fclose($flux);

            throw new RuntimeException(
                "En-tête inattendu. Attendu : " . implode(';', self::COLONNES)
            );
        }

        $lignes = [];

        while (($valeurs = fgetcsv($flux, 0, ';')) !== false) {
            // Une ligne vide en fin de fichier arrive avec [null] : on l'ignore.
            if ($valeurs === [null] || count($valeurs) !== count(self::COLONNES)) {
                continue;
            }

            $ligne = array_combine(self::COLONNES, $valeurs);

            $lignes[] = [
                'id' => (int) $ligne['id'],
                'name' => $ligne['name'],
                // Ce n'est PAS une clé étrangère vers delegations.id (un UUID),
                // mais l'IDENTIFIANT de la délégation : « 02 », « 13 »... D'où une
                // colonne texte, et le zéro de tête qu'il faut préserver.
                'delegation_id' => $ligne['delegation_id'],
                'code_ccc' => $ligne['code_ccc'] === '' ? null : $ligne['code_ccc'],
                'region_id' => $ligne['region_id'] === '' ? null : (int) $ligne['region_id'],
                'created_at' => $ligne['created_at'] ?: null,
                'updated_at' => $ligne['updated_at'] ?: null,
            ];
        }

        fclose($flux);

        return $lignes;
    }

    /**
     * Les régions référencées existent-elles ?
     *
     * On préfère un message clair à une violation de clé étrangère au milieu de
     * l'insertion : celle-ci laisserait la table à moitié remplie.
     *
     * @param array<int, array<string, mixed>> $lignes
     */
    private function verifierLesRegions(array $lignes): void
    {
        $referencees = array_filter(array_unique(array_column($lignes, 'region_id')));
        $connues = DB::table('regions')->pluck('id')->all();
        $manquantes = array_diff($referencees, $connues);

        if ($manquantes === []) {
            return;
        }

        throw new RuntimeException(
            'Régions absentes de la table regions : ' . implode(', ', $manquantes)
            . '. Peuplez les régions avant de lancer ce seeder.'
        );
    }

    /**
     * Les délégations référencées existent-elles ?
     *
     * Aucune clé étrangère ne l'impose ici — `delegation_id` est une simple
     * colonne texte. Raison de plus pour le vérifier : rien d'autre ne le fera,
     * et un département rattaché à une délégation inexistante disparaîtrait
     * silencieusement de tous les écrans filtrés par délégation.
     *
     * @param array<int, array<string, mixed>> $lignes
     */
    private function verifierLesDelegations(array $lignes): void
    {
        $referencees = array_unique(array_column($lignes, 'delegation_id'));
        $connues = DB::table('delegations')->pluck('identifier')->all();
        $manquantes = array_diff($referencees, $connues);

        if ($manquantes === []) {
            return;
        }

        throw new RuntimeException(
            'Délégations inconnues (delegations.identifier) : ' . implode(', ', $manquantes)
        );
    }
}
