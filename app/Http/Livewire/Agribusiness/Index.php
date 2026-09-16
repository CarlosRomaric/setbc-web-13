<?php

namespace App\Http\Livewire\Agribusiness;

use Livewire\Component;

/**
 * L'enveloppe de l'écran des coopératives : le bouton d'export, le bouton
 * d'ajout, et le tableau.
 *
 * ⚠️ Elle transporte la délégation PRÉSÉLECTIONNÉE jusqu'au tableau. C'est le
 * chemin par lequel « Consulter les coopératives », depuis une délégation
 * régionale, arrive préréglé — sans poser quoi que ce soit en session, donc
 * sans rester collé à cette délégation sur les écrans suivants.
 */
class Index extends Component
{
    /** L'identifiant de la délégation à préfiltrer, ou null. */
    public $delegationPreselectionnee;

    public function mount($delegationPreselectionnee = null)
    {
        $this->delegationPreselectionnee = $delegationPreselectionnee;
    }

    public function render()
    {
        return view('livewire.agribusiness.index');
    }
}
