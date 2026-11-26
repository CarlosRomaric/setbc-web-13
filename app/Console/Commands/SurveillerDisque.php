<?php

namespace App\Console\Commands;

use App\Mail\DisquePresquePleinMail;
use App\Services\Systeme\EspaceDisque;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * Prévient par mail quand un disque du serveur dépasse le seuil (90 %).
 *
 * Planifiée toutes les 30 minutes (app/Console/Kernel.php). Pour ne pas noyer
 * les destinataires, une alerte ne repart que si :
 *   - c'est la première depuis que le disque a passé le seuil ;
 *   - le disque a franchi un nouveau palier de 5 % (90 → 95 → 100) ;
 *   - le délai de rappel est écoulé (24 h par défaut).
 * Repassé sous le seuil, le disque est « oublié » : un nouveau dépassement
 * déclenche aussitôt une nouvelle alerte.
 *
 * ⚠️ LE CACHE PEUT LUI-MÊME ÊTRE EN PANNE.
 * Le cache est en fichiers ou dans Redis, deux choses qui cessent d'écrire
 * quand le disque est plein. Un cache illisible ne doit jamais empêcher
 * l'alerte : dans le doute, on envoie. Pour la même raison, la tâche n'utilise
 * ni withoutOverlapping() ni onOneServer(), dont le verrou vit dans ce cache.
 */
class SurveillerDisque extends Command
{
    protected $signature = 'disque:surveiller
        {--seuil= : Seuil d\'alerte en %, remplace celui de la config}
        {--no-mail : Afficher la mesure sans envoyer d\'alerte}';

    protected $description = 'Alerte par mail quand un disque du serveur dépasse le seuil (90 % par défaut)';

    private const CLE_CACHE = 'surveillance-disque:';

    public function handle(EspaceDisque $espace): int
    {
        $seuil = $this->option('seuil') ?? config('setbc.surveillance_disque.seuil', 90);

        // (float) 'abc' vaut 0 : une faute de frappe mettrait le seuil à 0 %
        // et déclencherait une alerte sur n'importe quel disque.
        if (! is_numeric($seuil) || $seuil < 1 || $seuil > 100) {
            $this->error('Seuil invalide « ' . $seuil . ' » : un nombre entre 1 et 100 est attendu.');

            return 1;
        }

        $seuil = (float) $seuil;

        // Même piège : (int) 'abc' vaut 0, soit un mail toutes les 30 minutes.
        $rappel = filter_var(
            config('setbc.surveillance_disque.rappel_heures', 24),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($rappel === false) {
            $this->error('Délai de rappel invalide « ' . config('setbc.surveillance_disque.rappel_heures')
                . ' » : un nombre entier d\'heures, au moins 1, est attendu.');

            return 1;
        }

        $disques = $this->mesurer($espace);

        if (empty($disques)) {
            // Planifiée, la sortie console ne va nulle part : sans report(), une
            // surveillance qui ne mesure rien (open_basedir, droits) resterait
            // muette pour toujours. report() passe par Telescope et l'APM.
            $message = 'Surveillance du disque impossible : aucun dossier lisible parmi '
                . implode(', ', (array) config('setbc.surveillance_disque.chemins', []));
            report(new \RuntimeException($message));
            $this->error($message);

            return 1;
        }

        $this->table(
            ['Dossier', 'Occupé', 'Libre (Go)', 'Total (Go)'],
            array_map(fn ($d) => [
                $d['chemin'], $d['pourcentage'] . ' %',
                round($d['libre'] / 1073741824, 2), round($d['total'] / 1073741824, 2),
            ], $disques)
        );

        $aSignaler = [];
        foreach ($disques as $disque) {
            $cle = self::CLE_CACHE . md5($disque['appareil']);

            if ($disque['pourcentage'] < $seuil) {
                $this->cache(fn () => Cache::forget($cle));
                continue;
            }

            $palier = $this->palier($disque['pourcentage'], $seuil);
            $dernier = $this->cache(fn () => Cache::get($cle));

            if (! is_array($dernier)
                || $palier > ($dernier['palier'] ?? 0)
                || now()->getTimestamp() - ($dernier['envoye_le'] ?? 0) >= $rappel * 3600) {
                $aSignaler[$cle] = $disque + ['palier' => $palier];
            }
        }

        if (empty($aSignaler)) {
            $this->info('Rien à signaler (seuil ' . $seuil . ' %).');

            return 0;
        }

        $destinataires = array_values(array_filter(array_map('trim',
            (array) config('setbc.notifications.disque_presque_plein', [])
        )));

        if ($this->option('no-mail') || empty($destinataires)) {
            $this->warn(count($aSignaler) . ' disque(s) au-dessus du seuil, aucune alerte envoyée'
                . ($this->option('no-mail') ? ' (--no-mail).' : ' (aucun destinataire configuré).'));

            return 0;
        }

        try {
            Mail::to($destinataires)->send(
                new DisquePresquePleinMail(array_values($aSignaler), $seuil, gethostname() ?: 'inconnu')
            );
        } catch (\Throwable $e) {
            // Même raison : sans report(), une alerte qui ne part plus (SES
            // saturé, identifiants expirés) ne laisserait aucune trace.
            report($e);
            $this->error('Échec de l\'envoi de l\'alerte : ' . $e->getMessage());

            return 1;
        }

        foreach ($aSignaler as $cle => $disque) {
            // Sans expiration : l'état est effacé quand le disque repasse sous le seuil.
            $this->cache(fn () => Cache::forever($cle, ['palier' => $disque['palier'], 'envoye_le' => now()->getTimestamp()]));
        }

        $this->info('Alerte envoyée à ' . implode(', ', $destinataires));

        return 0;
    }

    /**
     * Les dossiers surveillés, un seul par disque physique.
     */
    private function mesurer(EspaceDisque $espace): array
    {
        $chemins = (array) config('setbc.surveillance_disque.chemins', [base_path(), storage_path()]);

        $disques = [];
        foreach ($chemins as $chemin) {
            $mesure = $espace->mesurer($chemin);

            if ($mesure === null) {
                $this->warn('Dossier illisible : ' . $chemin);
                continue;
            }

            $disques[$mesure['appareil']] = $disques[$mesure['appareil']] ?? $mesure;
        }

        return array_values($disques);
    }

    /** 90 % → 90, 93 % → 90, 95 % → 95, 100 % → 100 (seuil 90). */
    private function palier(float $pourcentage, float $seuil): float
    {
        return $seuil + floor(($pourcentage - $seuil) / 5) * 5;
    }

    /** Le cache peut être en panne justement parce que le disque est plein. */
    private function cache(callable $action)
    {
        try {
            return $action();
        } catch (\Throwable $e) {
            $this->warn('Cache indisponible (' . $e->getMessage() . ') : l\'alerte part sans anti-doublon.');

            return null;
        }
    }
}
