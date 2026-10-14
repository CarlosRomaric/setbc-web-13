<?php

namespace App\Console\Commands;

use App\Models\Delegation;
use App\Models\Departement;
use App\Models\Farmer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Rattache des producteurs à leur délégation et à leur département d'origine,
 * à partir du fichier Excel transmis par le Conseil (« FICHIER CCC PRODUCTEUR … »).
 *
 * Remplace farmers:update-delegation-department, dont la liste de matricules et
 * la destination étaient écrites en dur et qu'il fallait recommiter à chaque demande.
 *
 * 1. La destination se lit dans le fichier (colonnes « DELEGATION D'ORIGINE » et
 *    « DEPARTEMENT ») et se résout contre les référentiels. Le Conseil écrit
 *    « SAN PEDRO », le référentiel « SAN-PEDRO » : écrire la valeur du fichier
 *    telle quelle créerait une fausse DR de plus dans farmers.delegation.
 *
 * 2. Le département compte autant que la délégation : le zip des producteurs
 *    téléchargé par les terminaux (zip:farmer) est construit à partir de
 *    farmers.departement, pas de farmers.delegation. C'est lui qui fait apparaître
 *    le producteur sur les terminaux de la bonne DR, au prochain zip (00 h 30).
 *
 * 3. Le matricule ne change pas : ses deux premiers chiffres restent ceux de la
 *    DR qui a émis la carte. La carte est physique, on ne la réémet pas ici.
 *
 * 4. Rien n'est écrit sans --appliquer, et chaque application laisse un CSV des
 *    valeurs d'avant dans storage/app/relocalisations pour pouvoir revenir en arrière.
 */
class RelocaliserProducteurs extends Command
{
    protected $signature = 'farmers:relocaliser
                            {fichier : fichier Excel du Conseil}
                            {--appliquer : ECRIRE EN BASE (sans ce drapeau, simulation)}';

    protected $description = "Rattache les producteurs d'un fichier Excel a leur delegation et departement d'origine";

    public function handle()
    {
        $fichier = $this->argument('fichier');
        if (!is_file($fichier)) {
            $this->error("Fichier introuvable : {$fichier}");
            return 1;
        }

        $lignes = $this->lireLignes($fichier);
        if ($lignes === null) {
            $this->error("En-tete introuvable : il faut les colonnes MATRICULE, DELEGATION D'ORIGINE et DEPARTEMENT.");
            return 1;
        }

        $delegations = Delegation::all()->keyBy(function ($d) {
            return $this->cle($d->delegation_name);
        });
        $departements = Departement::all()->keyBy(function ($d) {
            return $this->cle($d->name);
        });
        $farmers = Farmer::whereIn('identifier', array_column($lignes, 'matricule'))->get()->keyBy('identifier');

        $changements = [];
        $anomalies = [];
        $dejaBons = 0;
        $vus = [];

        foreach ($lignes as $l) {
            $m = $l['matricule'];
            $delegation = $delegations->get($this->cle($l['delegation']));
            $departement = $departements->get($this->cle($l['departement']));
            $farmer = $farmers->get($m);

            if (isset($vus[$m])) {
                $anomalies[] = [$l['ligne'], $m, 'matricule en double dans le fichier'];
                continue;
            }
            $vus[$m] = true;

            if (!$delegation) {
                $anomalies[] = [$l['ligne'], $m, "delegation inconnue : {$l['delegation']}"];
                continue;
            }
            if (!$departement) {
                $anomalies[] = [$l['ligne'], $m, "departement inconnu : {$l['departement']}"];
                continue;
            }
            if ((string) $departement->delegation_id !== (string) $delegation->identifier) {
                $anomalies[] = [$l['ligne'], $m, "{$departement->name} ne releve pas de la DR {$delegation->delegation_name}"];
                continue;
            }
            if (!$farmer) {
                $anomalies[] = [$l['ligne'], $m, 'producteur introuvable'];
                continue;
            }
            // Garde-fou contre un matricule mal saisi qui tomberait sur un autre producteur.
            if (!$this->memeNom($farmer, $l)) {
                $anomalies[] = [$l['ligne'], $m, "nom different en base : {$farmer->lastname} {$farmer->firstname} / fichier : {$l['nom']} {$l['prenoms']}"];
                continue;
            }

            if ($farmer->delegation === $delegation->delegation_name && $farmer->departement === $departement->name) {
                $dejaBons++;
                continue;
            }

            $changements[] = [
                'farmer' => $farmer,
                'delegation' => $delegation->delegation_name,
                'departement' => $departement->name,
            ];
        }

        $this->table(
            ['Matricule', 'Producteur', 'Delegation', 'Departement'],
            array_map(function ($c) {
                $f = $c['farmer'];
                return [
                    $f->identifier,
                    "{$f->lastname} {$f->firstname}",
                    "{$f->delegation} -> {$c['delegation']}",
                    "{$f->departement} -> {$c['departement']}",
                ];
            }, $changements)
        );

        if ($anomalies) {
            $this->warn('Lignes ecartees :');
            $this->table(['Ligne', 'Matricule', 'Motif'], $anomalies);
        }

        $this->info(sprintf(
            '%d lignes lues | %d a modifier | %d deja a jour | %d ecartees',
            count($lignes),
            count($changements),
            $dejaBons,
            count($anomalies)
        ));

        if (!$this->option('appliquer')) {
            $this->comment('Simulation : rien n a ete ecrit. Relancer avec --appliquer.');
            return 0;
        }
        if (!$changements) {
            return 0;
        }

        $sauvegarde = $this->sauvegarder($changements);
        $this->info("Valeurs d'avant sauvegardees dans {$sauvegarde}");

        DB::transaction(function () use ($changements) {
            foreach ($changements as $c) {
                $c['farmer']->update([
                    'delegation' => $c['delegation'],
                    'departement' => $c['departement'],
                ]);
            }
        });

        $this->info(count($changements) . ' producteurs mis a jour.');
        $this->comment('Les terminaux les verront apres le prochain zip (zip:create a 00 h 30, ou zip:farmer --departement=<departement> pour les DR de depart et d arrivee).');

        return 0;
    }

