<?php

namespace App\Http\Livewire\Farmer;

use Illuminate\Support\Facades\Gate;

/** Boutons d'une parcelle, communs aux tables Farmer\PlotTable et Plot\PlotTable. */
final class PlotActions
{
    /** @return \Illuminate\Contracts\View\View|null */
    public static function render($row)
    {
        if (! Gate::check('PARCELLE EDITION') && ! Gate::check('PARCELLE DETAIL')) {
            return null;
        }

        $nameOne = $nameTwo = $linkTwo = '';

        if (Gate::check('PARCELLE EDITION')) {
            $nameOne = 'Modifier';
        }
        if (Gate::check('PARCELLE DETAIL')) {
            $nameTwo = 'Détail';
            $linkTwo = route('backend.plots.show', ['plot' => $row->id]);
        }

        return view('backend.plot.actions', compact('nameOne', 'nameTwo', 'linkTwo', 'row'));
    }
}
