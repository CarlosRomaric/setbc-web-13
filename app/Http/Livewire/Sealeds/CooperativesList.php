<?php

namespace App\Http\Livewire\Sealeds;

use App\Services\Sealed\SealedFormatPolicy;

use App\Models\Agribusiness;
use App\Models\AgribusinessDelegationMapping;
use App\Models\AgribusinessSealedRange;
use Livewire\Component;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

class CooperativesList extends Component
{
    use WithFileUploads;

    public $showExcelUpload = false;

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

    public function render()
    {
        return view('livewire.sealeds.cooperatives-list');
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
                    // Le rapport de distribution n'a que "OPERATEUR" / "CODES" : on reconnaît aussi l'en-tête aux colonnes de série
                    $hasSerieHeaders = (strpos($rowStr, 'DEBUT') !== false || strpos($rowStr, 'DEDUT') !== false)
                        && strpos($rowStr, 'FIN') !== false;
                    if (strpos($rowStr, 'CODE OPERATEUR') !== false || strpos($rowStr, 'SIGLE OPERATEUR') !== false || $hasSerieHeaders) {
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
                        if ((strpos($colUpper, 'CODE') !== false && strpos($colUpper, 'OPERATEUR') !== false)
                            || preg_match('/^CODES?$/', $colUpper)) {
                            $codeCol = $i;
                        } elseif ((strpos($colUpper, 'SIGLE') !== false && strpos($colUpper, 'OPERATEUR') !== false)
                            || $colUpper === 'OPERATEUR') {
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

            // Calculate statistics
            $totalRanges = array_sum(array_map(function ($c) {
                return count($c['ranges']);
            }, $groupedData));

            // Group by delegation for display
            $byDelegation = [];
            foreach ($groupedData as $coop) {
                $del = $coop['delegation'] ?? 'Non défini';
                if (!isset($byDelegation[$del])) {
                    $byDelegation[$del] = 0;
                }
                $byDelegation[$del]++;
            }
            ksort($byDelegation);

            $this->excelPreviewData = $groupedData;
            $this->excelStats = [
                'total_cooperatives' => count($groupedData),
                'total_ranges' => $totalRanges,
                'by_delegation' => $byDelegation,
            ];
            $this->showExcelPreview = true;

            if (empty($groupedData)) {
                session()->flash('warning', 'Aucune plage de scellés trouvée dans ce fichier.');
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
                $rangeItem['start_range'] = (SealedFormatPolicy::isNewFormat($start) ? $start : str_pad($start, 14, '0', STR_PAD_LEFT));

                // Pad end_range
                $end = (string)$rangeItem['end_range'];
                if (strpos($end, '.') !== false) {
                    $end = explode('.', $end)[0];
                }
                $rangeItem['end_range'] = (SealedFormatPolicy::isNewFormat($end) ? $end : str_pad($end, 14, '0', STR_PAD_LEFT));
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
                // Check if start_range begins with 0-13 (all delegations)
                if (preg_match('/^(0|1[0-3]?|[2-9])/', $start)) {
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
            $ranges = $coop['ranges'] ?? [];

            // If no delegation found, extract from sealed range, then from reference
            if (!$delegation) {
                // Les codes historiques commencent par la délégation ; les codes supplémentaire par l’année.
                // (SC111583 has ranges starting with 05 = BONGOUANOU, not 11 = SAN-PEDRO)
                $firstRange = $ranges[0]['start_range'] ?? null;
                $identifier = $firstRange && ! SealedFormatPolicy::isNewFormat((string) $firstRange) ? substr((string)$firstRange, 0, 2) : null;

                // Fallback for SC format: SC + 2-digit delegation code (e.g., SC01, SC07)
                if (!isset($this->delegationMapping_codes[$identifier]) && stripos($reference, 'SC') === 0) {
                    $identifier = substr($reference, 2, 2);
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

        DB::beginTransaction();
        try {
            $totalMappingsCreated = 0;
            $totalMappingsExisting = 0;
            $totalRangesCreated = 0;
            $totalRangesSkipped = 0;
            $errors = 0;

            foreach ($this->excelPreviewData as $entry) {
                $reference = $entry['reference'] ?? null;
                $delegation = $entry['delegation'] ?? null;
                $ranges = $entry['ranges'] ?? [];

                if (!$reference || !$delegation) {
                    $errors++;
                    continue;
                }

                // Check if mapping exists
                $mapping = AgribusinessDelegationMapping::where('agribusiness_reference', $reference)
                    ->where('delegation_group', $delegation)
                    ->first();

                if (!$mapping) {
                    // Create new mapping
                    $mapping = AgribusinessDelegationMapping::create([
                        'agribusiness_reference' => $reference,
                        'delegation_group' => $delegation,
                    ]);
                    $totalMappingsCreated++;
                } else {
                    $totalMappingsExisting++;
                }

                // Process ranges
                foreach ($ranges as $range) {
                    $startRange = $range['start_range'] ?? null;
                    $endRange = $range['end_range'] ?? null;

                    if (!$startRange || !$endRange) {
                        $errors++;
                        continue;
                    }

                    // Check if this exact range already exists
                    $existingRange = AgribusinessSealedRange::where('agribusiness_delegation_mapping_id', $mapping->id)
                        ->where('start_range', $startRange)
                        ->where('end_range', $endRange)
                        ->first();

                    if ($existingRange) {
                        $totalRangesSkipped++;
                        continue;
                    }

                    // Create new range
                    AgribusinessSealedRange::create([
                        'agribusiness_delegation_mapping_id' => $mapping->id,
                        'start_range' => $startRange,
                        'end_range' => $endRange,
                    ]);
                    $totalRangesCreated++;
                }
            }

            DB::commit();

            $message = "Import terminé avec succès!\n";
            $message .= "- Mappings créés: {$totalMappingsCreated}\n";
            $message .= "- Mappings existants: {$totalMappingsExisting}\n";
            $message .= "- Plages créées: {$totalRangesCreated}\n";
            $message .= "- Plages ignorées (doublons): {$totalRangesSkipped}";

            if ($errors > 0) {
                $message .= "\n- Erreurs: {$errors}";
            }

            session()->flash('success', $message);
            $this->resetExcelForm();
            $this->showExcelUpload = false;

            // Refresh the table
            $this->emit('refreshDatatable');

        } catch (\Exception $e) {
            DB::rollBack();
            session()->flash('error', 'Une erreur est survenue lors de l\'importation: ' . $e->getMessage());
        }
    }
}
