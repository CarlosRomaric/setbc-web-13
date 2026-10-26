<?php

namespace App\Console\Commands;

use App\Mail\AutoCreatedSealedsReportMail;
use App\Models\PurchaseContentious;
use App\Models\Sealed;
use App\Services\Sealed\SealedUsage;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Rapport des scellés créés à l'usage et encore sans lot, regroupés par carnet
 * de 100, et des scellés inconnus refusés depuis la veille.
 *
 * Un carnet qui apparaît ici a été distribué avant la création de son lot :
 * c'est le signal pour lancer « sealed:create » sur la livraison concernée,
 * qui rattachera ces scellés au lot. Un carnet « hors plage » est loin au-delà
 * de tout lot connu : probable erreur de lecture plutôt que vraie livraison.
 */
class ReportAutoCreatedSealeds extends Command
{
    protected $signature = 'sealeds:auto-created-report {--no-mail : Afficher le rapport sans l\'envoyer}';

    protected $description = 'Rapport des scellés créés à l\'usage (lots à créer) et des scellés inconnus';

    public function handle()
    {
        $carnets = $this->carnetsEnAttente();
        $inconnus = $this->inconnusDepuis(Carbon::now()->subDay());

        if (empty($carnets) && $inconnus->isEmpty()) {
            $this->info('Rien à signaler.');

            return 0;
        }

        $this->table(
            ['Préfixe', 'Carnet', 'Scellés', 'Premier', 'Dernier', 'Hors plage'],
            array_map(fn ($c) => [
                $c['prefixe'], $c['premier_code'] . ' → ' . $c['dernier_code'], $c['nb'],
                $c['premier'], $c['dernier'], $c['hors_plage'] ? 'oui' : '',
            ], $carnets)
        );
        $this->info($inconnus->count() . ' scellé(s) inconnu(s) refusé(s) depuis 24 h.');

        $destinataires = array_filter(array_map('trim', config('setbc.notifications.scelles_auto_crees', [])));

        if (! $this->option('no-mail') && ! empty($destinataires)) {
            Mail::to($destinataires)->send(new AutoCreatedSealedsReportMail($carnets, $inconnus));
            $this->info('Rapport envoyé à ' . implode(', ', $destinataires));
        }

        return 0;
    }

    /**
     * Scellés créés à l'usage sans lot, un élément par carnet de 100
     * (séquences 1–100, 101–200…), triés par préfixe puis carnet.
     */
    private function carnetsEnAttente(): array
    {
        $parCarnet = Sealed::whereNull('lot_id')
            ->whereNotNull('auto_created_at')
            ->get(['code', 'auto_created_at'])
            ->groupBy(function ($sealed) {
                $prefixLength = 6;
                foreach (\App\Services\Sealed\SealedFormatPolicy::definitions() as $format) {
                    if (\App\Services\Sealed\SealedFormatPolicy::matches($sealed->code, $format)) {
                        $prefixLength = $format['prefix_length'];
                        break;
                    }
                }
                $debut = intdiv((int) substr($sealed->code, $prefixLength) - 1, 100) * 100 + 1;

                return substr($sealed->code, 0, $prefixLength) . '|' . $debut . '|' . (strlen($sealed->code) - $prefixLength);
            });

        $maxParPrefixe = [];
        $carnets = [];

        foreach ($parCarnet as $cle => $scelles) {
            [$prefixe, $debut, $sequenceLength] = explode('|', $cle);
            $debut = (int) $debut;
            $sequenceLength = (int) $sequenceLength;
            $prefixKey = $prefixe . '|' . $sequenceLength;

            if (! array_key_exists($prefixKey, $maxParPrefixe)) {
                $maxParPrefixe[$prefixKey] = $this->sequenceOfficielleMax($prefixe, $sequenceLength);
            }
            $max = $maxParPrefixe[$prefixKey];

            $dates = $scelles->pluck('auto_created_at')->sort()->values();

            $carnets[] = [
                'prefixe' => $prefixe,
                'debut' => $debut,
                'premier_code' => $prefixe . str_pad($debut, $sequenceLength, '0', STR_PAD_LEFT),
                'dernier_code' => $prefixe . str_pad($debut + 99, $sequenceLength, '0', STR_PAD_LEFT),
                'nb' => $scelles->count(),
                'premier' => (string) $dates->first(),
                'dernier' => (string) $dates->last(),
                'hors_plage' => is_null($max) || $debut > $max + config('sealeds.hors_plage_marge'),
            ];
        }

        usort($carnets, fn ($a, $b) => [$a['prefixe'], $a['debut']] <=> [$b['prefixe'], $b['debut']]);

        return $carnets;
    }

    /**
     * Plus grande séquence d'un scellé de lot pour ce préfixe, null si aucun
     * lot ne le couvre. Tri descendant limité : le moteur remonte l'index sur
     * « code » depuis la fin au lieu de parcourir tout le préfixe. Les codes
     * de longueur anormale (il en existe) sont écartés côté PHP.
     */
    private function sequenceOfficielleMax(string $prefixe, int $sequenceLength): ?int
    {
        $max = null;
        foreach (\App\Services\Sealed\SealedFormatPolicy::ranges() as $range) {
            if (strlen($range['to']) === strlen($prefixe) + $sequenceLength
                && substr($range['to'], 0, strlen($prefixe)) === $prefixe) {
                $max = max($max ?? 0, (int) substr($range['to'], strlen($prefixe)));
            }
        }
        if ($max !== null) {
            return $max;
        }

        if (strlen($prefixe) !== 6 || $sequenceLength !== 8) {
            return null;
        }

        $code = Sealed::where('code', '>=', $prefixe . '00000000')
            ->where('code', '<=', $prefixe . '99999999')
            ->where(function ($query) {
                $query->whereNull('auto_created_at')->orWhereNotNull('lot_id');
            })
            ->orderByDesc('code')
            ->limit(20)
            ->pluck('code')
            ->first(fn ($code) => strlen($code) === 14);

        return $code ? (int) substr($code, 6) : null;
    }

    private function inconnusDepuis(Carbon $depuis)
    {
        // Même format que App\Models\Model : « Y-m-d » serait lu jour/mois
        // inversés par SQL Server en langue française.
        $depuis = config('database.default') == 'mysql'
            ? $depuis->format('Y-m-d H:i:s')
            : $depuis->format('Ymd H:i');

        return PurchaseContentious::with('user')
            ->where('comment', SealedUsage::INCONNU)
            ->where('created_at', '>=', $depuis)
            ->orderBy('created_at')
            ->get();
    }
}
