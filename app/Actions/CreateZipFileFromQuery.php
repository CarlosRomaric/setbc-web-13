<?php


namespace App\Actions;


use Illuminate\Support\Facades\Storage;
use ZipArchive;

final class CreateZipFileFromQuery
{
    public function run($data, $fileName, $directory = "zip-files")
    {
        // Stream items one-by-one into a JSON array on disk — never holds the full dataset in RAM
        $tmpPath = tempnam(sys_get_temp_dir(), 'setbc_');
        $handle  = fopen($tmpPath, 'w');
        fwrite($handle, '[');
        $first = true;
        foreach ($data as $item) {
            if (!$first) fwrite($handle, ',');
            fwrite($handle, json_encode((array) $item));
            $first = false;
        }
        fwrite($handle, ']');
        fclose($handle);

        $zipFileName = "$fileName.zip";
        $zipFilePath = storage_path($zipFileName);
        $zip = new ZipArchive();
        $zip->open($zipFilePath, ZipArchive::CREATE);
        $zip->addFile($tmpPath, "$fileName.json");
        $zip->close();
        unlink($tmpPath);

        Storage::put("$directory/$zipFileName", file_get_contents($zipFilePath));
        unlink($zipFilePath);
    }
}
