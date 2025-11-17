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

        $existingData = [];
        $existingCodes = [];

        // Check if file exists in storage
        if (Storage::exists($storagePath)) {
            // Download existing file
            $existingZipContent = Storage::get($storagePath);
            file_put_contents($zipFilePath, $existingZipContent);

            // Extract existing data
            $zip = new ZipArchive();
            if ($zip->open($zipFilePath) === TRUE) {
                $jsonContent = $zip->getFromName("$fileName.json");
                $zip->close();

                if ($jsonContent !== false) {
                    $existingData = json_decode($jsonContent, true) ?? [];

                    // Build index of existing codes for fast lookup
                    if ($deduplicate && is_array($existingData)) {
                        foreach ($existingData as $item) {
                            if (isset($item['code'])) {
                                $existingCodes[$item['code']] = true;
                            }
                        }
                    }
                }
            }

            // Clean up temp file
            if (file_exists($zipFilePath)) {
                unlink($zipFilePath);
            }
        }

        // Prepare new data
        $newDataArray = is_array($newData) ? $newData : $newData->toArray();

        // Filter out duplicates if deduplication is enabled
        $addedCount = 0;
        $skippedCount = 0;

        if ($deduplicate) {
            foreach ($newDataArray as $item) {
                $code = is_array($item) ? ($item['code'] ?? null) : ($item->code ?? null);

                if ($code && !isset($existingCodes[$code])) {
                    $existingData[] = is_array($item) ? $item : (array) $item;
                    $addedCount++;
                } else {
                    $skippedCount++;
                }
            }
        } else {
            // No deduplication - append all
            foreach ($newDataArray as $item) {
                $existingData[] = is_array($item) ? $item : (array) $item;
                $addedCount++;
            }
        }

        // Create new ZIP file with merged data
        $zip = new ZipArchive();
        $zip->open($zipFilePath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString("$fileName.json", json_encode($existingData));
        $zip->close();

        // Upload to storage
        Storage::put($storagePath, file_get_contents($zipFilePath));

        // Clean up temp file
        unlink($zipFilePath);

        return [
            'total_items' => count($existingData),
            'added' => $addedCount,
            'skipped' => $skippedCount,
            'existed_before' => count($existingData) - $addedCount
        ];
    }
}