    /**
     * Les lignes de données sous l'en-tête, ou null si l'en-tête est introuvable.
     * Le fichier du Conseil commence par un titre sur plusieurs lignes : on cherche
     * l'en-tête au lieu de supposer sa position.
     */
    private function lireLignes(string $fichier): ?array
    {
        $feuille = Excel::toArray(new \stdClass(), $fichier)[0] ?? [];
        $colonnes = null;
        $lignes = [];

        foreach ($feuille as $i => $ligne) {
            if ($colonnes === null) {
                $colonnes = $this->reperer($ligne);
                continue;
            }

            $matricule = trim((string) ($ligne[$colonnes['matricule']] ?? ''));
            if ($matricule === '') {
                continue;
            }

            $lignes[] = [
                'ligne' => $i + 1,
                // Excel rend le matricule en nombre, parfois en flottant (1.2660206804E+10).
                'matricule' => is_numeric($matricule) ? number_format((float) $matricule, 0, '', '') : $matricule,
                'nom' => trim((string) ($ligne[$colonnes['nom']] ?? '')),
                'prenoms' => trim((string) ($ligne[$colonnes['prenoms']] ?? '')),
                'delegation' => trim((string) $ligne[$colonnes['delegation']]),
                'departement' => trim((string) $ligne[$colonnes['departement']]),
            ];
        }

        return $colonnes === null ? null : $lignes;
    }

    private function reperer(array $ligne): ?array
    {
        $colonnes = [];
        foreach ($ligne as $index => $titre) {
            $titre = $this->cle((string) $titre);
            if (Str::contains($titre, 'MATRICULE')) {
                $colonnes['matricule'] = $index;
            } elseif (Str::contains($titre, 'ORIGINE')) {
                $colonnes['delegation'] = $index;
            } elseif (Str::startsWith($titre, 'DEPARTEMENT')) {
                $colonnes['departement'] = $index;
            } elseif ($titre === 'NOM') {
                $colonnes['nom'] = $index;
            } elseif (Str::startsWith($titre, 'PRENOM')) {
                $colonnes['prenoms'] = $index;
            }
        }

        return isset($colonnes['matricule'], $colonnes['delegation'], $colonnes['departement'])
            ? $colonnes + ['nom' => -1, 'prenoms' => -1]
            : null;
    }

    /** « San Pedro », « SAN-PEDRO » et « SAN  PEDRO » donnent la même clé. */
    private function cle(string $valeur): string
    {
        return preg_replace('/[^A-Z0-9]+/', '', Str::upper(Str::ascii($valeur)));
    }

    /**
     * Les noms et prénoms sont souvent inversés ou tronqués d'une source à l'autre :
     * un seul mot en commun suffit, l'objectif est d'écarter un tout autre producteur.
     */
    private function memeNom(Farmer $farmer, array $ligne): bool
    {
        $mots = function (string $texte) {
            return array_filter(preg_split('/[^A-Z0-9]+/', Str::upper(Str::ascii($texte))), function ($mot) {
                return strlen($mot) > 2;
            });
        };

        $fichier = $mots("{$ligne['nom']} {$ligne['prenoms']}");
        if (!$fichier) {
            return true;
        }

        return (bool) array_intersect($fichier, $mots("{$farmer->lastname} {$farmer->firstname}"));
    }

    private function sauvegarder(array $changements): string
    {
        $dossier = storage_path('app/relocalisations');
        if (!is_dir($dossier)) {
            mkdir($dossier, 0755, true);
        }

        $chemin = $dossier . '/relocalisation_' . date('Ymd_His') . '.csv';
        $csv = fopen($chemin, 'w');
        fputcsv($csv, ['id', 'identifier', 'delegation_avant', 'departement_avant', 'delegation_apres', 'departement_apres']);
        foreach ($changements as $c) {
            $f = $c['farmer'];
            fputcsv($csv, [$f->id, $f->identifier, $f->delegation, $f->departement, $c['delegation'], $c['departement']]);
        }
        fclose($csv);

        return $chemin;
    }
}
