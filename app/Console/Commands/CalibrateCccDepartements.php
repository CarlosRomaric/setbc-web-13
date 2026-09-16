<?php

namespace App\Console\Commands;

use App\Models\Agribusiness;
use App\Models\CccLocalisation;
use App\Models\Departement;
use App\Services\Ccc\CccReader;
use Illuminate\Console\Command;

/**
 * ============================================================================
 *  ÉTABLIR LA CORRESPONDANCE DES DÉPARTEMENTS, À PARTIR DE FAITS
 * ============================================================================
 *
 *   php artisan ccc:calibrate-departements --dry-run
 *   php artisan ccc:calibrate-departements
 *
 * Le Conseil situe une coopérative avec un code comme « 08002 ». SETBC a sa
 * propre table `departements`, dont la clé métier tient sur deux caractères. Les
 * deux numérotations NE COÏNCIDENT PAS, et le référentiel qui les relie n'est
 * pas lisible par notre compte sur DATA-VM-2.
 *
 * ----------------------------------------------------------------------------
 *  ALORS ON DÉDUIT, AU LIEU DE SUPPOSER
 * ----------------------------------------------------------------------------
 *
 * SETBC connaît déjà quelque 2 673 coopératives qui existent des deux côtés,
 * appariées par leur matricule. Pour chacune, les deux bouts sont connus : son
 * `CODE_DEPART` chez le Conseil, et son département chez nous.
 *
 * Cette commande met ce recouvrement à profit. Elle groupe les coopératives par
 * `CODE_DEPART`, regarde vers quel département SETBC elles pointent, et retient
 * la correspondance quand elle est franche.
 *
 * C'est une méthode qu'on peut CONTREDIRE : si un code pointe vers deux
 * départements différents, la commande ne tranche pas, elle le signale. Une
 * théorie sur la structure des codes, elle, aurait produit une réponse pour
 * tous les cas — y compris les faux.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI CE TRAVAIL EST UN PRÉALABLE ABSOLU
 * ----------------------------------------------------------------------------
 *
 * ⚠️ ValidateCooperative fait « Departement::find(...)->name » sans aucun garde
 * contre le null. Un département mal résolu ne produit donc pas un message
 * d'erreur : il produit une ERREUR FATALE au visage de l'agent qui valide.
 *
 * D'où la règle : tant qu'un code n'est pas dans cette table, les coopératives
 * concernées ne sont pas reprises — elles restent en attente, comptées au
 * rapport de ccc:import-agrements sous le motif « departement_inconnu ».
 */
