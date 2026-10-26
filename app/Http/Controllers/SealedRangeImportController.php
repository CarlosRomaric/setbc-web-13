<?php

namespace App\Http\Controllers;

use App\Services\Sealed\SealedFormatPolicy;
use Illuminate\Http\Request;
use App\Models\AgribusinessDelegationMapping;
use App\Models\AgribusinessSealedRange;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Artisan;
use PhpOffice\PhpSpreadsheet\IOFactory;

class SealedRangeImportController extends Controller
{
    /**
     * Delegation code mapping for extracting delegation from reference
     */
    protected $delegationMapping = [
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

    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Show the sealed ranges import page
     */
    public function index()
    {
        $this->authorize('viewDeveloper');

        return view('developer.sealed-range-import');
    }

    /**
     * Process uploaded Excel files and generate JSON
     */
    public function processExcel(Request $request)
    {
        $this->authorize('viewDeveloper');

        $request->validate([
            'files' => 'required|array|min:1',
            'files.*' => 'required|file|mimes:xlsx,xls|max:51200', // 50MB max per file
        ]);

        try {
            $cooperativesData = [];

            foreach ($request->file('files') as $file) {
                $fileName = $file->getClientOriginalName();
                $extractedData = $this->extractDataFromExcel($file, $fileName);
                $cooperativesData = array_merge($cooperativesData, $extractedData);
            }

            // Remove duplicates
            $uniqueData = $this->removeDuplicates($cooperativesData);

            // Sort by reference
            usort($uniqueData, function ($a, $b) {
                $cmp = strcmp($a['reference'], $b['reference']);
                if ($cmp === 0) {
                    return strcmp($a['start_range'] ?? '', $b['start_range'] ?? '');
                }
                return $cmp;
            });

            // Group data by reference
            $groupedData = $this->groupData($uniqueData);

            // Pad ranges to 14 characters
            $groupedData = $this->padRanges($groupedData);

            // Filter data by start range criteria
            $groupedData = $this->filterData($groupedData);

            // Update delegation structure
            $groupedData = $this->updateDelegations($groupedData);

            // Calculate statistics
            $stats = $this->calculateStats($groupedData);

            return response()->json([
                'success' => true,
                'message' => 'Excel files processed successfully',
                'data' => $groupedData,
                'stats' => $stats
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error processing Excel files: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Save processed data as JSON and run the import command
     */
    public function importData(Request $request)
    {
        $this->authorize('viewDeveloper');

        $request->validate([
            'data' => 'required|array',
        ]);

        try {
            $data = $request->data;

            // Save to JSON file
            $jsonFileName = 'sealed_ranges_import_' . date('Y_m_d_His') . '.json';
            $jsonFilePath = base_path($jsonFileName);

            file_put_contents($jsonFilePath, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            // Run the import command
            $exitCode = Artisan::call('sealed-ranges:import', [
                'file' => $jsonFileName
            ]);

            $output = Artisan::output();

            // Clean up the JSON file after import
            if (File::exists($jsonFilePath)) {
                File::delete($jsonFilePath);
            }

            if ($exitCode === 0) {
                return response()->json([
                    'success' => true,
                    'message' => 'Import completed successfully',
                    'output' => $output
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'Import failed',
                    'output' => $output
                ], 500);
            }
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error importing data: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Extract data from a single Excel file
     */
    protected function extractDataFromExcel($file, $fileName)
    {
        $data = [];

        $spreadsheet = IOFactory::load($file->getPathname());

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

                            $data[] = [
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

        return $data;
    }

    /**
     * Remove duplicate entries
     */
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

    /**
     * Group data by reference
     */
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

    /**
     * Pad ranges to 14 characters
     */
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

    /**
     * Filter data by start range criteria
     */
    protected function filterData($data)
    {
        $filteredData = [];

        foreach ($data as $coop) {
            $filteredRanges = [];
            foreach ($coop['ranges'] as $rangeItem) {
                $start = (string)$rangeItem['start_range'];
                // Check if start_range begins with 0, 8, 10, 11, 12, or 13
                if (SealedFormatPolicy::isValid($start) ||
                    strpos($start, '0') === 0 ||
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

    /**
     * Update delegation structure based on reference codes
     */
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

                if ($identifier && isset($this->delegationMapping[$identifier])) {
                    $delegation = $this->delegationMapping[$identifier];
                }
            }

            $coop['delegation'] = $delegation;
        }

        return $data;
    }

    /**
     * Calculate statistics from processed data
     */
    protected function calculateStats($data)
    {
        $totalCooperatives = count($data);
        $totalRanges = array_sum(array_map(function ($c) {
            return count($c['ranges']);
        }, $data));

        $scCount = count(array_filter($data, function ($d) {
            return stripos($d['reference'], 'SC') === 0;
        }));

        $aCount = count(array_filter($data, function ($d) {
            return stripos($d['reference'], 'A') === 0 && stripos($d['reference'], 'AC') !== 0;
        }));

        $withDelegation = count(array_filter($data, function ($c) {
            return !empty($c['delegation']);
        }));

        $withoutDelegation = count(array_filter($data, function ($c) {
            return empty($c['delegation']);
        }));

        // Group by delegation
        $byDelegation = [];
        foreach ($data as $coop) {
            $del = $coop['delegation'] ?? 'Unknown';
            if (!isset($byDelegation[$del])) {
                $byDelegation[$del] = 0;
            }
            $byDelegation[$del]++;
        }
        ksort($byDelegation);

        return [
            'total_cooperatives' => $totalCooperatives,
            'total_ranges' => $totalRanges,
            'sc_count' => $scCount,
            'a_count' => $aCount,
            'with_delegation' => $withDelegation,
            'without_delegation' => $withoutDelegation,
            'by_delegation' => $byDelegation
        ];
    }

    /**
     * Preview data before import
     */
    public function preview(Request $request)
    {
        $this->authorize('viewDeveloper');

        $request->validate([
            'data' => 'required|array',
        ]);

        $data = $request->data;

        // Get existing data to compare
        $existingMappings = AgribusinessDelegationMapping::with('sealedRanges')->get();

        $previewData = [];
        $newMappings = 0;
        $existingMappingsCount = 0;
        $newRanges = 0;
        $skippedRanges = 0;

        foreach ($data as $entry) {
            $reference = $entry['reference'] ?? null;
            $delegation = $entry['delegation'] ?? null;
            $ranges = $entry['ranges'] ?? [];

            if (!$reference || !$delegation) {
                continue;
            }

            // Check if mapping exists
            $mapping = $existingMappings->first(function ($m) use ($reference, $delegation) {
                return $m->agribusiness_reference === $reference && $m->delegation_group === $delegation;
            });

            $mappingStatus = $mapping ? 'existing' : 'new';
            if ($mapping) {
                $existingMappingsCount++;
            } else {
                $newMappings++;
            }

            $rangesPreview = [];
            foreach ($ranges as $range) {
                $startRange = $range['start_range'] ?? null;
                $endRange = $range['end_range'] ?? null;

                if (!$startRange || !$endRange) {
                    continue;
                }

                // Check if range exists
                $existingRange = null;
                if ($mapping) {
                    $existingRange = $mapping->sealedRanges->first(function ($r) use ($startRange, $endRange) {
                        return $r->start_range === $startRange && $r->end_range === $endRange;
                    });
                }

                if ($existingRange) {
                    $skippedRanges++;
                    $rangesPreview[] = [
                        'start_range' => $startRange,
                        'end_range' => $endRange,
                        'status' => 'existing'
                    ];
                } else {
                    $newRanges++;
                    $rangesPreview[] = [
                        'start_range' => $startRange,
                        'end_range' => $endRange,
                        'status' => 'new'
                    ];
                }
            }

            $previewData[] = [
                'reference' => $reference,
                'delegation' => $delegation,
                'mapping_status' => $mappingStatus,
                'ranges' => $rangesPreview
            ];
        }

        return response()->json([
            'success' => true,
            'preview' => $previewData,
            'summary' => [
                'new_mappings' => $newMappings,
                'existing_mappings' => $existingMappingsCount,
                'new_ranges' => $newRanges,
                'skipped_ranges' => $skippedRanges
            ]
        ]);
    }
}
