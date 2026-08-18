<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Purchase\PurchaseExportService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * ============================================================================
 *  COMBIEN DE TEMPS COÛTE VRAIMENT UNE EXTRACTION D'ACHATS ?
 * ============================================================================
 *
 * ⚠️ **POURQUOI CETTE COMMANDE EXISTE : LE PLAFOND EST CALIBRÉ SUR UN CALCUL FAUX.**
 *
 * config/setbc.php fixe le maximum à 100 000 lignes en raisonnant « 0,7 ms par
 * ligne, donc 100 000 -> ~70 s ». Ce raisonnement suppose un coût CONSTANT par
 * ligne. Il ne l'est pas.
 *
 * La lecture par paquets de « lazy() » enchaîne des « OFFSET n LIMIT 500 » : à
 * chaque paquet, la base produit puis JETTE tout ce qui précède. Le coût total
 * croît donc en N², pas en N :
 *
 *       30 000 lignes ->    915 000 lignes réellement parcourues  (30x)
 *       54 844 lignes ->  3 052 500                               (56x)
 *      100 000 lignes -> 10 050 000                              (100x)
 *
 * Entre 30 000 et 100 000 il n'y a pas 3,3x de travail, mais 11x.
 *
 * ⚠️ ET LA MESURE D'ORIGINE VIENT DE MYSQL EN LOCAL. La production et la QA
 * tournent sur SQL Server, sur une table autrement plus grosse. Une mesure locale
 * n'est pas une preuve de production — cette commande existe pour aller mesurer
 * LÀ OÙ ÇA COMPTE.
 *
 * ----------------------------------------------------------------------------
 *  CE QU'ELLE FAIT, ET CE QU'ELLE NE FAIT PAS
 * ----------------------------------------------------------------------------
 *
 * Elle appelle exactement le code de production — PurchaseExportService — et
 * chronomètre chaque paquet séparément. Voir un paquet coûter plus cher que le
 * précédent, c'est OBSERVER la pente quadratique au lieu de la supposer.
 *
 * ⚠️ ELLE N'ENVOIE AUCUN MAIL. C'est le job qui expédie le fichier ; ici on
 * s'arrête à l'écriture. On peut donc la lancer en production sans rien envoyer
 * à personne. Le fichier produit est supprimé, sauf « --keep ».
 */
class MeasurePurchaseExport extends Command
{
    protected $signature = 'purchases:measure-export
        {--user= : UUID du compte dont on emprunte le périmètre (défaut : un profil national)}
        {--start= : Date de début, AAAA-MM-JJ (défaut : 2 ans en arrière)}
        {--end= : Date de fin, AAAA-MM-JJ (défaut : aujourd_hui)}
        {--keep : Conserve le fichier produit au lieu de le supprimer}';

    protected $description = 'Measure the real cost of a purchase export (no mail is ever sent)';

    /**
     * Le chronométrage de chaque paquet lu, en millisecondes, dans l'ordre.
     *
     * @var float[]
     */
    private array $paquets = [];

    /** Le nombre total de requêtes, pour repérer une éventuelle requête par ligne. */
    private int $requetes = 0;

    public function handle(): int
    {
        $user = $this->resoudreUtilisateur();

        if (is_null($user)) {
            return 1;
        }

        $debut = $this->option('start') ?: now()->subYears(2)->toDateString();
        $fin = $this->option('end') ?: now()->toDateString();

        $service = new PurchaseExportService([
            'userId' => $user->id,
            'purchase_type' => 'TOUT',
            'start_date' => $debut,
            'end_date' => $fin,
        ]);

        $this->line('');
        $this->info('Périmètre : ' . $this->decrire($user));
        $this->info("Période   : {$debut} -> {$fin}");
        $this->line('');

        // ------------------------------------------------------------------
        // 1. LE COMPTAGE — celui que la fenêtre d'export fait en synchrone
        // ------------------------------------------------------------------
        $chrono = microtime(true);
        $lignes = $service->nombreDeLignes();
        $dureeComptage = microtime(true) - $chrono;

        $this->info(sprintf(
            'Comptage  : %s achats en %.2f s',
            number_format($lignes, 0, ',', ' '),
            $dureeComptage
        ));

        if ($lignes === 0) {
            $this->warn('Aucun achat sur cette période : rien à mesurer.');

            return 0;
        }

        // ------------------------------------------------------------------
        // 2. L'ÉCRITURE — le chemin complet, paquet par paquet
        // ------------------------------------------------------------------
        $chemin = tempnam(sys_get_temp_dir(), 'mesure') . '.xlsx';

        $this->ecouterLesRequetes();

        gc_collect_cycles();
        $memoireAvant = memory_get_usage(true);
        $chrono = microtime(true);

        $ecrites = $service->ecrireClasseur($chemin);

        $duree = microtime(true) - $chrono;
        $memoire = (memory_get_usage(true) - $memoireAvant) / 1048576;
        $taille = filesize($chemin);

        $this->afficherLesPaquets();

        $this->line('');
        $this->info(sprintf(
            'Écriture  : %s lignes en %.1f s | mémoire %+.1f Mo | fichier %s | %d requêtes',
            number_format($ecrites, 0, ',', ' '),
            $duree,
            $memoire,
            $this->poids($taille),
            $this->requetes
        ));
        $this->info(sprintf('Coût      : %.2f ms par ligne', $duree * 1000 / max($ecrites, 1)));

        $this->projeter();

        if ($this->option('keep')) {
            $this->line('');
            $this->comment("Fichier conservé : {$chemin}");
        } else {
            @unlink($chemin);
        }

        $this->line('');

        return 0;
    }

