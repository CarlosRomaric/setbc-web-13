<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Chargement\ChargementIntrouvable;
use App\Services\Chargement\ClotureChargement;
use App\Services\Sealed\SealedFormatPolicy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Log;

/**
 * ⚠️ PLUS DISPATCHÉ. ChargementController::store enregistre désormais le statut
 * directement (ClotureChargement). La classe reste le temps que la file
 * « chargement » se vide des jobs poussés avant le déploiement : ils passent par
 * la même logique, qui ne touche plus un chargement déjà « Terminé ».
 */
class StoreChargementJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $request = '';

    public function __construct($request)
    {
        $this->request = $request;
    }

    public function handle(ClotureChargement $cloture)
    {
        $magasinier = User::find($this->request['user_id'] ?? null);

        if (! $magasinier) {
            Log::warning('StoreChargementJob : magasinier introuvable, job abandonné', ['user_id' => $this->request['user_id'] ?? null]);
            return;
        }

        app(SealedFormatPolicy::class)->assertItems($this->request['items'], $magasinier->agribusiness);

        try {
            $cloture->enregistrer($magasinier, (string) $this->request['status'], $this->request['items']);
        } catch (ChargementIntrouvable $e) {
            Log::warning('StoreChargementJob : ' . $e->getMessage());
        }
    }
}
