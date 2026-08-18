<?php

namespace App\Jobs;

use App\Http\Livewire\ExportExcel\ExportExcel;
use App\Services\Chargement\ChargementExportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;

/**
 * ============================================================================
 *  L'EXPÉDITION DU FICHIER D'EXTRACTION DES CHARGEMENTS
 * ============================================================================
 *
 * Ce job ne décide plus de RIEN sur le contenu : il demande ses lignes à
 * ChargementExportService, en fait un classeur, et l'envoie. Le périmètre et les
 * filtres viennent de ChargementListService, la même classe que l'écran.
 *
 * ----------------------------------------------------------------------------
 *  🔐 POURQUOI CETTE SÉPARATION N'EST PAS COSMÉTIQUE
 * ----------------------------------------------------------------------------
 *
 * Ce job portait sa PROPRE copie du cloisonnement, et elle ne disait pas la même
 * chose que l'écran :
 *
 *     if ($user && $user->agribusiness_id) { ...borner à sa coopérative... }
 *
 * Le filtre ne s'appliquait donc QUE si le demandeur avait une coopérative. Un
 * compte DELEGATION, CONSEIL ou administrateur n'en a pas : le fichier partait
 * SANS AUCUN FILTRE, avec la totalité des chargements du pays. Une restriction
 * qui disparaît au lieu de s'appliquer — et un fichier parti par mail ne se
 * rattrape pas.
 *
 * ⚠️ CE QUI RESTE À FAIRE ICI, et qui n'est pas de ce chantier :
 *
 *   - le classeur est monté EN MÉMOIRE (Excel::raw sur un tableau complet). Le
 *     dépôt sait où est le mur : Laravel Excel meurt vers 7 500 lignes, quel que
 *     soit le format. La solution existe et a servi deux fois —
 *     App\Exports\StreamingXlsxWriter, empreinte constante.
 *   - la lecture par paquets se fait par DÉCALAGE, sur un tri « created_at »
 *     seul : deux chargements de la même seconde peuvent permuter d'un paquet à
 *     l'autre, ce qui saute une ligne et en duplique une autre.
 *   - ce job n'a NI file dédiée, NI $timeout, NI $tries, NI failed(). Il part
 *     donc sur la file « default » avec un délai de 60 secondes, et un échec ne
 *     prévient personne. C'est exactement la configuration qui avait fait
 *     échouer l'export des achats en silence.
 */
class ExportChargementDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryChargement;
    public $email;
    public $filename;
    public $startDate;
    public $endDate;

    public function __construct($queryChargement, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryChargement = $queryChargement;
        $this->email = $email;
        $this->filename = $filename;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
    }

    public function handle()
    {
        $criteres = $this->queryChargement;

        // Les bornes saisies dans le popup l'emportent sur celles de l'écran :
        // c'est la période que l'utilisateur vient de confirmer.
        $criteres['start_date'] = $this->startDate ?? ($criteres['start_date'] ?? null);
        $criteres['end_date'] = $this->endDate ?? ($criteres['end_date'] ?? null);

        $donnees = (new ChargementExportService($criteres))->donnees();

        /*
         * ⚠️ UN FICHIER VIDE DOIT QUAND MÊME AVOIR SES EN-TÊTES.
         *
         * ExportExcel déduit les intitulés des CLÉS de la première ligne : sans
         * ligne, il n'écrit aucune en-tête et le destinataire reçoit un classeur
         * entièrement vide, impossible à distinguer d'un bug. On envoie donc une
         * ligne vide, mais complète.
         */
        if (empty($donnees)) {
            $donnees[] = array_fill_keys(ChargementExportService::ENTETES, '');
        }

        $fichier = Excel::raw(new ExportExcel($donnees), \Maatwebsite\Excel\Excel::XLSX);

        Mail::send([], [], function ($message) use ($fichier) {
            $message->to([$this->email])
                ->subject('SNT | Extraction en excel Cooperative')
                ->attachData($fichier, $this->filename . '.xlsx', [
                    'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]);
        });
    }
}