    // ------------------------------------------------------------------------
    // LA MESURE
    // ------------------------------------------------------------------------

    /**
     * Chronomètre chaque lecture de paquet.
     *
     * ⚠️ ON DISTINGUE LES PAQUETS DES CHARGEMENTS DE RELATIONS. Un paquet est un
     * SELECT paginé sur « purchases » ; les relations (producteur, délégué, sacs,
     * dépôts-ventes) visent d'autres tables et ne doivent pas polluer la courbe.
     *
     * Le nombre total de requêtes est compté à part : s'il explose avec le volume,
     * c'est qu'une relation n'est plus préchargée et qu'on est reparti pour une
     * requête par ligne.
     */
    private function ecouterLesRequetes(): void
    {
        $this->paquets = [];
        $this->requetes = 0;

        DB::listen(function ($requete) {
            $this->requetes++;

            $sql = strtolower($requete->sql);

            $estUnPaquet = strpos($sql, 'from `purchases`') !== false
                || strpos($sql, 'from [purchases]') !== false;

            $estPagine = strpos($sql, 'limit') !== false
                || strpos($sql, 'fetch next') !== false;

            if ($estUnPaquet && $estPagine) {
                $this->paquets[] = $requete->time;
            }
        });
    }

    /**
     * Le tableau des paquets — c'est LE résultat de cette commande.
     *
     * ⚠️ CE QU'IL FAUT Y LIRE : si la durée grimpe d'un paquet au suivant, la
     * pente quadratique est RÉELLE sur cette base. Si elle reste plate, le
     * décalage ne coûte rien ici et le plafond peut rester haut. C'est la seule
     * façon de trancher sans deviner.
     */
    private function afficherLesPaquets(): void
    {
        if (count($this->paquets) < 2) {
            return;
        }

        $this->line('');
        $this->info('Lecture par paquets (le décalage grandit à chaque ligne du tableau) :');

        $rangees = [];
        $premier = $this->paquets[0];

        foreach ($this->paquets as $index => $duree) {
            $rangees[] = [
                '#' . ($index + 1),
                number_format($index * PurchaseExportService::TAILLE_PAQUET, 0, ',', ' '),
                sprintf('%.0f ms', $duree),
                $premier > 0 ? sprintf('%+.0f %%', ($duree - $premier) / $premier * 100) : '—',
            ];
        }

        $this->table(['Paquet', 'Décalage', 'Durée', 'vs #1'], $rangees);
    }

