<?php


namespace App\Services;


class Speculation
{

    public function all()
    {
        return \App\Models\Speculation::query()
            ->orderBy('speculation_name')
            ->get();
    }
}
