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
 * ⚠️ AUCUN FRANC N'A ÉTÉ CRÉÉ. Les espèces passent de la main à la main, le
 * producteur a bien reçu son dû, et le transfert vers la carte portait le bon
 * montant. C'est la COMPTABILITÉ de l'achat qui est fausse — et elle alimente
 * l'historique, les exports et les rapprochements.
 *
 * Le défaut est corrigé à la source : la part espèces est désormais DÉDUITE du
 * total. Cette commande répare les lignes déjà écrites.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ ON NE RÉPARE QUE LA SIGNATURE EXACTE DU DÉFAUT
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
                            {--limite=0 : n examiner que les N achats les plus recents (0 = tous)}';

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

        $requete = Purchase::query()
            ->with('purchaseItems')
            ->orderByDesc('created_at');

        if ($limite > 0) {
            $requete->limit($limite);
        }

        $lignesCorrigees = [];
        $lignesSignalees = [];

        foreach ($requete->cursor() as $achat) {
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

        if ($lignesCorrigees) {
            $this->info($ecrire ? 'Achats corriges :' : 'Achats qui SERAIENT corriges :');
            $this->table(
                ['Reference', 'Total', 'Part versee', 'Especes (avant)', 'Especes (apres)'],
                $lignesCorrigees
            );
        }

        if ($lignesSignalees) {
            $this->newLine();
            $this->warn('Ecarts NON corriges — a examiner a la main :');
            $this->table(
                ['Reference', 'Total', 'Part versee', 'Especes', 'Ecart'],
                $lignesSignalees
            );
        }

        $this->newLine();
        $this->line("Achats examines : {$examines}");
        $this->line("Corriges        : {$corriges}");
        $this->line("Signales        : {$signales}");

        if (! $ecrire && $corriges > 0) {
            $this->newLine();
            $this->comment('Relancez avec --appliquer pour ecrire ces corrections.');
        }

        return self::SUCCESS;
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
