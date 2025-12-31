<?php

namespace App\Http\Livewire\Sealeds;

use App\Models\Agribusiness;
use App\Models\AgribusinessDelegationMapping;
use App\Models\AgribusinessSealedRange;
use Livewire\Component;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ManageSealeds extends Component
{
    use WithFileUploads;

    protected $listeners = ['removeSealed'];

    public $agribusiness;
    public $delegationMapping;
    public $showAddForm = false;
    public $showExcelUpload = false;
    public $sealedRanges = [];

    // Form fields for new sealeds
    public $newRanges = [
        ['from' => '', 'to' => '']
    ];

    // Excel upload fields
    public $excelFile;
    public $excelPreviewData = [];
    public $excelStats = [];
    public $showExcelPreview = false;
    public $isProcessingExcel = false;

    /**
     * Delegation code mapping for extracting delegation from reference
     */
    protected $delegationMapping_codes = [
        '07' => 'DIVO',
        '01' => 'ABENGOUROU',
        '12' => 'SOUBRE',
        '02' => 'ABIDJAN',
        '03' => 'ABOISSO',
        '05' => 'BONGOUANOU',
        '08' => 'DUEKOUE',
        '10' => 'MAN',
        '13' => 'YAMOUSSOUKRO',
        '09' => 'GAGNOA',
        '06' => 'DALOA',
        '04' => 'AGBOVILLE',
        '11' => 'SAN-PEDRO'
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

    // =========================================================================
    // Excel Upload Methods
    // =========================================================================

    public function toggleExcelUpload()
    {
        $this->showExcelUpload = !$this->showExcelUpload;
        if (!$this->showExcelUpload) {
            $this->resetExcelForm();
        }
    }

    public function resetExcelForm()
    {
        $this->excelFile = null;
        $this->excelPreviewData = [];
        $this->excelStats = [];
        $this->showExcelPreview = false;
        $this->isProcessingExcel = false;
    }

    public function updatedExcelFile()
    {
        $this->validate([
            'excelFile' => 'required|file|mimes:xlsx,xls|max:51200',
        ], [
            'excelFile.required' => 'Veuillez sélectionner un fichier Excel.',
            'excelFile.mimes' => 'Le fichier doit être au format Excel (.xlsx ou .xls).',
            'excelFile.max' => 'Le fichier ne doit pas dépasser 50 Mo.',
        ]);

        $this->processExcelFile();
    }

    public function processExcelFile()
    {
        if (!$this->excelFile) {
            return;
        }

        $this->isProcessingExcel = true;

        try {
            $cooperativesData = [];
            $fileName = $this->excelFile->getClientOriginalName();

            $spreadsheet = IOFactory::load($this->excelFile->getRealPath());

            foreach ($spreadsheet->getSheetNames() as $sheetName) {
                $sheet = $spreadsheet->getSheetByName($sheetName);
                $sheetData = $sheet->toArray(null, true, true, false);

                // Find the header row
                $headerRow = null;
                foreach ($sheetData as $idx => $row) {
                    $rowStr = strtoupper(implode(' ', array_filter($row, function ($val) {
                        return $val !== null && $val !== '';
                    })));
                    if (strpos($rowStr, 'CODE OPERATEUR') !== false || strpos($rowStr, 'SIGLE OPERATEUR') !== false) {
                        $headerRow = $idx;
                        break;
                    }
                }

                if ($headerRow !== null) {
                    // Get headers
                    $headers = [];
                    foreach ($sheetData[$headerRow] as $i => $col) {
                        $headers[$i] = $col !== null ? strtoupper(trim((string)$col)) : "COL_$i";
                    }

                    // Find relevant columns
                    $codeCol = $sigleCol = $debutCol = $finCol = $delegationCol = null;

                    foreach ($headers as $i => $colUpper) {
                        if (strpos($colUpper, 'CODE') !== false && strpos($colUpper, 'OPERATEUR') !== false) {
                            $codeCol = $i;
                        } elseif (strpos($colUpper, 'SIGLE') !== false && strpos($colUpper, 'OPERATEUR') !== false) {
                            $sigleCol = $i;
                        } elseif ((strpos($colUpper, 'DEDUT') !== false || strpos($colUpper, 'DEBUT') !== false || strpos($colUpper, 'START') !== false)
                            && (strpos($colUpper, 'SERIE') !== false || strpos($colUpper, 'NUMERO') !== false)) {
                            $debutCol = $i;
                        } elseif (strpos($colUpper, 'FIN') !== false
                            && (strpos($colUpper, 'SERIE') !== false || strpos($colUpper, 'NUMERO') !== false)) {
                            $finCol = $i;
                        } elseif (strpos($colUpper, 'DELEGATION') !== false || strpos($colUpper, 'DÉLÉGATION') !== false
                            || strpos($colUpper, 'REGION') !== false || strpos($colUpper, 'RÉGION') !== false
                            || strpos($colUpper, 'ZONE') !== false) {
                            $delegationCol = $i;
                        }
                    }

                    // Extract data if essential columns found
                    if (($codeCol !== null || $sigleCol !== null) && $debutCol !== null && $finCol !== null) {
                        for ($idx = $headerRow + 1; $idx < count($sheetData); $idx++) {
                            $row = $sheetData[$idx];

                            $code = ($codeCol !== null && isset($row[$codeCol]) && $row[$codeCol] !== null)
                                ? trim((string)$row[$codeCol]) : null;
                            $sigle = ($sigleCol !== null && isset($row[$sigleCol]) && $row[$sigleCol] !== null)
                                ? trim((string)$row[$sigleCol]) : null;
                            $debut = ($debutCol !== null && isset($row[$debutCol]) && $row[$debutCol] !== null)
                                ? trim((string)$row[$debutCol]) : null;
                            $fin = ($finCol !== null && isset($row[$finCol]) && $row[$finCol] !== null)
                                ? trim((string)$row[$finCol]) : null;
                            $delegation = ($delegationCol !== null && isset($row[$delegationCol]) && $row[$delegationCol] !== null)
                                ? trim((string)$row[$delegationCol]) : null;

                            // Determine reference
                            $reference = null;
                            if ($code && preg_match('/^(SC|A)/i', $code)) {
                                $reference = $code;
                            } elseif ($sigle && preg_match('/^(SC|A)/i', $sigle)) {
                                $reference = $sigle;
                            }

                            if ($reference && $debut && $fin && $debut !== 'nan' && $fin !== 'nan') {
                                // Try to extract delegation from filename
                                if (!$delegation) {
                                    $fileUpper = strtoupper($fileName);
                                    if (strpos($fileUpper, 'DUEKOUE') !== false) {
                                        $delegation = 'DUEKOUE';
                                    } elseif (strpos($fileUpper, 'AKOUPE') !== false || strpos($fileUpper, 'ADZOPE') !== false) {
                                        $delegation = 'ADZOPE/AKOUPE';
                                    }
                                }

                                $cooperativesData[] = [
                                    'reference' => $reference,
                                    'start_range' => $debut,
                                    'end_range' => $fin,
                                    'delegation' => $delegation
                                ];
                            }
                        }
                    }
                }
            }

            // Remove duplicates
            $uniqueData = $this->removeDuplicates($cooperativesData);

            // Group data by reference
            $groupedData = $this->groupData($uniqueData);

            // Pad ranges to 14 characters
            $groupedData = $this->padRanges($groupedData);

            // Filter data by start range criteria
            $groupedData = $this->filterData($groupedData);

            // Update delegation structure
            $groupedData = $this->updateDelegations($groupedData);

            // Filter only for this agribusiness
            $thisAgribusinessData = array_filter($groupedData, function ($item) {
                return strtoupper($item['reference']) === strtoupper($this->agribusiness->reference);
            });

            // Flatten ranges for preview
            $previewData = [];
            foreach ($thisAgribusinessData as $item) {
                foreach ($item['ranges'] as $range) {
                    $previewData[] = [
                        'reference' => $item['reference'],
                        'delegation' => $item['delegation'],
                        'start_range' => $range['start_range'],
                        'end_range' => $range['end_range'],
                    ];
                }
            }

            $this->excelPreviewData = $previewData;
            $this->excelStats = [
                'total_cooperatives_in_file' => count($groupedData),
                'this_cooperative_ranges' => count($previewData),
                'other_cooperatives' => count($groupedData) - count($thisAgribusinessData),
            ];
            $this->showExcelPreview = true;

            if (empty($previewData)) {
                session()->flash('warning', 'Aucune plage de scellés trouvée pour la coopérative "' . $this->agribusiness->reference . '" dans ce fichier.');
            }

        } catch (\Exception $e) {
            session()->flash('error', 'Erreur lors du traitement du fichier Excel: ' . $e->getMessage());
        }

        $this->isProcessingExcel = false;
    }

    protected function removeDuplicates($data)
    {
        $uniqueData = [];
        $seen = [];

        foreach ($data as $item) {
            $key = $item['reference'] . '|' . $item['start_range'] . '|' . $item['end_range'];
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $uniqueData[] = $item;
            }
        }

        return $uniqueData;
    }

    protected function groupData($data)
    {
        $groupedData = [];
        $delegations = [];

        foreach ($data as $record) {
            $ref = $record['reference'];
            if (!isset($groupedData[$ref])) {
                $groupedData[$ref] = [];
                $delegations[$ref] = $record['delegation'] ?? null;
            }
            $groupedData[$ref][] = [
                'start_range' => $record['start_range'],
                'end_range' => $record['end_range']
            ];
        }

        $result = [];
        ksort($groupedData);
        foreach ($groupedData as $ref => $ranges) {
            $result[] = [
                'reference' => $ref,
                'delegation' => $delegations[$ref],
                'ranges' => $ranges
            ];
        }

        return $result;
    }

    protected function padRanges($data)
    {
        foreach ($data as &$coop) {
            foreach ($coop['ranges'] as &$rangeItem) {
                // Pad start_range
                $start = (string)$rangeItem['start_range'];
                if (strpos($start, '.') !== false) {
                    $start = explode('.', $start)[0];
                }
                $rangeItem['start_range'] = str_pad($start, 14, '0', STR_PAD_LEFT);

                // Pad end_range
                $end = (string)$rangeItem['end_range'];
                if (strpos($end, '.') !== false) {
                    $end = explode('.', $end)[0];
                }
                $rangeItem['end_range'] = str_pad($end, 14, '0', STR_PAD_LEFT);
            }
        }

        return $data;
    }

    protected function filterData($data)
    {
        $filteredData = [];

        foreach ($data as $coop) {
            $filteredRanges = [];
            foreach ($coop['ranges'] as $rangeItem) {
                $start = (string)$rangeItem['start_range'];
                // Check if start_range begins with 0, 8, 10, 11, 12, or 13
                if (strpos($start, '0') === 0 ||
                    strpos($start, '8') === 0 ||
                    strpos($start, '10') === 0 ||
                    strpos($start, '11') === 0 ||
                    strpos($start, '12') === 0 ||
                    strpos($start, '13') === 0) {
                    $filteredRanges[] = $rangeItem;
                }
            }

            if (!empty($filteredRanges)) {
                $filteredData[] = [
                    'reference' => $coop['reference'],
                    'delegation' => $coop['delegation'] ?? null,
                    'ranges' => $filteredRanges
                ];
            }
        }

        return $filteredData;
    }

    protected function updateDelegations($data)
    {
        foreach ($data as &$coop) {
            $reference = $coop['reference'];
            $delegation = $coop['delegation'] ?? null;

            // If no delegation found, extract from reference
            if (!$delegation) {
                if (stripos($reference, 'SC') === 0) {
                    $identifier = substr($reference, 2, 2);
                } elseif (stripos($reference, 'A') === 0) {
                    $identifier = substr($reference, 1, 2);
                } else {
                    $identifier = null;
                }

                if ($identifier && isset($this->delegationMapping_codes[$identifier])) {
                    $delegation = $this->delegationMapping_codes[$identifier];
                }
            }

            $coop['delegation'] = $delegation;
        }

        return $data;
    }

    public function importExcelData()
    {
        if (empty($this->excelPreviewData)) {
            session()->flash('error', 'Aucune donnée à importer.');
            return;
        }

        // Ensure we have a delegation mapping
        if (!$this->delegationMapping) {
            session()->flash('error', 'Aucune délégation associée à cette coopérative.');
            return;
        }

        DB::beginTransaction();
        try {
            $totalAssigned = 0;
            $duplicates = [];

            foreach ($this->excelPreviewData as $range) {
                $from = trim($range['start_range']);
                $to = trim($range['end_range']);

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
                session()->flash('warning', 'Certaines plages existent déjà: ' . implode(', ', array_slice($duplicates, 0, 5)) . (count($duplicates) > 5 ? ' et ' . (count($duplicates) - 5) . ' autres...' : ''));
            }

            if ($totalAssigned > 0) {
                DB::commit();
                session()->flash('success', $totalAssigned . ' plage(s) de scellés ont été importées avec succès depuis le fichier Excel.');
                $this->loadSealedRanges();
                $this->resetExcelForm();
                $this->showExcelUpload = false;

                // Refresh the table
                $this->emit('refreshDatatable');
            } else {
                DB::rollBack();
                if (empty($duplicates)) {
                    session()->flash('error', 'Aucune plage de scellés n\'a pu être importée.');
                }
            }

        } catch (\Exception $e) {
            DB::rollBack();
            session()->flash('error', 'Une erreur est survenue lors de l\'importation: ' . $e->getMessage());
        }
    }
}