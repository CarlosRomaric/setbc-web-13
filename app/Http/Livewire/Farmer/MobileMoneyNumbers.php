<?php

namespace App\Http\Livewire\Farmer;

use App\Jobs\StoreFarmerHashInRedisJob;
use App\Models\Departement;
use App\Models\Farmer;
use App\Models\FarmerMobileMoneyNumber;
use Illuminate\Support\Facades\Log;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

/**
 * ============================================================================
 *  MODALE — HISTORIQUE DES NUMÉROS MOBILE MONEY D'UN PRODUCTEUR
 * ============================================================================
 *
 * Ouverte depuis la colonne « Actions » du tableau des producteurs. Elle liste
 * TOUS les numéros Mobile Money que le producteur a désignés au fil du temps, le
 * numéro actif en tête, et permet d'en activer/désactiver un.
 *
 * Règle métier tenue ici : un seul numéro actif à la fois. On ne fait que
 * basculer le statut de numéros DÉJÀ enregistrés (confirmés un jour par OTP) —
 * on n'en ajoute pas de nouveau depuis cette modale, pour ne pas court-circuiter
 * la confirmation par code. La bascule elle-même vit dans le modèle
 * (FarmerMobileMoneyNumber::activate / deactivate), source unique de l'invariant.
 */
class MobileMoneyNumbers extends ModalComponent
{
    use LivewireAlert;

    /** Le producteur dont on gère les numéros. Résolu par binding depuis l'id passé à openModal. */
    public Farmer $farmer;

    public function mount(Farmer $farmer)
    {
        $this->farmer = $farmer;
    }

    /**
     * Activer un numéro : il devient le seul actif du producteur (l'ancien actif
     * repasse en inactif). On vérifie que le numéro appartient bien à ce producteur
     * avant d'agir — jamais celui d'un autre.
     */
    public function activate($numberId)
    {
        $number = $this->ownedNumberOrFail($numberId);

        // activate() ne fait rien si le numéro est DÉJÀ actif. On note donc
        // l'état d'avant : sans ça, un double clic relancerait une régénération
        // complète de l'archive alors que rien n'a changé.
        $etaitActif = $number->isActive();

        $number->activate();

        $this->alert('success', 'Numéro Mobile Money activé.', [
            'position' => 'top-end',
            'timer' => 3000,
            'toast' => true,
        ]);

        if (! $etaitActif) {
            $this->regenererArchiveProducteurs();
        }

        $this->emit('refreshList');
    }

    /**
     * Désactiver un numéro : le producteur se retrouve sans numéro actif tant
     * qu'il n'en réactive pas un.
     */
    public function deactivate($numberId)
    {
        $number = $this->ownedNumberOrFail($numberId);

        // Même précaution qu'à l'activation : deactivate() ne fait rien si le
        // numéro est déjà inactif.
        $etaitActif = $number->isActive();

        $number->deactivate();

        $this->alert('success', 'Numéro Mobile Money désactivé.', [
            'position' => 'top-end',
            'timer' => 3000,
            'toast' => true,
        ]);

        if ($etaitActif) {
            $this->regenererArchiveProducteurs();
        }

        $this->emit('refreshList');
    }

    /**
     * ============================================================================
     *  RELANCER L'ARCHIVE ZIP DE LA DÉLÉGATION RÉGIONALE DU PRODUCTEUR
     * ============================================================================
     *
     * POURQUOI. L'archive téléchargée par le mobile (/api/v1/farmers-archive)
     * porte, pour chaque producteur, son `receiver_reference` : le numéro Mobile
     * Money ACTIF vers lequel l'argent doit partir (Farmer::toArchiveArray()).
     * Changer le numéro actif sans refaire l'archive laisse le mobile travailler
     * avec l'ANCIEN numéro — c'est de l'argent qui part vers le mauvais
     * téléphone.
     *
     * ⚠️ JAMAIS EN SYNCHRONE. `zip:farmer` parcourt TOUS les producteurs de la
     * délégation et écrit un JSON puis un ZIP. Appelée ici directement, la
     * modale resterait figée jusqu'au délai d'expiration. D'où la file d'attente
     * — et un message qui annonce le lancement, pas la fin.
     *
     * ⚠️ LE DÉLAI DE DEUX MINUTES EST VOLONTAIRE. Combiné à l'unicité par
     * délégation portée par le travail, il laisse à l'utilisateur le temps
     * d'enchaîner plusieurs numéros : une seule régénération partira, et elle
     * verra l'état final.
     *
     * ⚠️ LA VÉRIFICATION DU DÉPARTEMENT N'EST PAS DÉFENSIVE, ELLE EST REQUISE.
     * `zip:farmer` fait `Departement::whereName(...)->first()->delegation_id`
     * sans contrôle : un département vide ou absent de la table `departements`
     * tue la commande sur un « Attempt to read property on null ». Dans une file
     * d'attente, personne ne le voit — l'utilisateur a simplement un fichier qui
     * ne se met jamais à jour. On préfère ne rien lancer et le journaliser.
     *
     * ⚠️ EN LOCAL, LA TABLE `departements` EST VIDE : aucune régénération ne
     * partira jamais depuis un poste de développement. Ce n'est pas une panne,
     * c'est l'état de la base de dev — et c'est ce que cette vérification
     * protège en QA et en production.
     */
    private function regenererArchiveProducteurs(): void
    {
        $departement = trim((string) $this->farmer->departement);

        if ($departement === '') {
            Log::info(
                "Archive producteurs non régénérée : le producteur {$this->farmer->identifier} "
                    . "n'a pas de département."
            );

            return;
        }

        if (! Departement::whereName($departement)->value('delegation_id')) {
            Log::info(
                "Archive producteurs non régénérée : le département « {$departement} » "
                    . "(producteur {$this->farmer->identifier}) n'est rattaché à aucune délégation."
            );

            return;
        }

        StoreFarmerHashInRedisJob::dispatch($departement)
            ->delay(now()->addMinutes(2));

        $this->alert('info', 'Mise à jour du fichier producteurs lancée.', [
            'position' => 'top-end',
            'timer' => 4000,
            'toast' => true,
            'text' => 'Le téléchargement mobile de la délégation sera actualisé dans quelques minutes.',
        ]);
    }

    /** Récupère le numéro seulement s'il appartient à ce producteur ; sinon 404. */
    private function ownedNumberOrFail($numberId): FarmerMobileMoneyNumber
    {
        return $this->farmer->mobileMoneyNumbers()
            ->whereKey($numberId)
            ->firstOrFail();
    }

    public function render()
    {
        // Le numéro actif d'abord, puis du plus récent au plus ancien.
        $numbers = $this->farmer->mobileMoneyNumbers()
            ->orderByRaw("CASE WHEN status = '" . FarmerMobileMoneyNumber::STATUS_ACTIVE . "' THEN 0 ELSE 1 END")
            ->orderBy('created_at', 'desc')
            ->get();

        return view('livewire.farmer.mobile-money-numbers', compact('numbers'));
    }
}
