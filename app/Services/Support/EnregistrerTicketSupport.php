<?php

namespace App\Services\Support;

use App\Models\SupportTicket;
use App\Models\TicketAttachment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Enregistre un ticket de support saisi depuis le back-office, avec ses
 * pièces jointes, au même format que ceux synchronisés par l'application
 * mobile Support Call center (même table, même dossier de stockage).
 */
class EnregistrerTicketSupport
{
    private const DISK = 'public';

    /**
     * @param  array<string, mixed>  $donnees  champs validés, sans les pièces jointes
     * @param  UploadedFile[]  $piecesJointes
     */
    public function handle(User $agent, array $donnees, array $piecesJointes = []): SupportTicket
    {
        $fichiersEcrits = [];

        try {
            return DB::transaction(function () use ($agent, $donnees, $piecesJointes, &$fichiersEcrits) {
                $ticket = SupportTicket::create(array_merge($donnees, [
                    'support_user_id' => $agent->id,
                    // Saisi en ligne : il est « synchronisé » dès sa création.
                    'synced_at' => now(),
                ]));

                foreach ($piecesJointes as $fichier) {
                    $chemin = $fichier->storeAs(
                        'support-tickets/' . $ticket->id,
                        time() . '_' . $fichier->hashName(),
                        self::DISK
                    );
                    $fichiersEcrits[] = $chemin;

                    TicketAttachment::create([
                        'ticket_id' => $ticket->id,
                        'file_name' => $fichier->getClientOriginalName(),
                        'file_path' => $chemin,
                        'file_type' => $fichier->getClientMimeType(),
                        'file_size' => $fichier->getSize(),
                    ]);
                }

                return $ticket->load('supportUser:id,firstname,lastname', 'attachments');
            });
        } catch (Throwable $e) {
            // La transaction a annulé les lignes : on retire aussi les fichiers déjà écrits.
            if ($fichiersEcrits) {
                Storage::disk(self::DISK)->delete($fichiersEcrits);
            }

            throw $e;
        }
    }
}
