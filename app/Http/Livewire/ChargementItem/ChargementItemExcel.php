<?php

namespace App\Http\Livewire\ChargementItem;

use App\Jobs\ExportChargementItemDataJob;
use App\Services\Chargement\ChargementListService;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

/**
 * ============================================================================
 *  EXPORTER LES ÉLÉMENTS D'UN CHARGEMENT — TOUJOURS LE CHARGEMENT ENTIER
 * ============================================================================
 *
 * Cette fenêtre demande une adresse e-mail, et rien d'autre. Le travail part
 * ensuite à ExportChargementItemDataJob : le classeur est préparé en tâche de
 * fond puis envoyé par mail.
 *
 * ----------------------------------------------------------------------------
 *  CE QUI A ÉTÉ RETIRÉ, ET POURQUOI
 * ----------------------------------------------------------------------------
 *
 * La fenêtre demandait une période. Elle a connu deux états successifs :
 *
 *   1. dates OBLIGATOIRES, avec une fin calculée d'office à « début + 7 jours »
 *      et un champ de fin en lecture seule. L'utilisateur ne choisissait donc
 *      pas une période : il choisissait un point de départ et recevait une
 *      semaine. Un chargement étalé sur trois semaines demandait trois
 *      extractions, à recoller à la main ;
 *   2. dates FACULTATIVES, deux champs vides valant « tout le chargement ».
 *
 * Elles disparaissent maintenant tout à fait. **Un chargement est déjà un
 * périmètre** : il a un début, une fin, et un contenu arrêté. Découper son
 * contenu par dates de saisie ne répond à aucune question métier — on veut les
 * éléments DE CE chargement, pas ceux qui ont été scannés un mardi. Les deux
 * champs ne servaient plus qu'à produire des fichiers partiels, et un fichier
 * partiel qui ne dit pas qu'il l'est finit toujours par être pris pour le tout.
 *
 * ⚠️ CE N'EST PAS QU'UNE SUPPRESSION DE CONTRÔLE. Les dates bornaient aussi, par
 * effet de bord, le VOLUME extrait. En les retirant, on retire ce garde-fou
 * accidentel : c'est le filtre sur le chargement qui doit tenir le périmètre, et
 * il est pour cette raison EXIGÉ côté job — voir ExportChargementItemDataJob,
 * qui refuse d'exporter quoi que ce soit sans chargement ciblé.
 */
class ChargementItemExcel extends ModalComponent
{
    use LivewireAlert;

    public $email;

    public $queryChargementItem;

    public $referenceChargement;

    public $emailError;

    public function rules()
    {
        return [
            'email' => 'required|email',
        ];
    }

    public function exportSelected()
    {
        $this->emailError = '';

        // L'adresse est la seule donnée obligatoire, et elle est validée ICI et
        // pas seulement dans le navigateur : c'est elle qui décide où part le
        // fichier.
        if (empty($this->email)) {
            $this->emailError = 'Veuillez renseigner l\'email';
            $this->alert('error', 'Veuillez renseigner l\'email');

            return;
        }

        // ⚠️ rules() existait mais n'était jamais appelée : une adresse mal
        // saisie (un « @ » oublié, une virgule à la place du point) partait quand même, et le
        // mail se perdait sans que personne ne le sache. On la vérifie donc ICI,
        // tant que l'utilisateur a encore la fenêtre sous les yeux.
        $this->email = trim($this->email);

        if (! filter_var($this->email, FILTER_VALIDATE_EMAIL)) {
            $this->emailError = 'Adresse email invalide';
            $this->alert('error', 'Adresse email invalide');

            return;
        }

        // Sans chargement ciblé, le job refuse d'exporter (voir
        // ExportChargementItemDataJob::requete()) — à raison, mais en silence.
        // On le dit ici plutôt que d'annoncer un fichier qui ne viendra pas.
        if (empty($this->queryChargementItem['chargement_id'] ?? null)) {
            $this->alert('error', 'Chargement introuvable : rechargez la page puis relancez l\'export.');

            return;
        }

        // 🔐 L'IDENTITÉ VIENT DE LA SESSION, JAMAIS DU NAVIGATEUR.
        //
        // $queryChargementItem est une propriété PUBLIQUE de ce composant : en
        // Livewire 2, elle fait l'aller-retour avec le navigateur à chaque
        // échange, et rien n'empêche de la modifier en chemin. Or c'est le
        // « userId » qui décide du périmètre de l'export. Un gérant qui y
        // glissait l'identifiant d'un compte national exportait avec les droits
        // de ce compte — le chargement d'une autre coopérative, par exemple.
        //
        // On écrase donc la valeur reçue par celle du compte réellement
        // connecté. Le chargement_id, lui, peut rester celui du navigateur : le
        // job vérifie qu'il appartient au périmètre de CE compte.
        $criteres = is_array($this->queryChargementItem) ? $this->queryChargementItem : [];
        $criteres['userId'] = auth()->id();

        // 🔐 LE PÉRIMÈTRE EST VÉRIFIÉ ICI, AVANT D'ANNONCER QUOI QUE CE SOIT.
        //
        // Le job le revérifie, mais il tourne plus tard, dans un worker : un
        // refus là-bas ne peut plus se dire que par mail. Ici, l'utilisateur a
        // encore la fenêtre sous les yeux : on lui répond tout de suite, et on
        // ne lui promet pas un fichier qui ne viendra pas.
        //
        // C'est la MÊME règle que l'écran des chargements et que le job
        // (ChargementListService::contient) : une seule source, trois usages.
        // auth()->user() est testé d'abord : sans compte (session expirée), le
        // service ne peut pas être construit — et il n'y a de toute façon
        // aucun périmètre à accorder.
        if (! auth()->user()
            || ! (new ChargementListService(auth()->user()))->contient($criteres['chargement_id'])) {
            $this->alert('error', 'Ce chargement n\'est pas accessible depuis votre compte.');

            return;
        }

        ExportChargementItemDataJob::dispatch(
            $criteres,
            $this->email,
            $this->nomDuFichier()
        );

        $this->closeModal();
        $this->alert('success', 'Votre fichier est en cours de préparation, il vous sera envoyé par email une fois le fichier prêt');
    }

    /**
     * Le nom du classeur envoyé par mail.
     *
     * Il porte la référence du chargement : c'est désormais le seul périmètre
     * possible, et c'est ce qui permet de distinguer deux fichiers reçus le même
     * jour sans les ouvrir.
     */
    private function nomDuFichier(): string
    {
        return 'document-liste-des-éléments-du-chargement-' . $this->referenceChargement;
    }

    public function render()
    {
        return view('livewire.chargement-item.chargement-item-excel');
    }
}
