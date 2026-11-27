<?php

namespace App\Services\Systeme;

/**
 * Mesure l'occupation du disque qui porte un dossier.
 *
 * Isolé dans une classe à part pour une seule raison : les tests remplacent
 * cette mesure par une fausse (« le disque est à 93 % ») sans avoir à remplir
 * réellement un disque.
 */
class EspaceDisque
{
    /**
     * @return array{chemin: string, appareil: string, total: float, libre: float, utilise: float, pourcentage: float}|null
     *         null si le dossier est illisible (chemin absent, droits).
     */
    public function mesurer(string $chemin): ?array
    {
        $total = @disk_total_space($chemin);
        $libre = @disk_free_space($chemin);

        if ($total === false || $libre === false || $total <= 0) {
            return null;
        }

        // Deux dossiers sur le même disque ont le même numéro d'appareil : on ne
        // signale alors le disque qu'une fois (le code et storage/ partagent
        // aujourd'hui le même disque en PROD).
        $stat = @stat($chemin);

        return [
            'chemin' => $chemin,
            'appareil' => $stat ? (string) $stat['dev'] : $chemin,
            'total' => (float) $total,
            'libre' => (float) $libre,
            'utilise' => (float) ($total - $libre),
            'pourcentage' => round(($total - $libre) / $total * 100, 2),
        ];
    }
}
