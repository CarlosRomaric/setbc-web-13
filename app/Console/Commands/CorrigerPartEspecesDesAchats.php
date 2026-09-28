<?php

namespace App\Console\Commands;

use App\Models\Purchase;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ============================================================================
 *  REMETTRE D'APLOMB LA PART ESPÈCES DES ACHATS RELANCÉS
 * ============================================================================
 *
 * Une relance de paiement (/api/v1/payment-retry) enregistrait la part espèces
 * telle que le mobile l'envoyait. Or sur un achat MIXTE, le mobile met le TOTAL
 * de l'achat dans « amount_espece », et non la part réglée en espèces.
 *
 * Constaté en QA sur un achat de 4 000 F, 2 000 sur la carte et 2 000 en
 * espèces : l'achat s'est retrouvé avec 2 000 + 4 000 = 6 000 réglés.
 *
 *  AUCUN FRANC N'A ÉTÉ CRÉÉ. Les espèces passent de la main à la main, le
 * producteur a bien reçu son dû, et le transfert vers la carte portait le bon
 * montant. C'est la COMPTABILITÉ de l'achat qui est fausse — et elle alimente
 * l'historique, les exports et les rapprochements.
 *
 * Le défaut est corrigé à la source : la part espèces est désormais DÉDUITE du
 * total. Cette commande répare les lignes déjà écrites.
 *
 * ----------------------------------------------------------------------------
 *  LA RÈGLE MÉTIER, ÉCRITE UNE FOIS POUR TOUTES
 * ----------------------------------------------------------------------------
 *
 * `cash_amount` et `amount_push` ne dérivent pas librement : ils disent PAR QUEL
 * MOYEN le producteur a été réglé, et il n'y a que quatre cas.
 *
 *   tout carte      cash_amount = 0         amount_push = le total
 *   tout espèces    cash_amount = le total  amount_push = 0
 *   mixte           les deux, dont la somme fait le total
 *   dépôt-vente     LES DEUX À ZÉRO, tant que la coopérative n'a pas réglé
 *
 * Autrement dit : LA SOMME DES DEUX PARTS VAUT LE TOTAL, OU ZÉRO. Jamais autre
 * chose. C'est cette invariante que la commande vérifie, et c'est elle qu'il faut
 * garder en tête en lisant le reste.
 *
 * ----------------------------------------------------------------------------
 *   ON NE RÉPARE QUE LA SIGNATURE EXACTE DU DÉFAUT
 * ----------------------------------------------------------------------------
 *
 * Un achat dont les parts ne font pas le total peut l'être pour d'autres
 * raisons : une saisie manuelle, un correctif passé à la main, une pesée
 * modifiée après coup. Recalculer TOUT ce qui ne tombe pas juste détruirait ces
 * informations sans que personne ne s'en aperçoive.
 *
 * La commande ne corrige donc que les lignes où la part espèces vaut EXACTEMENT
 * le total de l'achat — l'empreinte du défaut, le mobile ayant recopié le total
 * dans le champ de la part. Tout autre écart est SIGNALÉ, et laissé à un humain.
 *
 * ----------------------------------------------------------------------------
 *  SIMULATION PAR DÉFAUT
 * ----------------------------------------------------------------------------
 *
 * Sans « --appliquer », rien n'est écrit : la commande montre ce qu'elle ferait.
 * C'est la seule façon honnête de proposer une reprise de données — on regarde
 * d'abord, on décide ensuite.
 */
class CorrigerPartEspecesDesAchats extends Command
{
    protected $signature = 'achats:corriger-part-especes
                            {--appliquer : ECRIRE REELLEMENT (sans ce drapeau, simulation)}
                            {--limite=0 : n examiner que les N achats les plus recents (0 = tous)}
                            {--max-lignes=50 : n afficher que les N premieres lignes de chaque tableau}
                            {--csv= : ecrire le detail complet dans ce fichier CSV}';

    protected $description = "Remet d'aplomb la part especes des achats dont les parts depassent le total";

