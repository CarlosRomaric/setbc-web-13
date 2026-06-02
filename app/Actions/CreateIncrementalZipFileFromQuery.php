<?php

namespace App\Actions;

use Illuminate\Support\Facades\Storage;
use ZipArchive;

final class CreateIncrementalZipFileFromQuery
{
    /**
     * Create or update a ZIP file with incremental data
     *
     * @param mixed $newData New data to append
     * @param string $fileName File name (without extension)
     * @param string $directory Storage directory
     * @param bool $deduplicate Whether to remove duplicates based on 'code' field
     * @return array Statistics about the operation
     */
    public function run($newData, $fileName, $directory = "zip-files", $deduplicate = true)
    {
        $zipFileName = "$fileName.zip";
        $zipFilePath = storage_path($zipFileName);
        $storagePath = "$directory/$zipFileName";

        // Temp file accumulates all items as NDJSON (one JSON object per line).
        // This avoids holding a large PHP array in RAM for the merged dataset.
        $ndjsonTmpPath = tempnam(sys_get_temp_dir(), 'setbc_ndjson_');
        $ndjsonHandle  = fopen($ndjsonTmpPath, 'w');

        $existingCodes = [];
        $existingCount = 0;

        if (Storage::exists($storagePath)) {
            $existingZipContent = Storage::get($storagePath);
            file_put_contents($zipFilePath, $existingZipContent);
            unset($existingZipContent);

            $zip = new ZipArchive();
            if ($zip->open($zipFilePath) === true) {
                $jsonContent = $zip->getFromName("$fileName.json");
                $zip->close();

                if ($jsonContent !== false) {
                    // Detect format: '[' = legacy JSON array, '{' = NDJSON
                    if (($jsonContent[0] ?? '') === '[') {
                        // Legacy JSON array — one-time migration cost on first run
                        foreach (json_decode($jsonContent, true) ?? [] as $item) {
                            if ($deduplicate && isset($item['code'])) {
                                $existingCodes[$item['code']] = true;
                            }
                            fwrite($ndjsonHandle, json_encode($item) . "\n");
                            $existingCount++;
                        }
                    } else {
                        // NDJSON — write to a read-temp file then stream line by line (O(1) RAM per item)
                        $readTmpPath = tempnam(sys_get_temp_dir(), 'setbc_read_');
                        file_put_contents($readTmpPath, $jsonContent);
                        unset($jsonContent);

                        $readHandle = fopen($readTmpPath, 'r');
                        while (($line = fgets($readHandle)) !== false) {
                            $line = rtrim($line);
                            if ($line === '') continue;
                            if ($deduplicate) {
                                $item = json_decode($line, true);
                                if (isset($item['code'])) {
                                    $existingCodes[$item['code']] = true;
                                }
                            }
                            fwrite($ndjsonHandle, $line . "\n");
                            $existingCount++;
                        }
                        fclose($readHandle);
                        unlink($readTmpPath);
                    }
                }
            }

            if (file_exists($zipFilePath)) {
                unlink($zipFilePath);
            }
        }

        // Append new items
        $addedCount  = 0;
        $skippedCount = 0;

        foreach ($newData as $item) {
            $itemArray = is_array($item) ? $item : (array) $item;
            $code = $itemArray['code'] ?? null;

            if ($deduplicate && $code && isset($existingCodes[$code])) {
                $skippedCount++;
                continue;
            }

            fwrite($ndjsonHandle, json_encode($itemArray) . "\n");
            $addedCount++;
        }

        fclose($ndjsonHandle);
        unset($existingCodes);

        // Convert NDJSON temp file → JSON array temp file (consumer-compatible format)
        // Stream line-by-line: no full array ever loaded in RAM
        $jsonTmpPath = tempnam(sys_get_temp_dir(), 'setbc_json_');
        $jsonHandle  = fopen($jsonTmpPath, 'w');
        fwrite($jsonHandle, '[');
        $ndjsonReadHandle = fopen($ndjsonTmpPath, 'r');
        $isFirst = true;
        while (($line = fgets($ndjsonReadHandle)) !== false) {
            $line = rtrim($line);
            if ($line === '') continue;
            if (!$isFirst) fwrite($jsonHandle, ',');
            fwrite($jsonHandle, $line);
            $isFirst = false;
        }
        fclose($ndjsonReadHandle);
        fwrite($jsonHandle, ']');
        fclose($jsonHandle);
        unlink($ndjsonTmpPath);

        // Write ZIP from JSON array temp file — ZipArchive::addFile() reads from disk, not from RAM
        $zip = new ZipArchive();
        $zip->open($zipFilePath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFile($jsonTmpPath, "$fileName.json");
        $zip->close();
        unlink($jsonTmpPath);

        Storage::put($storagePath, file_get_contents($zipFilePath));
        unlink($zipFilePath);

        return [
            'total_items'    => $existingCount + $addedCount,
            'added'          => $addedCount,
            'skipped'        => $skippedCount,
            'existed_before' => $existingCount,
        ];
    }
}