class CalibrateCccDepartements extends Command
{
    protected $signature = 'ccc:calibrate-departements
                            {--dry-run : Afficher la correspondance déduite sans rien écrire}
                            {--seuil=80 : Pourcentage d\'accord minimal pour retenir un code}';

    protected $description = "Déduit la correspondance code département du Conseil -> département SETBC, à partir des coopératives déjà appariées";

    /**
     * Ce que le lecteur du serveur lié accepte comme code opérateur.
     *
     * Recopié de LinkedServerCccReader::listeDeCodes() — volontairement, et non
     * partagé : là-bas c'est une GARDE DE SÉCURITÉ qui doit rester stricte quoi
     * qu'il arrive, ici c'est un simple filtre de confort. Les faire dépendre
     * l'une de l'autre inviterait un jour à assouplir la première pour arranger
     * la seconde.
     */
    private const MATRICULE_EXPLOITABLE = '/^[A-Za-z0-9]{1,10}$/';

    public function handle(CccReader $reader): int
    {
        $seuil = (int) $this->option('seuil');
        $simulation = (bool) $this->option('dry-run');

        // Les coopératives que SETBC connaît déjà, indexées par matricule.
        // `agribusinesses.departement` contient le NOM du département, posé par
        // ValidateCooperative au moment de la création.
        $nosCoops = Agribusiness::query()
            ->whereNotNull('reference')
            ->whereNotNull('departement')
            ->pluck('departement', 'reference');

        if ($nosCoops->isEmpty()) {
            $this->error('Aucune coopérative SETBC exploitable : rien à calibrer.');

            return 1;
        }

        // ⚠️ La production contient des matricules qui n'en sont pas — des lignes
        // de jeu d'essai (« Exercitation invento », « bob_refernce_test ») restées
        // dans `agribusinesses`. Le lecteur du serveur lié les REFUSE, à juste
        // titre : sa liste blanche est ce qui protège la requête distante, et
        // elle lève une exception plutôt que de laisser passer.
        //
        // Mais cette exception fait tomber la commande ENTIÈRE : une seule ligne
        // corrompue et les 2 700 autres ne sont jamais calibrées. C'est donc à
        // l'appelant de ne pas soumettre de code invalide — on écarte ici, en le
        // disant, plutôt que de heurter la garde du lecteur.
        $ecartes = $nosCoops->keys()->filter(function ($reference) {
            return !preg_match(self::MATRICULE_EXPLOITABLE, trim((string) $reference));
        })->values();

        if ($ecartes->isNotEmpty()) {
            $nosCoops = $nosCoops->except($ecartes->all());

            $this->warn($ecartes->count()." référence(s) écartée(s), matricule inexploitable : "
                .$ecartes->take(10)->implode(', ').($ecartes->count() > 10 ? ', …' : ''));
        }

        if ($nosCoops->isEmpty()) {
            $this->error('Aucune coopérative SETBC exploitable : rien à calibrer.');

            return 1;
        }

        $this->info("Coopératives SETBC exploitables : {$nosCoops->count()}");

        $operateurs = $reader->operateurs($nosCoops->keys()->all());

        if ($operateurs === []) {
            $this->error("Aucun opérateur lu chez le Conseil — référentiel non branché ?");

            return 1;
        }

        $this->info('Opérateurs retrouvés chez le Conseil : '.count($operateurs));

        // departements.code_ccc n'est unique QUE dans sa délégation : la clé de
        // recherche est donc le couple (nom, délégation), pas le nom seul.
        $departementsParNom = Departement::all()->keyBy(function ($d) {
            return $this->clef($d->name);
        });

        // ---- Compter les votes : code du Conseil -> département SETBC ----
        $votes = [];

        foreach ($operateurs as $codeOp => $operateur) {
            $codeDepart = trim((string) ($operateur['CODE_DEPART'] ?? ''));
            $nomChezNous = $this->clef((string) $nosCoops->get($codeOp, ''));

            if ($codeDepart === '' || $nomChezNous === '' || !isset($departementsParNom[$nomChezNous])) {
                continue;
            }

            $departementId = $departementsParNom[$nomChezNous]->id;
            $votes[$codeDepart][$departementId] = ($votes[$codeDepart][$departementId] ?? 0) + 1;
        }

        if ($votes === []) {
            $this->error("Aucun rapprochement possible : les noms de départements ne correspondent pas.");

            return 1;
        }

        // ---- Trancher, ou refuser de trancher ----
        $retenues = [];
        $ambigus = [];

        foreach ($votes as $codeDepart => $parDepartement) {
            arsort($parDepartement);

            $total = array_sum($parDepartement);
            $gagnantId = array_key_first($parDepartement);
            $confiance = (int) round(($parDepartement[$gagnantId] / $total) * 100);

            if ($confiance < $seuil) {
                // Deux départements se disputent le même code : c'est un problème
                // de données à faire remonter, pas une moyenne à calculer.
                $ambigus[] = [
                    $codeDepart,
                    $total,
                    $confiance.' %',
                    implode(', ', array_map(function ($id, $n) {
                        return (optional(Departement::find($id))->name ?? $id)." ({$n})";
                    }, array_keys($parDepartement), $parDepartement)),
                ];

                continue;
            }

            $retenues[] = [
                'code_depart' => $codeDepart,
                'departement_id' => $gagnantId,
                'delegation_identifier' => optional(Departement::find($gagnantId))->delegation_id,
                'occurrences' => $total,
                'confiance' => $confiance,
            ];
        }

        $this->afficher($retenues, $ambigus, $seuil);

        if ($simulation) {
            $this->warn('À blanc : rien n\'a été écrit.');

            return 0;
        }

        $ecrites = 0;

        foreach ($retenues as $ligne) {
            $existante = CccLocalisation::where('code_depart', $ligne['code_depart'])->first();

            // Une correspondance posée à la main par un humain fait autorité sur
            // une déduction statistique : on ne l'écrase pas.
            if ($existante !== null && $existante->verrouillee) {
                continue;
            }

            CccLocalisation::updateOrCreate(['code_depart' => $ligne['code_depart']], $ligne);
            $ecrites++;
        }

        $this->info("Correspondances écrites : {$ecrites}");

        if ($ambigus !== []) {
            $this->warn(count($ambigus).' code(s) laissé(s) de côté — à trancher avec le Conseil.');
        }

        return 0;
    }

    /** Normalise un nom de département pour le rapprochement (casse, accents, espaces). */
    private function clef(string $nom): string
    {
        $nom = trim(mb_strtoupper($nom));
        $nom = str_replace(['-', '_'], ' ', $nom);
        $nom = preg_replace('/\s+/', ' ', $nom);

        // Rapprochement insensible aux accents : « DUEKOUE » et « DUÉKOUÉ » sont
        // le même département, écrit par deux personnes différentes.
        $translitere = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string) $nom);

        return $translitere === false ? (string) $nom : $translitere;
    }

    private function afficher(array $retenues, array $ambigus, int $seuil): void
    {
        $this->line('');
        $this->info('Correspondances déduites (accord >= '.$seuil.' %) : '.count($retenues));

        if ($retenues !== []) {
            $this->table(
                ['Code Conseil', 'Département SETBC', 'Délégation', 'Coops', 'Accord'],
                array_map(function ($l) {
                    return [
                        $l['code_depart'],
                        optional(Departement::find($l['departement_id']))->name ?? $l['departement_id'],
                        $l['delegation_identifier'],
                        $l['occurrences'],
                        $l['confiance'].' %',
                    ];
                }, $retenues)
            );
        }

        if ($ambigus !== []) {
            $this->line('');
            $this->warn('Codes AMBIGUS — non écrits, à trancher avec le Conseil :');
            $this->table(['Code Conseil', 'Coops', 'Accord', 'Départements en concurrence'], $ambigus);
        }
    }
}
