<?php

namespace App\Http\Livewire\Sealeds;

use App\Models\Agribusiness;
use App\Models\AgribusinessDelegationMapping;
use App\Models\AgribusinessSealedRange;
use Livewire\Component;
use Illuminate\Support\Facades\DB;

class ManageSealeds extends Component
{
    protected $listeners = ['removeSealed'];

    public $agribusiness;
    public $delegationMapping;
    public $showAddForm = false;
    public $sealedRanges = [];

    // Form fields for new sealeds
    public $newRanges = [
        ['from' => '', 'to' => '']
    ];

    protected $rules = [
        'newRanges.*.from' => 'required|string',
        'newRanges.*.to' => 'required|string',
    ];

    protected $messages = [
        'newRanges.*.from.required' => 'Le code de début est requis.',
        'newRanges.*.to.required' => 'Le code de fin est requis.',
    ];

    public function mount($agribusinessId)
    {
        $this->agribusiness = Agribusiness::findOrFail($agribusinessId);

        // Check permissions
        $user = auth()->user();
        if ($user->isDelegation() || $user->isAdmin()) {
            if ($user->delegation_id && $this->agribusiness->delegation_id !== $user->delegation_id) {
                abort(403, 'Accès non autorisé');
            }
            if ($user->departement_id && $this->agribusiness->departement_id !== $user->departement_id) {
                abort(403, 'Accès non autorisé');
            }
        } elseif (!$user->isDeveloper()) {
            abort(403, 'Accès non autorisé');
        }

        // Get or create delegation mapping
        $this->ensureDelegationMapping();
        $this->loadSealedRanges();
    }

    private function ensureDelegationMapping()
    {
        // Try to find existing mapping
        $this->delegationMapping = AgribusinessDelegationMapping::where('agribusiness_reference', $this->agribusiness->reference)
            ->first();

        // If no mapping exists, create one based on agribusiness delegation
        if (!$this->delegationMapping && $this->agribusiness->delegation) {
            $this->delegationMapping = AgribusinessDelegationMapping::create([
                'agribusiness_reference' => $this->agribusiness->reference,
                'delegation_group' => $this->agribusiness->delegation->delegation_name,
            ]);
        }
    }

    public function loadSealedRanges()
    {
        if (!$this->delegationMapping) {
            $this->sealedRanges = [];
            return;
        }

        // Get all sealed ranges for this agribusiness
        $ranges = AgribusinessSealedRange::where('agribusiness_delegation_mapping_id', $this->delegationMapping->id)
            ->orderBy('start_range')
            ->get();

        $this->sealedRanges = $ranges->map(function($range) {
            return [
                'id' => $range->id,
                'from' => $range->start_range,
                'to' => $range->end_range,
            ];
        })->toArray();
    }

    public function render()
    {
        return view('livewire.sealeds.manage-sealeds');
    }

    public function toggleAddForm()
    {
        $this->showAddForm = !$this->showAddForm;
        if (!$this->showAddForm) {
            $this->resetForm();
        }
    }

    public function addRange()
    {
        $this->newRanges[] = ['from' => '', 'to' => ''];
    }

    public function removeRange($index)
    {
        unset($this->newRanges[$index]);
        $this->newRanges = array_values($this->newRanges);
    }

    public function resetForm()
    {
        $this->newRanges = [['from' => '', 'to' => '']];
        $this->resetValidation();
    }

    public function removeSealed($rangeId)
    {
        try {
            $range = AgribusinessSealedRange::findOrFail($rangeId);

            // Check if the range belongs to this agribusiness mapping
            if ($range->agribusiness_delegation_mapping_id !== $this->delegationMapping->id) {
                session()->flash('error', 'Action non autorisée.');
                return;
            }

            $rangeDisplay = "{$range->start_range} - {$range->end_range}";
            $range->delete();

            session()->flash('success', "La plage de scellés {$rangeDisplay} a été retirée avec succès.");
            $this->loadSealedRanges();

            // Refresh the table
            $this->emit('refreshDatatable');

        } catch (\Exception $e) {
            session()->flash('error', 'Une erreur est survenue: ' . $e->getMessage());
        }
    }

    public function assignSealeds()
    {
        $this->validate();

        // Ensure we have a delegation mapping
        if (!$this->delegationMapping) {
            session()->flash('error', 'Aucune délégation associée à cette coopérative.');
            return;
        }

        DB::beginTransaction();
        try {
            $totalAssigned = 0;
            $errors = [];
            $duplicates = [];

            foreach ($this->newRanges as $range) {
                $from = trim($range['from']);
                $to = trim($range['to']);

                if (empty($from) || empty($to)) {
                    continue;
                }

                // Check if this exact range already exists
                $existingRange = AgribusinessSealedRange::where('agribusiness_delegation_mapping_id', $this->delegationMapping->id)
                    ->where('start_range', $from)
                    ->where('end_range', $to)
                    ->first();

                if ($existingRange) {
                    $duplicates[] = "{$from} - {$to}";
                    continue;
                }

                // Create the sealed range
                AgribusinessSealedRange::create([
                    'agribusiness_delegation_mapping_id' => $this->delegationMapping->id,
                    'start_range' => $from,
                    'end_range' => $to,
                ]);
                $totalAssigned++;
            }

            if (!empty($duplicates)) {
                session()->flash('warning', 'Certaines plages existent déjà: ' . implode(', ', $duplicates));
            }

            if (!empty($errors)) {
                session()->flash('error', implode('<br>', $errors));
            }

            if ($totalAssigned > 0) {
                DB::commit();
                session()->flash('success', $totalAssigned . ' plage(s) de scellés ont été assignées avec succès.');
                $this->loadSealedRanges();
                $this->toggleAddForm();

                // Refresh the table
                $this->emit('refreshDatatable');
            } else {
                DB::rollBack();
                if (empty($duplicates)) {
                    session()->flash('error', 'Aucune plage de scellés n\'a pu être assignée.');
                }
            }

        } catch (\Exception $e) {
            DB::rollBack();
            session()->flash('error', 'Une erreur est survenue: ' . $e->getMessage());
        }
    }
}