    public function handle(): int
    {
        $ecrire = (bool) $this->option('appliquer');
        $limite = (int) $this->option('limite');

        $this->info($ecrire
            ? 'ECRITURE REELLE : les achats concernes seront modifies.'
            : 'SIMULATION : rien ne sera ecrit. Ajoutez --appliquer pour corriger.');
        $this->newLine();

        $corriges = 0;
        $signales = 0;
        $examines = 0;
        $enAttente = 0;

        $lignesCorrigees = [];
        $lignesSignalees = [];

        foreach ($this->achatsAExaminer($limite) as $achat) {
            $examines++;

            $total = $this->totalDeLAchat($achat);

            // Sans total connu, on ne peut rien affirmer : on passe.
            if ($total <= 0) {
                continue;
            }

            $partVersee = $this->partVersee($achat);
            $partEspeces = (int) $achat->cash_amount;

            // Les parts tombent juste : rien à faire.
            if ($partVersee + $partEspeces === $total) {
                continue;
            }

            /**
             * ====================================================================
             *  UN DÉPÔT-VENTE EN ATTENTE N'EST PAS UNE ANOMALIE
             * ====================================================================
             *
             * La règle métier ne connaît que QUATRE façons de régler un achat, et
             * la somme des deux parts ne peut donc valoir que le total, ou zéro :
             *
             *   tout carte      cash_amount = 0        amount_push = total
             *   tout espèces    cash_amount = total    amount_push = 0
             *   mixte           les deux, qui font le total
             *   dépôt-vente     LES DEUX À ZÉRO, tant que la coopérative n'a pas
             *                   réglé le producteur
             *
             * 🐞 LE QUATRIÈME CAS ÉTAIT COMPTÉ COMME UN ÉCART. Un dépôt-vente en
             * attente a bien deux parts nulles face à un total non nul — ce qui
             * ressemble à un désaccord, et n'en est pas un : c'est l'état NORMAL
             * d'un achat que personne n'a encore payé.
             *
             * ⚠️ CE N'ÉTAIT PAS UN DÉTAIL D'AFFICHAGE. Mesuré ici : 19 des 20
             * achats à somme nulle sont des dépôts-vente en attente. La liste
             * « à examiner » — celle qu'un humain doit éplucher ligne à ligne —
             * était donc remplie de lignes parfaitement saines. Une liste d'alertes
             * majoritairement fausse finit par n'être plus lue du tout, et c'est
             * ainsi qu'on rate la vraie.
             *
             * ⚠️ La somme nulle SANS dépôt-vente, elle, reste signalée : un achat
             * réglé nulle part et que personne n'attend ne s'explique par aucun des
             * quatre cas.
             */
            if ($partVersee + $partEspeces === 0 && $this->attendUnReglement($achat)) {
                $enAttente++;

                continue;
            }

            // ⚠️ L'EMPREINTE DU DÉFAUT : la part espèces vaut le total entier.
            if ($partEspeces === $total && $partVersee > 0) {
                $corrigee = $total - $partVersee;

                $lignesCorrigees[] = [
                    $achat->reference,
                    $total,
                    $partVersee,
                    $partEspeces,
                    $corrigee,
                ];

                if ($ecrire) {
                    // Mise à jour ciblée : on ne touche QUE la part espèces, et on
                    // ne réveille aucun événement de modèle. Une reprise de données
                    // doit faire exactement ce qu'elle annonce, rien de plus.
                    DB::table('purchases')
                        ->where('id', $achat->id)
                        ->update(['cash_amount' => $corrigee]);

                    Log::info('achats:corriger-part-especes', [
                        'purchase_id' => $achat->id,
                        'reference' => $achat->reference,
                        'cash_amount_avant' => $partEspeces,
                        'cash_amount_apres' => $corrigee,
                    ]);
                }

                $corriges++;

                continue;
            }

            // Écart d'une autre nature : on le nomme, on n'y touche pas.
            $lignesSignalees[] = [
                $achat->reference,
                $total,
                $partVersee,
                $partEspeces,
                $partVersee + $partEspeces - $total,
            ];
            $signales++;
        }

        $enTeteCorriges = ['Reference', 'Total', 'Part versee', 'Especes (avant)', 'Especes (apres)'];
        $enTeteSignales = ['Reference', 'Total', 'Part versee', 'Especes', 'Ecart'];

        if ($lignesCorrigees) {
            $this->info($ecrire ? 'Achats corriges :' : 'Achats qui SERAIENT corriges :');
            $this->tablePlafonnee($enTeteCorriges, $lignesCorrigees);
        }

        if ($lignesSignalees) {
            $this->newLine();
            $this->warn('Ecarts NON corriges — a examiner a la main :');
            $this->tablePlafonnee($enTeteSignales, $lignesSignalees);
        }

        $this->ecrireLeCsv($enTeteCorriges, $lignesCorrigees, $enTeteSignales, $lignesSignalees);

        $this->newLine();
        $this->line("Achats examines      : {$examines}");
        $this->line("Corriges             : {$corriges}");
        $this->line("Signales             : {$signales}");
        $this->line("Depots-vente en attente (normal, ignores) : {$enAttente}");

        /**
         * ⚠️ LE MONTANT EN JEU, ET NON SEULEMENT LE NOMBRE DE LIGNES.
         *
         * « 12 achats concernes » ne dit pas s'il faut s'alarmer. « 12 achats,
         * 4 300 000 FCFA de part especes en trop » le dit. C'est ce chiffre qui
         * permet de decider si la reprise vaut le risque de l'ecriture.
         */
        if ($lignesCorrigees) {
            $enTrop = 0;
            foreach ($lignesCorrigees as $ligne) {
                // colonne 3 = especes avant, colonne 4 = especes apres
                $enTrop += $ligne[3] - $ligne[4];
            }
            $this->line('Part especes en trop : ' . number_format($enTrop, 0, ',', ' ') . ' FCFA');
        }

        if (! $ecrire && $corriges > 0) {
            $this->newLine();
            $this->comment('Relancez avec --appliquer pour ecrire ces corrections.');
        }

        return self::SUCCESS;
    }

