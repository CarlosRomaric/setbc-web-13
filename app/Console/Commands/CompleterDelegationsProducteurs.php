<?php

namespace App\Console\Commands;

use App\Models\Delegation;
use App\Models\Departement;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Attribue une délégation régionale aux producteurs qui n'en ont pas.
 *
 * farmers.delegation est une chaîne libre, pas une clé étrangère : rien n'empêche
 * un chemin de création d'y laisser NULL ou '' (FarmerKoCreate lisait une colonne
 * inexistante, l'API de synchro écrivait '' quand la DR de la coopérative ne se
 * résolvait pas). Cette commande rattrape l'existant ; les chemins fautifs sont
 * corrigés par ailleurs.
 *
 * La DR se déduit dans cet ordre, la première règle qui répond l'emporte :
 *
 *   1. le département du producteur (farmers.departement -> departements ->
 *      delegations), la donnée la plus fiable : c'est sur elle que zip:farmer
 *      construit les listes des terminaux ;
 *   2. les deux premiers chiffres du matricule CCC (11 chiffres), qui codent
 *      la DR émettrice de la carte ('15' vaut '10', comme dans les imports) ;
 *   3. la DR de la coopérative de rattachement.
 *
 * Quand les règles 1 et 2 répondent toutes les deux mais se contredisent, le
 * producteur est signalé et laissé tel quel : ce n'est pas à un script de
 * trancher entre la carte et le département.
 *
 * Une DR déjà reconnue par le référentiel n'est JAMAIS re-déduite, même si elle
 * est citée par --matricule ou si --hors-referentiel est demandé : son orthographe
 * peut être corrigée (« Abidjan » devient « ABIDJAN », règle « orthographe »,
 * uniquement avec --hors-referentiel), mais on ne change pas de région.
 *
 * Rien n'est écrit sans --appliquer ; chaque application laisse un CSV des
 * valeurs d'avant dans storage/app/relocalisations, ET une ligne par producteur
 * dans la table farmer_delegation_regularisations. C'est ce journal que la page
 * /developer/delegations-producteurs affiche et exporte en Excel : le CSV reste
 * sur le serveur, le journal est consultable par tous ceux qui ont accès à la page.
 *
 * --kyc restreint aux producteurs d'un statut KYC donné. La demande d'origine
 * visait les KYC '0' et '1' (producteurs dont la carte est délivrée).
 */
class CompleterDelegationsProducteurs extends Command
{
    protected $signature = 'farmers:completer-delegations
                            {--appliquer : ECRIRE EN BASE (sans ce drapeau, simulation)}
                            {--hors-referentiel : traiter aussi les DR qui ne sont pas dans le referentiel (fautes, departements pris pour des DR)}
                            {--matricule=* : se limiter a ces matricules}
                            {--kyc=* : se limiter a ces statuts KYC (ex. --kyc=0 --kyc=1)}
                            {--lot= : identifiant (uuid) de cette execution dans le journal ; genere si absent}
                            {--utilisateur= : id du compte qui a lance l execution (rempli par la page /developer)}';

    /**
     * Taille d'un paquet d'écriture.
     *
     * ⚠️ SQL Server refuse plus de 2 100 paramètres par requête. Un INSERT de
     * 150 lignes de journal × 11 colonnes = 1 650 paramètres : on reste dessous.
     * Le même paquet sert au `whereIn('id', …)` de la mise à jour (150 paramètres).
     */
    private const PAQUET = 150;

    protected $description = 'Attribue une delegation regionale aux producteurs qui n en ont pas';

    /** @var array<string,string> clé normalisée du nom de DR => nom officiel */
    private $delegationsParNom = [];

    /** @var array<string,string> identifier ('01'..'13') => nom officiel */
    private $delegationsParCode = [];

    /** @var array<string,string> uuid de la DR => nom officiel */
    private $delegationsParId = [];

    /** @var array<string,string> clé normalisée du département => nom de DR (départements sans ambiguïté seulement) */
    private $drParDepartement = [];

    /** @var array<string,string|null> id de coopérative => nom de DR */
    private $drParCooperative = [];

    /**
     * Nom du verrou qui interdit deux écritures simultanées.
     *
     * Sans lui, deux exécutions lancées en même temps (deux développeurs, ou un
     * utilisateur qui relance après un délai dépassé côté navigateur alors que
     * la première tourne encore) calculeraient le même lot de producteurs et
     * l'écriraient deux fois : journal en double, « avant » faux la seconde fois.
     */
    public const VERROU = 'farmers:completer-delegations';

    /** Durée de vie du verrou : bien au-delà d'une exécution normale, mais libéré si le processus meurt. */
    private const VERROU_SECONDES = 1800;

