<?php

namespace App\Jobs;

use App\Http\Livewire\ExportExcel\ExportExcel;
use App\Models\Delegation;
use App\Models\User;
use App\Services\Delegation\DelegationListService;
use App\Support\CampagnePeriode;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;

/**
 * ============================================================================
 *  L'EXTRACTION EXCEL DES DÉLÉGATIONS RÉGIONALES
 * ============================================================================
 *
 * ⚠️ **ELLE PART DE LA MÊME REQUÊTE QUE L'ÉCRAN** (DelegationListService), avec
 * la même campagne, la même période et le même cloisonnement.
 *
 * ----------------------------------------------------------------------------
 *  🐞 CE QUI CLOCHAIT
 * ----------------------------------------------------------------------------
 *
 * Le job refaisait sa propre requête, et elle divergeait de l'écran sur trois
 * points :
 *
 *  1. **Aucun cloisonnement.** Il listait TOUTES les délégations, quel que soit
 *     le profil qui demandait le fichier.
 *
 *  2. **Une recherche inopérante.** Quatre `where` enchaînés (et non `orWhere`)
 *     sur le nom, le prénom du responsable et son téléphone : le fichier ne
 *     contenait que les délégations dont les QUATRE champs contiennent le terme,
 *     c'est-à-dire aucune.
 *
 *  3. **Des dates sur `created_at`**, c'est-à-dire sur la date d'enregistrement
 *     de la délégation — une information sans rapport avec l'activité, et qui
 *     n'existe de toute façon qu'en une poignée d'exemplaires.
 *
 * Et le fichier ne contenait que le nom du responsable et son téléphone : aucun
 * des quatre indicateurs que le Conseil vient chercher.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ POURQUOI « Excel::raw » RESTE ACCEPTABLE ICI, ET NULLE PART AILLEURS
 * ----------------------------------------------------------------------------
 *
 * Il fabrique le classeur entier EN MÉMOIRE. Sur les coopératives ou les
 * producteurs, c'est ce qui faisait mourir l'export — d'où l'écriture en flux de
 * FarmerExportService et AgribusinessExportService.
 *
 * Il y a TREIZE délégations. Monter l'artillerie du flux pour treize lignes
 * ajouterait un fichier à maintenir sans rien résoudre. Si cette liste devait un
 * jour grandir d'un ordre de grandeur, c'est ici qu'il faudrait revenir.
 */
class ExportDelegationDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Le contexte déposé par la fenêtre d'export. Clés attendues : « userId »,
     * « search », « campagne_activite », « debut_activite », « fin_activite ».
     */
    public $queryDelegation;

    public $email;

    public $filename;

    /**
     * ⚠️ LA SIGNATURE A PERDU SES DEUX DATES, ET C'EST VOULU : elles portaient
     * sur la date de CRÉATION de la délégation, quand l'écran filtre sur son
     * ACTIVITÉ. Le contexte voyage désormais dans un tableau nommé, où un
     * paramètre mal placé ne passe plus inaperçu.
     */
    public function __construct($queryDelegation, $email, $filename)
    {
        $this->queryDelegation = $queryDelegation;
        $this->email = $email;
        $this->filename = $filename;
    }

    public function handle()
    {
        $data = [];

        foreach ($this->query()->get() as $row) {
            $data[] = [
                'Délégation régionale' => $row->delegation_name,
                'Qté achetée (Kg)' => format_amount($row->purchased_weight),
                'Qté chargée (Kg)' => format_amount($row->loaded_weight),
                'Coopératives actives' => format_amount($row->active_cooperatives),
                'Producteurs actifs' => format_amount($row->active_farmers),
            ];
        }

        if (empty($data)) {
            // ⚠️ Une ligne vide plutôt qu'un classeur sans en-têtes : ExportExcel
            // déduit ses colonnes de la PREMIÈRE ligne (voir sa méthode
            // headings()). Sans elle, le destinataire reçoit un fichier vide sans
            // savoir si l'extraction a échoué ou si le résultat est vide.
            $data[] = [
                'Délégation régionale' => '',
                'Qté achetée (Kg)' => '',
                'Qté chargée (Kg)' => '',
                'Coopératives actives' => '',
                'Producteurs actifs' => '',
            ];
        }

        $filePath = Excel::raw(new ExportExcel($data), \Maatwebsite\Excel\Excel::XLSX);

        Mail::send([], [], function ($message) use ($filePath) {
            $message->to([$this->email])
                ->subject('SNT | Extraction en excel')
                ->attachData($filePath, $this->filename . '.xlsx', [
                    'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]);
        });
    }

    /**
     * Les délégations que ce job exporterait.
     *
     * Publique : c'est par elle qu'on vérifie le cloisonnement et les filtres
     * sans exécuter handle(), qui fabrique un fichier et ENVOIE UN MAIL.
     */
    public function query(): Builder
    {
        $user = User::find($this->queryDelegation['userId'] ?? null);

        if ($user === null) {
            // Pas d'utilisateur, donc aucun périmètre : on ferme. Jamais « tout »
            // par défaut — un cloisonnement qui échoue doit fermer, pas ouvrir.
            return Delegation::query()->whereRaw('1 = 0');
        }

        $campagne = $this->queryDelegation['campagne_activite'] ?? null;

        $periode = $campagne
            ? CampagnePeriode::pour(
                $campagne,
                $this->queryDelegation['debut_activite'] ?? null,
                $this->queryDelegation['fin_activite'] ?? null
            )
            : null;

        return (new DelegationListService($user, $periode))->query([
            'search' => $this->queryDelegation['search'] ?? null,
        ]);
    }
}
