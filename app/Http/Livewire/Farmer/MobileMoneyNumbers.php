<?php

namespace App\Http\Livewire\Farmer;

use App\Models\Farmer;
use App\Models\FarmerMobileMoneyNumber;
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
        $number->activate();

        $this->alert('success', 'Numéro Mobile Money activé.', [
            'position' => 'top-end',
            'timer' => 3000,
            'toast' => true,
        ]);

        $this->emit('refreshList');
    }

    /**
     * Désactiver un numéro : le producteur se retrouve sans numéro actif tant
     * qu'il n'en réactive pas un.
     */
    public function deactivate($numberId)
    {
        $number = $this->ownedNumberOrFail($numberId);
        $number->deactivate();

        $this->alert('success', 'Numéro Mobile Money désactivé.', [
            'position' => 'top-end',
            'timer' => 3000,
            'toast' => true,
        ]);

        $this->emit('refreshList');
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
