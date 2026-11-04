<?php

namespace App\Http\Livewire\Concerns;

use Illuminate\Support\Facades\Validator;

/**
 * ============================================================================
 *  LE CONTRÔLE DE L'ADRESSE EMAIL DES FENÊTRES D'EXTRACTION
 * ============================================================================
 *
 * Toutes les fenêtres d'export Excel fonctionnent de la même façon : on saisit
 * une adresse, on clique, un job part en file d'attente, et le fichier arrive
 * par mail quand il est prêt. Ce trait vérifie l'adresse AVANT la mise en file.
 *
 * ⚠️ POURQUOI CE CONTRÔLE EXISTE — INCIDENTS PROD
 *
 * Seul le champ VIDE était refusé. Des adresses comme « zongo445yahoo.fr »,
 * « coopcagct » ou « banysalimata1@gmail.;com » passaient donc : le job
 * écrivait son classeur, puis Swiftmailer rejetait l'adresse à l'envoi
 * (Swift_RfcComplianceException dans Horizon). Pire : le mail d'échec de
 * failed(), adressé au même endroit, échouait lui aussi. L'utilisateur ne
 * recevait rien et ne savait pas pourquoi.
 *
 * Le « type="email" » du champ ne protège pas : le navigateur ne le contrôle
 * qu'à la soumission d'un <form>, et ces boutons passent par « wire:click ».
 *
 * ⚠️ POURQUOI « email:rfc,filter » — LES DEUX CONTRÔLES ENSEMBLE
 *
 * - « rfc » est EXACTEMENT le contrôle que Swiftmailer applique à l'envoi
 *   (Egulias RFCValidation, dans Swift_Mime_Headers_MailboxHeader). Une adresse
 *   acceptée ici ne peut donc plus être refusée par le mail : c'est garanti par
 *   construction, pas seulement constaté sur des exemples.
 * - « filter » (FILTER_VALIDATE_EMAIL de PHP) ajoute un refus des adresses
 *   atypiques que la norme tolère mais qu'aucun utilisateur ne saisit
 *   volontairement : « user@gmail » sans extension, caractères accentués,
 *   commentaires entre parenthèses.
 *
 * UTILISATION — le composant doit avoir les propriétés publiques $email et
 * $emailError, et utiliser le trait LivewireAlert (pour $this->alert()) :
 *
 *     if (! $this->emailExportValide()) {
 *         return;
 *     }
 */
trait ValidatesExportEmail
{
    /**
     * Nettoie puis vérifie l'adresse saisie.
     *
     * ⚠️ L'ADRESSE EST MODIFIÉE : les espaces d'un copier-coller sont retirés
     * de $this->email lui-même. C'est donc l'adresse NETTOYÉE qui partira dans
     * le job. Valider la version nettoyée mais transmettre la brute ferait
     * revenir l'incident : Swiftmailer refuse aussi les espaces.
     *
     * @return bool true si l'adresse est utilisable ; false sinon, après avoir
     *              rempli $emailError et affiché l'alerte à l'utilisateur.
     */
    protected function emailExportValide(): bool
    {
        // (string) : un champ jamais touché vaut null, et trim(null) est
        // déprécié à partir de PHP 8.1.
        $this->email = trim((string) $this->email);

        if (Validator::make(['email' => $this->email], ['email' => 'required|email:rfc,filter'])->fails()) {
            $this->emailError = 'Veuillez renseigner une adresse email valide';
            $this->alert('error', $this->emailError);

            return false;
        }

        return true;
    }
}
