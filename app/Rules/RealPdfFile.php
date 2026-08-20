<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;

/**
 * ============================================================================
 *  CE FICHIER EST-IL VRAIMENT UN PDF ?
 * ============================================================================
 *
 * ⚠️ POURQUOI « mimes:pdf » NE SUFFIT PAS ICI, ALORS QU'IL SUFFIT AILLEURS.
 *
 * La règle « mimes » de Laravel devine le type d'un fichier envoyé en inspectant
 * son contenu — sauf quand le fichier passe par LIVEWIRE. Livewire range d'abord
 * le fichier dans un dossier temporaire sous un nom tiré au hasard qui CONSERVE
 * l'extension, puis demande son type au système de fichiers, lequel répond
 * d'après cette extension. Résultat : n'importe quel fichier renommé « .pdf »
 * franchit « mimes:pdf » sans encombre. Ce n'est pas une supposition — le test
 * ManageUserManualsTest le vérifiait, et il a échoué.
 *
 * Ce que ça coûterait : ces documents sont mis en téléchargement depuis un écran
 * officiel de la plateforme. Un exécutable servi là porte la caution de
 * l'application ; l'utilisateur qui l'ouvre a toutes les raisons de faire
 * confiance. On ne s'en remet donc pas au nom du fichier.
 *
 * CE QU'ON REGARDE. Les cinq premiers octets d'un PDF sont toujours « %PDF- »
 * (norme ISO 32000, § 7.5.2). C'est une signature, pas une preuve de validité :
 * un PDF corrompu la porte aussi. Mais elle écarte ce qui n'a jamais eu la
 * moindre chance d'en être un — exécutable, archive, image, script.
 */
class RealPdfFile implements Rule
{
    public function passes($attribute, $value): bool
    {
        // Pas un fichier envoyé : rien à examiner. Les règles « required » et
        // « file » traitent ce cas, ce n'est pas à celle-ci de le faire.
        if (! is_object($value) || ! method_exists($value, 'getRealPath')) {
            return false;
        }

        $path = $value->getRealPath();

        if (! $path || ! is_readable($path)) {
            return false;
        }

        // On lit CINQ octets, pas le fichier entier : un manuel de 8 Mo n'a
        // aucune raison d'être chargé en mémoire pour vérifier son en-tête.
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return false;
        }

        $header = fread($handle, 5);
        fclose($handle);

        return $header === '%PDF-';
    }

    public function message(): string
    {
        return 'Le document doit être un vrai fichier PDF.';
    }
}
