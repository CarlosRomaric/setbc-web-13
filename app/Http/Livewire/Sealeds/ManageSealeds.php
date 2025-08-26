<?php

namespace App\Http\Livewire\Sealeds;

use App\Models\Agribusiness;
use App\Models\AgribusinessSealed;
use App\Models\Sealed;
use Livewire\Component;
use Illuminate\Support\Facades\DB;

class ManageSealeds extends Component
{
    protected $listeners = ['removeSealed'];

    public $agribusiness;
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
        if ($user->isDelegation()) {
            if ($user->delegation_id && $this->agribusiness->delegation_id !== $user->delegation_id) {
                abort(403, 'Accès non autorisé');
            }
            if ($user->departement_id && $this->agribusiness->departement_id !== $user->departement_id) {
                abort(403, 'Accès non autorisé');
            }
        } elseif (!$user->isDeveloper()) {
            abort(403, 'Accès non autorisé');
        }

        $this->loadSealedRanges();
    }

    public function loadSealedRanges()
    {
        // Get all sealeds assigned to this agribusiness and group them into ranges
        $sealeds = AgribusinessSealed::where('agribusiness_id', $this->agribusiness->id)
            ->join('sealeds', 'agribusiness_sealeds.sealed_id', '=', 'sealeds.id')
            ->orderBy('sealeds.code')
            ->pluck('sealeds.code')
            ->toArray();

        $this->sealedRanges = $this->groupIntoRanges($sealeds);
    }

    private function groupIntoRanges($codes)
    {
        if (empty($codes)) {
            return [];
        }

        $ranges = [];
        $currentRange = ['from' => $codes[0], 'to' => $codes[0], 'count' => 1];

        for ($i = 1; $i < count($codes); $i++) {
            // Check if codes are consecutive
            if ($this->areConsecutive($currentRange['to'], $codes[$i])) {
                $currentRange['to'] = $codes[$i];
                $currentRange['count']++;
            } else {
                $ranges[] = $currentRange;
                $currentRange = ['from' => $codes[$i], 'to' => $codes[$i], 'count' => 1];
            }
        }
        $ranges[] = $currentRange;

        return $ranges;
    }

    private function areConsecutive($code1, $code2)
    {
        // Extract numeric parts and check if consecutive
        $num1 = preg_replace('/[^0-9]/', '', $code1);
        $num2 = preg_replace('/[^0-9]/', '', $code2);
        
        if (is_numeric($num1) && is_numeric($num2)) {
            return (intval($num2) - intval($num1)) === 1;
        }
        
        return false;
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

    public function removeSealed($agribusinessSealedId)
    {
        try {
            $agribusinessSealed = AgribusinessSealed::findOrFail($agribusinessSealedId);
            
            // Check if the sealed belongs to this agribusiness
            if ($agribusinessSealed->agribusiness_id !== $this->agribusiness->id) {
                session()->flash('error', 'Action non autorisée.');
                return;
            }
            
            // Check if the sealed has been used
            if ($agribusinessSealed->sealed->statut === 'USED') {
                session()->flash('error', 'Ce scellé a déjà été utilisé et ne peut pas être retiré.');
                return;
            }
            
            $sealedCode = $agribusinessSealed->sealed->code;
            $agribusinessSealed->delete();
            
            session()->flash('success', "Le scellé {$sealedCode} a été retiré avec succès.");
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

        DB::beginTransaction();
        try {
            $totalAssigned = 0;
            $errors = [];
            $missingSealeds = [];

            foreach ($this->newRanges as $range) {
                $from = $range['from'];
                $to = $range['to'];

                // Extract parts from the codes - support both formats
                $fromIsNumeric = preg_match('/^\d+$/', $from);
                $toIsNumeric = preg_match('/^\d+$/', $to);
                
                $prefix = '';
                $numberLength = 0;
                
                if ($fromIsNumeric && $toIsNumeric) {
                    // Pure numeric format
                    $startNum = intval($from);
                    $endNum = intval($to);
                    $numberLength = strlen($from);
                } else {
                    // Alphanumeric format
                    preg_match('/([A-Z]+)(\d+)/', $from, $fromMatches);
                    preg_match('/([A-Z]+)(\d+)/', $to, $toMatches);
                    
                    if (empty($fromMatches) || empty($toMatches)) {
                        $errors[] = "Format invalide pour la plage: {$from} - {$to}";
                        continue;
                    }
                    
                    $prefix = $fromMatches[1];
                    $toPrefix = $toMatches[1];
                    
                    if ($prefix !== $toPrefix) {
                        $errors[] = "Préfixe différent dans la plage: {$from} - {$to}";
                        continue;
                    }
                    
                    $startNum = intval($fromMatches[2]);
                    $endNum = intval($toMatches[2]);
                    $numberLength = strlen($fromMatches[2]);
                }

                if ($startNum > $endNum) {
                    $errors[] = "Plage invalide: {$from} - {$to}";
                    continue;
                }

                // Check and assign sealeds
                for ($i = $startNum; $i <= $endNum; $i++) {
                    if ($prefix === '') {
                        $code = str_pad($i, $numberLength, '0', STR_PAD_LEFT);
                    } else {
                        $code = $prefix . str_pad($i, $numberLength, '0', STR_PAD_LEFT);
                    }
                    
                    $sealed = Sealed::where('code', $code)->first();
                    
                    if (!$sealed) {
                        $missingSealeds[] = $code;
                        continue;
                    }
                    
                    // Check if already assigned to this agribusiness
                    $exists = AgribusinessSealed::where('agribusiness_id', $this->agribusiness->id)
                        ->where('sealed_id', $sealed->id)
                        ->exists();
                    
                    if (!$exists) {
                        AgribusinessSealed::create([
                            'agribusiness_id' => $this->agribusiness->id,
                            'sealed_id' => $sealed->id,
                            'assigned_by' => auth()->id(),
                            'assigned_at' => now(),
                        ]);
                        $totalAssigned++;
                    }
                }
            }

            if (!empty($missingSealeds)) {
                session()->flash('warning', 'Certains scellés n\'existent pas: ' . implode(', ', array_slice($missingSealeds, 0, 5)) . (count($missingSealeds) > 5 ? '...' : ''));
            }

            if (!empty($errors)) {
                session()->flash('error', implode('<br>', $errors));
            }

            if ($totalAssigned > 0) {
                DB::commit();
                session()->flash('success', $totalAssigned . ' scellés ont été assignés avec succès.');
                $this->loadSealedRanges();
                $this->toggleAddForm();
                
                // Refresh the table
                $this->emit('refreshDatatable');
            } else {
                DB::rollBack();
                session()->flash('error', 'Aucun scellé n\'a pu être assigné.');
            }

        } catch (\Exception $e) {
            DB::rollBack();
            session()->flash('error', 'Une erreur est survenue: ' . $e->getMessage());
        }
    }
}