    public function handle()
    {
        // La simulation n'écrit rien : elle n'a pas besoin du verrou, et doit
        // rester possible pendant qu'une écriture tourne.
        if (!$this->option('appliquer')) {
            return $this->executer();
        }

        $verrou = Cache::lock(self::VERROU, self::VERROU_SECONDES);

        if (!$verrou->get()) {
            $this->error('Une autre ecriture est deja en cours : rien n a ete modifie. Reessayer quand elle sera terminee.');
            return 1;
        }

        try {
            return $this->executer();
        } finally {
            // finally : le verrou est rendu même si l'écriture lève une exception.
            $verrou->release();
        }
    }

    private function executer(): int
    {
        $this->chargerReferentiels();

        $changements = [];
        $anomalies = [];
        $irresolubles = [];
        // Une clé par règle que resoudre() peut renvoyer : une règle absente d'ici
        // ferait planter le compteur `$parRegle[...]++` (clé indéfinie).
        $parRegle = ['departement' => 0, 'matricule' => 0, 'cooperative' => 0, 'orthographe' => 0];
        $lus = 0;

        $this->candidats()->chunkById(2000, function ($producteurs) use (&$changements, &$anomalies, &$irresolubles, &$parRegle, &$lus) {
            foreach ($producteurs as $p) {
                $lus++;
                $resolution = $this->resoudre($p);

                if ($resolution['anomalie']) {
                    $anomalies[] = [$p->identifier, $resolution['anomalie']];
                    continue;
                }
                if (!$resolution['delegation']) {
                    $irresolubles[] = $p;
                    continue;
                }
                // Une DR connue mais aucune règle : resoudre() dit « rien à changer ».
                // On lit la règle plutôt que de comparer des valeurs nettoyées par
                // trim() : cette comparaison cachait les espaces à corriger.
                if (!$resolution['regle']) {
                    continue;
                }

                $parRegle[$resolution['regle']]++;
                $changements[] = [
                    'id' => $p->id,
                    'identifier' => $p->identifier,
                    // Nom et KYC ne servent pas au calcul : ils sont copiés dans le
                    // journal pour que le rapport Excel se lise sans autre jointure.
                    'nom' => trim($p->lastname . ' ' . $p->firstname),
                    'kyc' => $p->kyc,
                    'avant' => $p->delegation,
                    'apres' => $resolution['delegation'],
                    'regle' => $resolution['regle'],
                ];
            }
        }, 'id');

        $this->afficher($changements, $anomalies, $irresolubles, $parRegle, $lus);

        if (!$this->option('appliquer')) {
            $this->comment('Simulation : rien n a ete ecrit. Relancer avec --appliquer.');
            return 0;
        }
        if (!$changements) {
            return 0;
        }

        $sauvegarde = $this->sauvegarder($changements);
        $this->info("Valeurs d'avant sauvegardees dans {$sauvegarde}");

        $lot = $this->option('lot') ?: (string) Str::uuid();
        $utilisateur = $this->option('utilisateur') ?: null;
        $maintenant = now();

        // On regroupe par DR de destination : un seul UPDATE … WHERE id IN (…)
        // par paquet au lieu d'un UPDATE par producteur. Sur plusieurs dizaines
        // de milliers de lignes, c'est la différence entre quelques secondes et
        // plusieurs minutes — or la page /developer attend la fin de la commande.
        $parDestination = [];
        foreach ($changements as $c) {
            $parDestination[$c['apres']][] = $c;
        }

        $ecrits = 0;
        $ignores = [];

        foreach ($parDestination as $delegation => $groupe) {
            foreach (array_chunk($groupe, self::PAQUET) as $paquet) {
                // Mise à jour ET journal dans la même transaction : un producteur
                // modifié sans ligne de journal (ou l'inverse) rendrait le rapport
                // Excel faux, sans que personne ne puisse s'en apercevoir.
                DB::transaction(function () use (&$paquet, &$ignores, &$ecrits, $delegation, $lot, $utilisateur, $maintenant) {
                    // LE GARDE-FOU : entre la lecture des candidats et cette
                    // écriture, une synchro mobile ou un autre écran a pu poser
                    // une DR. On relit donc la valeur ACTUELLE de chaque producteur,
                    // en la verrouillant (lockForUpdate) jusqu'à la fin de la
                    // transaction, et on n'écrit que ceux qui n'ont pas bougé.
                    // Sans cela, on écraserait une DR fraîchement posée, et le
                    // journal afficherait un « avant » qui n'est plus vrai.
                    $actuelles = DB::table('farmers')
                        ->whereIn('id', array_column($paquet, 'id'))
                        ->lockForUpdate()
                        ->pluck('delegation', 'id')
                        ->mapWithKeys(function ($valeur, $id) {
                            return [trim((string) $id) => trim((string) $valeur)];
                        });

                    $paquet = array_values(array_filter($paquet, function ($c) use ($actuelles, &$ignores) {
                        $id = trim((string) $c['id']);
                        if (!$actuelles->has($id) || $actuelles[$id] !== trim((string) $c['avant'])) {
                            $ignores[] = $c['identifier'];
                            return false;
                        }
                        return true;
                    }));

                    if (!$paquet) {
                        return;
                    }

                    DB::table('farmers')
                        ->whereIn('id', array_column($paquet, 'id'))
                        ->update(['delegation' => $delegation, 'updated_at' => $maintenant]);
                    $ecrits += count($paquet);

                    DB::table('farmer_delegation_regularisations')->insert(array_map(function ($c) use ($lot, $utilisateur, $maintenant) {
                        return [
                            'lot' => $lot,
                            'farmer_id' => trim((string) $c['id']),
                            'identifier' => $c['identifier'],
                            'farmer_name' => $c['nom'] !== '' ? $c['nom'] : null,
                            'kyc' => $c['kyc'] !== null ? (string) $c['kyc'] : null,
                            'delegation_avant' => $c['avant'],
                            'delegation_apres' => $c['apres'],
                            'regle' => $c['regle'],
                            'user_id' => $utilisateur,
                            'created_at' => $maintenant,
                            'updated_at' => $maintenant,
                        ];
                    }, $paquet));
                });
            }
        }

        $this->info($ecrits . ' producteurs mis a jour.');
        if ($ignores) {
            $this->warn(count($ignores) . ' ignores : leur delegation a change pendant l execution (' . implode(', ', array_slice($ignores, 0, 20)) . (count($ignores) > 20 ? ', ...' : '') . ').');
        }
        $this->info("Lot du journal : {$lot}");

        return 0;
    }

