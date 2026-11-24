<?php

namespace App\Jobs;

use App\Actions\RecalculerQuotasCampagne;
use App\Models\Year;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Recalcule les quotas d'une campagne hors de la requête HTTP : la modale
 * Livewire de modification de campagne n'attend pas le calcul.
 *
 * Désactivé pour l'instant : voir le commentaire dans EditYear::save().
 */
class RecalculerQuotasCampagneJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 1;

    /** @var string */
    public $yearId;

    public function __construct(string $yearId)
    {
        $this->yearId = $yearId;
    }

    public function handle(RecalculerQuotasCampagne $action): void
    {
        $year = Year::find($this->yearId);

        if ($year) {
            $action->handle($year);
        }
    }
}
