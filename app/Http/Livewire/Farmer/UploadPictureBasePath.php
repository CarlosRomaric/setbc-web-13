<?php


namespace App\Http\Livewire\Farmer;


trait UploadPictureBasePath
{

    public function getBasePath()
    {
        $basePath = "others/";
        if (auth()->user()->isAgribusinessAdmin() ) {
            $basePath = "agribusinesses/".auth()->user()->agribusiness_id;
        }

        if (auth()->user()->isBuyerAdmin() ) {
            $basePath = "buyers/".auth()->user()->buyer_id;
        }

        return $basePath;
    }
}