    /**
     * La projection vers les volumes qui comptent.
     *
     * ⚠️ C'EST UNE EXTRAPOLATION, ET ELLE EST ANNONCÉE COMME TELLE. Le modèle est
     * celui du mécanisme observé : chaque paquet coûte le prix de ses propres
     * lignes (constant) plus celui des lignes qu'il saute (croissant).
     *
     *      durée du paquet k  =  A + B x (k - 1)
     *      durée totale (K paquets)  =  A x K + B x K x (K-1) / 2
     *
     * A et B sont estimés par une régression linéaire sur les paquets mesurés. Avec
     * peu de paquets, B est BRUYANT : la projection donne un ordre de grandeur, pas
     * une garantie. Elle vaut surtout pour dire « on est loin » ou « on est près ».
     */
    private function projeter(): void
    {
        $nombreDePaquets = count($this->paquets);

        if ($nombreDePaquets < 3) {
            $this->line('');
            $this->comment(
                'Trop peu de paquets pour projeter : relancez sur une période plus large '
                    . '(il en faut au moins 3, soit ' . (3 * PurchaseExportService::TAILLE_PAQUET)
                    . ' achats).'
            );

            return;
        }

        [$a, $b] = $this->regression($this->paquets);

        $timeout = 600;

        $this->line('');
        $this->info('Projection (modèle A + B x décalage, ajusté sur les paquets ci-dessus) :');

        $rangees = [];
        $plafondTenable = null;

        foreach ([10000, 30000, 54844, 100000, 200000] as $volume) {
            $paquets = (int) ceil($volume / PurchaseExportService::TAILLE_PAQUET);
            $ms = $a * $paquets + $b * $paquets * ($paquets - 1) / 2;
            $secondes = $ms / 1000;

            if ($secondes <= $timeout / 2) {
                $plafondTenable = $volume;
            }

            $rangees[] = [
                number_format($volume, 0, ',', ' '),
                sprintf('%.0f s', $secondes),
                $secondes > $timeout ? '✗ dépasse le timeout' : ($secondes > $timeout / 2 ? '⚠ marge < 2x' : '✓'),
            ];
        }

        $this->table(['Lignes', 'Durée projetée', 'Face au timeout de 600 s'], $rangees);

        $this->line('');
        $this->comment(sprintf(
            'Plafond actuel : %s (config/setbc.php).',
            number_format((int) config('setbc.exports.purchase_max_rows'), 0, ',', ' ')
        ));

        if ($plafondTenable) {
            $this->comment(sprintf(
                'Dernier volume projeté avec une marge d\'au moins 2x : %s '
                    . '-> valeur défendable pour SETBC_EXPORT_PURCHASE_MAX_ROWS.',
                number_format($plafondTenable, 0, ',', ' ')
            ));
        } else {
            $this->error(
                'Aucun des volumes projetés ne tient avec une marge de 2x. Le plafond doit '
                    . 'descendre nettement, ou la pagination passer en curseur.'
            );
        }
    }

    /**
     * Régression linéaire des moindres carrés sur (index du paquet, durée).
     *
     * Rend [A, B] : A = le coût d'un paquet sans décalage, B = le surcoût par
     * paquet sauté.
     *
     * @param float[] $durees
     *
     * @return array{0: float, 1: float}
     */
    private function regression(array $durees): array
    {
        $n = count($durees);
        $sommeX = $sommeY = $sommeXY = $sommeXX = 0.0;

        foreach ($durees as $index => $duree) {
            $sommeX += $index;
            $sommeY += $duree;
            $sommeXY += $index * $duree;
            $sommeXX += $index * $index;
        }

        $denominateur = $n * $sommeXX - $sommeX * $sommeX;

        if ($denominateur == 0.0) {
            return [$sommeY / $n, 0.0];
        }

        $b = ($n * $sommeXY - $sommeX * $sommeY) / $denominateur;
        $a = ($sommeY - $b * $sommeX) / $n;

        // Une pente négative n'a pas de sens physique : c'est du bruit de mesure.
        return [$a, max($b, 0.0)];
    }

    // ------------------------------------------------------------------------
    // LE DÉCOR
    // ------------------------------------------------------------------------

    /**
     * Le compte dont on emprunte le périmètre.
     *
     * ⚠️ ON VISE UN PROFIL NATIONAL PAR DÉFAUT, car c'est le pire cas : celui dont
     * l'extraction est la plus lourde, et donc celui sur lequel le plafond doit
     * être calibré. Mesurer sur une coopérative donnerait un chiffre rassurant et
     * faux. Voir PurchaseListService::estProfilNational().
     */
    private function resoudreUtilisateur(): ?User
    {
        if ($uuid = $this->option('user')) {
            $user = User::find($uuid);

            if (is_null($user)) {
                $this->error("Aucun utilisateur avec l'identifiant « {$uuid} ».");

                return null;
            }

            return $user;
        }

        $user = User::where('type', 'CONSEIL')->first()
            ?: User::whereHas('roles', fn ($q) => $q->where('name', 'ADMINISTRATEUR'))->first();

        if (is_null($user)) {
            $this->error(
                'Aucun compte à périmètre national trouvé (type CONSEIL, ou rôle '
                    . 'ADMINISTRATEUR). Passez-en un explicitement avec --user=<uuid>.'
            );

            return null;
        }

        return $user;
    }

    private function decrire(User $user): string
    {
        $roles = $user->roles->pluck('name')->implode(', ');

        return sprintf(
            '%s %s (type %s%s)',
            $user->firstname,
            $user->lastname,
            $user->type ?: '—',
            $roles ? ', rôles : ' . $roles : ''
        );
    }

    private function poids(int $octets): string
    {
        if ($octets >= 1048576) {
            return sprintf('%.1f Mo', $octets / 1048576);
        }

        return sprintf('%.0f Ko', $octets / 1024);
    }
}