    private function chargerReferentiels(): void
    {
        foreach (Delegation::all() as $d) {
            $this->delegationsParNom[$this->cle($d->delegation_name)] = $d->delegation_name;
            $this->delegationsParCode[trim((string) $d->identifier)] = $d->delegation_name;
            $this->delegationsParId[(string) $d->id] = $d->delegation_name;
        }

        // Un même nom de département peut exister en plusieurs lignes (DUEKOUE) :
        // on ne le retient que si toutes pointent vers la même DR.
        $drs = [];
        foreach (Departement::all() as $dep) {
            $dr = $this->delegationsParCode[trim((string) $dep->delegation_id)] ?? null;
            if ($dr) {
                $drs[$this->cle($dep->name)][$dr] = true;
            }
        }
        foreach ($drs as $cle => $noms) {
            if (count($noms) === 1) {
                $this->drParDepartement[$cle] = array_key_first($noms);
            }
        }

        foreach (DB::table('agribusinesses')->select('id', 'delegation_id')->get() as $a) {
            $this->drParCooperative[trim((string) $a->id)] = $this->delegationsParId[trim((string) $a->delegation_id)] ?? null;
        }
    }

    private function candidats()
    {
        $requete = DB::table('farmers')
            ->select('id', 'identifier', 'lastname', 'firstname', 'kyc', 'delegation', 'departement', 'agribusiness_id');

        if ($kyc = $this->option('kyc')) {
            // ⚠️ kyc est du TEXTE en production : on compare des chaînes. Un
            // entier '0' comparé à une colonne texte ferait convertir TOUTE la
            // colonne par SQL Server, et planterait sur la première valeur non
            // numérique ('-2' passe, mais pas une valeur vide ou lettrée).
            $requete->whereIn('kyc', array_map('strval', $kyc));
        }

        if ($matricules = $this->option('matricule')) {
            return $requete->whereIn('identifier', $matricules);
        }

        if ($this->option('hors-referentiel')) {
            return $requete->where(function ($q) {
                $q->whereNull('delegation')->orWhereNotIn('delegation', array_values($this->delegationsParNom));
            });
        }

        return $requete->where(function ($q) {
            $q->whereNull('delegation')->orWhereRaw("LTRIM(RTRIM(delegation)) = ''");
        });
    }