    /**
     * Un tableau console qui ne noie pas la sortie.
     *
     * ⚠️ EN PRODUCTION, « SIGNALES » PEUT SE COMPTER EN MILLIERS. Tout imprimer
     * remplirait le terminal d'un mur de lignes que personne ne lira, et ferait
     * disparaître le récapitulatif — la seule partie vraiment utile — au-delà de
     * ce que l'historique du terminal conserve. On en montre un échantillon, on
     * annonce le reste, et « --csv » sert à examiner l'intégralité à tête
     * reposée.
     */
    private function tablePlafonnee(array $enTete, array $lignes): void
    {
        $max = (int) $this->option('max-lignes');

        if ($max > 0 && count($lignes) > $max) {
            $this->table($enTete, array_slice($lignes, 0, $max));
            $this->line('… et ' . (count($lignes) - $max) . ' autres. Utilisez --csv=chemin.csv pour tout obtenir.');

            return;
        }

        $this->table($enTete, $lignes);
    }

    /**
     * Le détail complet dans un fichier, pour l'examen humain.
     *
     * Les écarts « d'une autre nature » demandent une décision au cas par cas :
     * on ne la prend pas en lisant un terminal. Le CSV s'ouvre dans un tableur,
     * se trie, s'annote et se transmet.
     *
     * ⚠️ LE FICHIER EST ÉCRIT MÊME EN SIMULATION, et c'est tout l'intérêt : on
     * veut pouvoir étudier ce qui SERAIT corrigé avant d'autoriser la moindre
     * écriture.
     */
    private function ecrireLeCsv(array $enTeteCorriges, array $corriges, array $enTeteSignales, array $signales): void
    {
        $chemin = (string) $this->option('csv');

        if ($chemin === '') {
            return;
        }

        $fichier = @fopen($chemin, 'w');

        if ($fichier === false) {
            // On ne fait pas échouer la commande pour ça : la reprise elle-même a
            // pu se dérouler correctement, et le rapport n'est qu'un confort.
            $this->warn("Impossible d'ecrire le fichier CSV : {$chemin}");

            return;
        }

        // Le séparateur point-virgule et le BOM : c'est ce qu'attend Excel en
        // configuration française. Sans eux, le fichier s'ouvre en une seule
        // colonne et les accents sont illisibles — et personne ne l'exploite.
        fwrite($fichier, "\xEF\xBB\xBF");

        fputcsv($fichier, array_merge(['Categorie'], $enTeteCorriges), ';');

        foreach ($corriges as $ligne) {
            fputcsv($fichier, array_merge(['CORRIGEABLE'], $ligne), ';');
        }

        fputcsv($fichier, [], ';');
        fputcsv($fichier, array_merge(['Categorie'], $enTeteSignales), ';');

        foreach ($signales as $ligne) {
            fputcsv($fichier, array_merge(['A EXAMINER'], $ligne), ';');
        }

        fclose($fichier);

        $this->newLine();
        $this->info("Detail complet ecrit dans : {$chemin}");
    }

