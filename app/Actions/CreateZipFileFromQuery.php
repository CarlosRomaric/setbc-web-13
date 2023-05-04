<?php


namespace App\Actions;


use Illuminate\Support\Facades\Storage;
use ZipArchive;

final class CreateZipFileFromQuery
{
    public function run($data, $fileName, $directory = "zip-files")
    {
        $zip = new ZipArchive();

        $zipFileName = "$fileName.zip";
        $zipFilePath = storage_path($zipFileName);
        $zip->open($zipFilePath, ZipArchive::CREATE);

        $zip->addFromString("$fileName.json", json_encode($data));
        $zip->close();

        Storage::put("$directory/$zipFileName", file_get_contents($zipFilePath));
        unlink($zipFilePath);
    }
}
