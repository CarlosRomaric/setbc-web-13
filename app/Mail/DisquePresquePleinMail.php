<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;

/**
 * ============================================================================
 *  « DISQUE DU SERVEUR PRESQUE PLEIN »
 * ============================================================================
 *
 * Envoyé par la commande « disque:surveiller » quand un disque du serveur
 * dépasse le seuil (90 % par défaut, voir config/setbc.php).
 *
 * ⚠️ PAS DE FILE D'ATTENTE, PAS DE VUE BLADE — C'EST VOLONTAIRE.
 * Ce mail doit partir précisément quand le serveur va mal :
 *   - un mail en file d'attente passe par Redis/Horizon, qui s'arrêtent
 *     d'écrire quand le disque est plein ;
 *   - une vue Blade doit être compilée dans storage/framework/views, ce qui
 *     échoue sur un disque plein.
 * Le contenu est donc écrit ici en HTML simple, et la commande l'envoie
 * directement (Mail::send, jamais Mail::queue).
 */
class DisquePresquePleinMail extends Mailable
{
    use Queueable;

    /**
     * @param array<int, array{chemin: string, total: float, libre: float, utilise: float, pourcentage: float}> $disques
     *        les disques au-dessus du seuil
     */
    public function __construct(
        public array $disques,
        public float $seuil,
        public string $serveur
    ) {
    }

    public function build()
    {
        $pire = max(array_column($this->disques, 'pourcentage'));

        return $this->subject(sprintf(
            '[SETBC %s] Disque du serveur plein à %s %%',
            strtoupper((string) config('app.env')),
            $this->nombre($pire)
        ))->html($this->corps());
    }

    private function corps(): string
    {
        $e = fn ($texte) => htmlspecialchars((string) $texte, ENT_QUOTES, 'UTF-8');

        $lignes = '';
        foreach ($this->disques as $disque) {
            $couleur = $disque['pourcentage'] >= 95 ? '#dc3545' : '#fd7e14';
            $lignes .= '<tr>'
                . '<td style="padding:6px 10px;border:1px solid #ddd">' . $e($disque['chemin']) . '</td>'
                . '<td style="padding:6px 10px;border:1px solid #ddd;color:' . $couleur . ';font-weight:bold">'
                . $e($this->nombre($disque['pourcentage'])) . ' %</td>'
                . '<td style="padding:6px 10px;border:1px solid #ddd">' . $e($this->taille($disque['libre'])) . '</td>'
                . '<td style="padding:6px 10px;border:1px solid #ddd">' . $e($this->taille($disque['total'])) . '</td>'
                . '</tr>';
        }

        return '<div style="font-family:Arial,sans-serif;font-size:14px;color:#222">'
            . '<p>Bonjour,</p>'
            . '<p>Sur le serveur <strong>' . $e($this->serveur) . '</strong> (' . $e(config('app.url')) . '), '
            . 'l\'espace disque a dépassé le seuil d\'alerte de <strong>' . $e($this->nombre($this->seuil)) . ' %</strong>.</p>'
            . '<table style="border-collapse:collapse">'
            . '<tr style="background:#f4f4f4">'
            . '<th style="padding:6px 10px;border:1px solid #ddd;text-align:left">Dossier</th>'
            . '<th style="padding:6px 10px;border:1px solid #ddd;text-align:left">Occupé</th>'
            . '<th style="padding:6px 10px;border:1px solid #ddd;text-align:left">Libre</th>'
            . '<th style="padding:6px 10px;border:1px solid #ddd;text-align:left">Total</th>'
            . '</tr>' . $lignes . '</table>'
            . '<p><strong>Ce qui s\'arrête quand le disque est plein :</strong> sessions (déconnexions, erreurs 419), '
            . 'cache et tâches planifiées (statuts des paiements producteurs), pages (vues non compilées), '
            . 'exports Excel et ZIP, envois de pièces, journaux.</p>'
            . '<p><strong>À regarder en premier :</strong> <code>du -sh ' . $e(storage_path()) . '/* | sort -h</code> '
            . '(journaux, ZIP, exports, sauvegardes).</p>'
            . '<p style="color:#777;font-size:12px">Alerte automatique (commande « disque:surveiller »). '
            . 'Elle est renvoyée chaque jour tant que le disque reste au-dessus du seuil, '
            . 'et immédiatement s\'il franchit un nouveau palier de 5 %.</p>'
            . '</div>';
    }

    private function nombre(float $valeur): string
    {
        return number_format($valeur, 1, ',', ' ');
    }

    private function taille(float $octets): string
    {
        $unites = ['o', 'Ko', 'Mo', 'Go', 'To'];
        $i = 0;
        while ($octets >= 1024 && $i < count($unites) - 1) {
            $octets /= 1024;
            $i++;
        }

        return number_format($octets, 2, ',', ' ') . ' ' . $unites[$i];
    }
}
