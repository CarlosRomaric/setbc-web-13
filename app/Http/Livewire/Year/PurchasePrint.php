<?php

namespace App\Http\Livewire\Year;

use Livewire\Component;

use App\Models\Purchase;
use LivewireUI\Modal\ModalComponent;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use App\Models\Depotvente;

class PurchasePrint extends ModalComponent
{
    public $purchaseId;
    public $purchase;
    public $montantRegler;
    public $montantPush;
    public $montantCash;
    public $tare; // Poids de tare en kg
    public $typePaiement;
    public $poidsTotal;
    public $poidsNet;

    public function mount()
    {
        $this->purchase = Purchase::with([
            'user',
            'farmer',
            'year.speculation',
            'purchaseItems',
            'depotventes'
        ])->findOrFail($this->purchaseId);

        $this->montantRegler = $this->purchase->purchaseItems->sum('amount');
        $this->tare = $this->purchase->purchaseItems->count();
        $this->poidsTotal = $this->purchase->purchaseItems->sum('weight') + $this->tare; // Ajout de 1 kg pour le poids net
        $this->poidsNet = $this->purchase->purchaseItems->sum('weight');

        $this->montantPush = $this->purchase->amount_push;
        $this->montantCash = $this->montantRegler - $this->montantPush;

        if ($this->montantCash > 0 && $this->montantPush == 0) {
            $this->typePaiement = "Total Espèce";
        } elseif ($this->montantPush > 0 && $this->montantCash == 0) {
            $this->typePaiement = "Total";
        } else {
            $this->typePaiement = "Mixte"; // Les deux sont > 0
        }
    }

    public function printReceipt()
    {

        // return response()->streamDownload(function () {
        //     $pdf = Pdf::loadView('backend.year.purchases.receipt', [
        //         'purchase' => $this->purchase,
        //         'montantRegler' => $this->montantRegler,
        //         'poidsTotal' => $this->poidsTotal,
        //         'poidsNet' => $this->poidsNet
        //     ]);
        //     echo $pdf->output();
        // }, "reçu-{$this->purchase->reference}.pdf");

        // 1. Préparation des données (déjà fait dans mount())
        $data = [
            'purchase' => $this->purchase,
            'montantRegler' => $this->montantRegler,
            'typePaiement' => $this->typePaiement,
            'poidsTotal' => $this->poidsTotal,
            'poidsNet' => $this->poidsNet,
            'tare' => $this->tare,
            'logo' => $logo = base64_encode(file_get_contents(public_path('assets/images/embleme_civ.png')))
        ];

        // 2. Cache le PDF pour les requêtes ultérieures
        $cacheKey = 'pdf_' . $this->purchase->id;
        $filename = "reçu-{$this->purchase->reference}.pdf";

        // Vérifie d'abord si le PDF est déjà en cache
        if (Cache::has($cacheKey)) {
            return Storage::disk('public')->download("temp/{$filename}");
        }

        // Génère et stocke le PDF
        $pdf = Pdf::loadView('backend.year.purchases.receipt', $data)
            ->setPaper('a4', 'portrait')
            ->setOptions([
                'isHtml5ParserEnabled' => true,
                'isRemoteEnabled' => true,
                'defaultFont' => 'helvetica',
                'chroot' => public_path(),
                'dpi' => 72
            ]);

        Storage::disk('public')->put("temp/{$filename}", $pdf->output());

        // Stocke la référence en cache (sans closure)
        Cache::put($cacheKey, true, now()->addHours(1));
        return Storage::disk('public')->download("temp/{$filename}");
    }

    public function render()
    {
        return view('livewire.year.purchase-print');
    }
}
