<?php

namespace App\Observers;

use App\Models\Chargement;
use Mail;

class ChargementObserver
{
    /**
     * Handle the Chargement "created" event.
     *
     * @param  \App\Models\Chargement  $chargement
     * @return void
     */
    public function created(Chargement $chargement)
    {
        //
    }

    /**
     * Handle the Chargement "updated" event.
     *
     * @param  \App\Models\Chargement  $chargement
     * @return void
     */
    public function updated(Chargement $chargement)
    {
        // Check if the 'status' attribute was changed
        if ($chargement->isDirty('status')) {
            $oldStatus = $chargement->getOriginal('status');
            $newStatus = $chargement->status;

            if ($oldStatus === 'Terminé' && $newStatus === 'En attente') {
                // 🔥 Status changed from "Terminé" to "En attente"
                \Log::info("Chargement #{$chargement->id} status changed from 'Terminé' to 'En attente'.");

                $data = [
                    'chargement' => $chargement
                ];

                $emails = [
                    'i.fleifel@push-ci.com',
                    's.ehui@push-ci.com',
                    'e.botcheme@push-ci.com',
                    'a.nadou@push-ci.com'
                    // 'traore.ahmed@conseilcafecacao.ci'
                ];

                Mail::send('emails.others.chargementupdated', ["data" => $data], function ($message) use ($data, $emails) {
                    $message->to($emails, '')->subject("Chargement est modifié");
                });
            }
        }
    }

    /**
     * Handle the Chargement "deleted" event.
     *
     * @param  \App\Models\Chargement  $chargement
     * @return void
     */
    public function deleted(Chargement $chargement)
    {
        //
    }

    /**
     * Handle the Chargement "restored" event.
     *
     * @param  \App\Models\Chargement  $chargement
     * @return void
     */
    public function restored(Chargement $chargement)
    {
        //
    }

    /**
     * Handle the Chargement "force deleted" event.
     *
     * @param  \App\Models\Chargement  $chargement
     * @return void
     */
    public function forceDeleted(Chargement $chargement)
    {
        //
    }
}
