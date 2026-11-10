<?php

namespace App\Console\Commands;

use App\Actions\BuildFarmerPhonesZip;
use Illuminate\Console\Command;

/**
 * Régénère le zip des numéros de tous les producteurs, téléchargé par les TPE
 * via GET /api/v1/farmers/phones/archive. Planifiée dans App\Console\Kernel ;
 * peut aussi être lancée à la main pour publier tout de suite les nouveaux numéros.
 */
class CreateFarmerPhonesZip extends Command
{
    protected $signature = 'zip:farmer-phones';

    protected $description = 'Create the zip file of all farmer phone numbers downloaded by the TPEs.';

    public function handle(BuildFarmerPhonesZip $action): int
    {
        $count = $action->run();

        $this->info("Farmer phones zip created: {$count} numbers.");

        return self::SUCCESS;
    }
}