    /**
     * @return array{delegation: ?string, regle: ?string, anomalie: ?string}
     */
    private function resoudre(object $p): array
    {
        $brute = trim((string) $p->delegation);
        $actuelle = $this->delegationsParNom[$this->cle($brute)] ?? null;

        if ($actuelle) {
            // Le producteur a déjà une DR du référentiel, à l'orthographe près : on
            // ne la re-déduit JAMAIS. Sinon, un producteur en DIVO dont le matricule
            // commence par 02 passerait à ABIDJAN alors que sa DR est valide : le
            // matricule dit où la carte a été émise, pas où il produit aujourd'hui.
            //
            // Corriger l'orthographe reste une écriture : elle n'a lieu que sur
            // demande (--hors-referentiel). Sans cette option, on renvoie la valeur
            // brute, ce qui fait dire à l'appelant « rien à changer » ; renvoyer le
            // nom officiel avec une règle vide le ferait compter une règle qui
            // n'existe pas, et la commande planterait.
            //
            // On compare la valeur TELLE QU'ELLE EST EN BASE, sans trim : « ABIDJAN »
            // précédé d'une espace n'est pas la bonne écriture, même si elle y ressemble.
            $corriger = $this->option('hors-referentiel') && (string) $p->delegation !== $actuelle;

            return [
                'delegation' => $corriger ? $actuelle : $brute,
                'regle' => $corriger ? 'orthographe' : null,
                'anomalie' => null,
            ];
        }

        $parDepartement = $this->drParDepartement[$this->cle((string) $p->departement)] ?? null;
        $parMatricule = $this->parMatricule((string) $p->identifier);

        if ($parDepartement && $parMatricule && $parDepartement !== $parMatricule) {
            return [
                'delegation' => null,
                'regle' => null,
                'anomalie' => "departement {$p->departement} => {$parDepartement}, matricule => {$parMatricule}",
            ];
        }
        if ($parDepartement) {
            return ['delegation' => $parDepartement, 'regle' => 'departement', 'anomalie' => null];
        }
        if ($parMatricule) {
            return ['delegation' => $parMatricule, 'regle' => 'matricule', 'anomalie' => null];
        }

        $parCooperative = $this->drParCooperative[trim((string) $p->agribusiness_id)] ?? null;
        if ($parCooperative) {
            return ['delegation' => $parCooperative, 'regle' => 'cooperative', 'anomalie' => null];
        }

        // Aucune règle ne répond : l'appelant classe le producteur en « irrésoluble ».
        return ['delegation' => null, 'regle' => null, 'anomalie' => null];
    }

    /** Matricule CCC : 11 chiffres dont les deux premiers codent la DR émettrice. */
    private function parMatricule(string $matricule): ?string
    {
        $matricule = trim($matricule);
        if (!preg_match('/^\d{11}$/', $matricule)) {
            return null;
        }
        $code = substr($matricule, 0, 2);
        if ($code === '15') {
            $code = '10';
        }

        return $this->delegationsParCode[$code] ?? null;
    }

    private function afficher(array $changements, array $anomalies, array $irresolubles, array $parRegle, int $lus): void
    {
        if ($changements) {
            $apercu = array_slice($changements, 0, 50);
            $this->table(
                ['Matricule', 'Delegation', 'Regle'],
                array_map(function ($c) {
                    return [$c['identifier'], '[' . $c['avant'] . '] -> ' . $c['apres'], $c['regle']];
                }, $apercu)
            );
            if (count($changements) > count($apercu)) {
                $this->line('... (' . (count($changements) - count($apercu)) . ' autres, voir le CSV de sauvegarde)');
            }
        }

        if ($anomalies) {
            $this->warn('Contradictions (non modifies) :');
            $this->table(['Matricule', 'Motif'], array_slice($anomalies, 0, 50));
        }

        if ($irresolubles) {
            $this->warn('Irresolubles (ni departement, ni matricule CCC, ni cooperative rattachee) :');
            $this->table(
                ['Matricule', 'Departement', 'Cooperative'],
                array_map(function ($p) {
                    return [$p->identifier, $p->departement, trim((string) $p->agribusiness_id)];
                }, array_slice($irresolubles, 0, 50))
            );
        }

        $this->info(sprintf(
            '%d producteurs examines | %d a modifier (departement %d, matricule %d, cooperative %d) | dont %d corrections d orthographe | %d contradictions | %d irresolubles',
            $lus,
            count($changements),
            $parRegle['departement'],
            $parRegle['matricule'],
            $parRegle['cooperative'],
            $parRegle['orthographe'],
            count($anomalies),
            count($irresolubles)
        ));
    }

    /** « San Pedro », « SAN-PEDRO » et « SAN  PEDRO » donnent la même clé. */
    private function cle(string $valeur): string
    {
        return preg_replace('/[^A-Z0-9]+/', '', Str::upper(Str::ascii($valeur)));
    }

    private function sauvegarder(array $changements): string
    {
        $dossier = storage_path('app/relocalisations');
        if (!is_dir($dossier)) {
            mkdir($dossier, 0755, true);
        }

        $chemin = $dossier . '/delegations_' . date('Ymd_His') . '_' . substr(uniqid(), -5) . '.csv';
        $csv = fopen($chemin, 'w');
        fputcsv($csv, ['id', 'identifier', 'delegation_avant', 'delegation_apres', 'regle']);
        foreach ($changements as $c) {
            fputcsv($csv, [trim((string) $c['id']), $c['identifier'], $c['avant'], $c['apres'], $c['regle']]);
        }
        fclose($csv);

        return $chemin;
    }
}