    /**
     * ========================================================================
     *  LE PARCOURS DES ACHATS — ET POURQUOI CE N'EST PLUS UN « cursor() »
     * ========================================================================
     *
     * 🐞 `cursor()` ANNULE LE CHARGEMENT ANTICIPÉ. Avec `with('purchaseItems')`,
     * il émettait UNE REQUÊTE PAR ACHAT pour aller chercher les pesées : mesuré
     * ici, 21 requêtes pour 20 achats. En base de développement c'est invisible ;
     * sur le parc de production, cela fait une requête par ligne de la table des
     * achats — la commande n'aurait jamais fini, et aurait tenu la base occupée
     * pendant tout ce temps.
     *
     * `lazyById()` fait le contraire : il avance par paquets, charge les pesées
     * de tout le paquet d'un coup, et ne garde jamais plus d'un paquet en
     * mémoire. Même mesure : 8 requêtes pour 178 achats.
     *
     * ⚠️ LES DEUX CHEMINS NE TRIENT PAS PAREIL, ET C'EST VOULU.
     *
     *   - avec `--limite`, on veut « les N achats LES PLUS RÉCENTS » : il faut
     *     donc trier par date, ce que `lazyById` ne sait pas faire (il avance par
     *     identifiant). L'ensemble étant borné par l'utilisateur, on le charge
     *     d'un coup sans risque ;
     *   - sans `--limite`, on veut TOUT le parc : l'ordre n'a alors aucune
     *     importance — on corrige les mêmes lignes quel que soit le sens de
     *     lecture — et seule la tenue en mémoire compte.
     *
     * @return iterable<Purchase>
     */
    private function achatsAExaminer(int $limite): iterable
    {
        // ⚠️ « depotventes » EST CHARGÉE ICI, AVEC LES PESÉES. Sans elle,
        // attendUnReglement() referait une requête par achat — exactement le
        // défaut que lazyById() vient de supprimer, réintroduit par la porte de
        // derrière.
        $requete = Purchase::query()->with('purchaseItems', 'depotventes');

        if ($limite > 0) {
            return $requete->orderByDesc('created_at')->limit($limite)->get();
        }

        // 500 : assez grand pour que les allers-retours se comptent en centaines
        // et non en centaines de milliers, assez petit pour que le paquet et ses
        // pesées tiennent sans effort en mémoire.
        return $requete->lazyById(500);
    }

    /**
     * L'achat est-il un dépôt-vente dont la coopérative ne s'est pas acquittée ?
     *
     * ⚠️ « depotventes.status » EST UNE COLONNE TEXTE dont la valeur par défaut
     * est '0'. On compare donc à la chaîne '1', et tout ce qui n'est pas '1'
     * compte comme non réglé — c'est le sens prudent : devant un statut
     * inattendu, mieux vaut considérer que le producteur attend son argent que
     * d'affirmer qu'il a été payé. Purchase::depotVenteNonRegle() applique
     * exactement la même règle pour la liste des achats.
     */
    private function attendUnReglement(Purchase $achat): bool
    {
        // On lit la RELATION DÉJÀ CHARGÉE, jamais « depotventes()->exists() » :
        // cette dernière repart en base à chaque appel.
        return $achat->depotventes->contains(function ($depotvente) {
            return (string) $depotvente->status !== '1';
        });
    }

    /** Le total de l'achat : la colonne si elle est renseignée, sinon les pesées. */
    private function totalDeLAchat(Purchase $achat): int
    {
        return (int) ($achat->total_amount_purchase ?: $achat->purchaseItems->sum('amount'));
    }

    /**
     * La part réellement versée au producteur, selon le canal de l'achat.
     *
     * Mobile Money : le dépôt. Sinon : le crédit sur la carte push. Les deux ne
     * sont jamais renseignés ensemble — c'est l'un OU l'autre.
     */
    private function partVersee(Purchase $achat): int
    {
        return $achat->gateway === Purchase::GATEWAY_MOBILE_MONEY
            ? (int) $achat->deposit_amount
            : (int) $achat->amount_push;
    }
}
