<?php

namespace App\Services;

use App\Models\Depotvente;
use App\Models\Delegation;
use App\Models\Purchase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

class PurchaseExportService
{
    public function generateExport($queryPurchase, $email, $filename, $startDate = null, $endDate = null)
    {
        // Créer un fichier temporaire pour l'export
        $tempFilePath = storage_path('app/temp/' . $filename . '.xlsx');
        $tempDir = dirname($tempFilePath);
        
        if (!file_exists($tempDir)) {
            mkdir($tempDir, 0755, true);
        }
        
        // Générer le fichier Excel par lots
        $this->generateExcelByChunks($queryPurchase, $startDate, $endDate, $tempFilePath);
        
        // Envoyer le fichier par email
        $this->sendEmailWithAttachment($email, $tempFilePath, $filename);
        
        // Supprimer le fichier temporaire après l'envoi
        if (file_exists($tempFilePath)) {
            unlink($tempFilePath);
        }
    }
    
    private function generateExcelByChunks($queryPurchase, $startDate, $endDate, $outputPath)
    {
        // Créer une feuille de calcul temporaire
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        
        // Ajouter les en-têtes
        $headers = [
            'Reférence',
            'Date',
            'Heure',
            'Quantité achetée (Kg)',
            'Mode d\'achat',
            'Type d\'achat',
            'Statut',
            'Montant (FCFA)',
            'Montant réglé sur carte',
            'Montant réglé en Espèce (FCFA)',
            'Producteur',
            'Numéro de Téléphone Producteur',
            'Délégué',
            'Numéro de Téléphone Délégué',
            'Date d\'echeance'
        ];
        
        // Écrire les en-têtes
        for ($i = 0; $i < count($headers); $i++) {
            $sheet->setCellValueByColumnAndRow($i + 1, 1, $headers[$i]);
        }
        
        // Construire la requête de base
        $purchaseQuery = $this->buildPurchaseQuery($queryPurchase, $startDate, $endDate)->latest('created_at');
        
        // Traiter les achats par lots
        $currentRow = 2;
        $purchaseQuery->chunk(1000, function ($purchases) use ($sheet, &$currentRow) {
            // Charger les relations par lots pour optimiser les performances
            $purchaseIds = $purchases->pluck('id')->toArray();

            // Charger les relations pour tous les achats du chunk à la fois, en respectant la limite de 2100 paramètres
            $farmerIds = $purchases->pluck('farmer_id')->unique()->toArray();
            $userIds = $purchases->pluck('user_id')->unique()->toArray();

            $farmers = collect();
            if (!empty($farmerIds)) {
                $farmerChunks = array_chunk($farmerIds, 2000);
                foreach ($farmerChunks as $chunk) {
                    $farmers = $farmers->merge(\App\Models\Farmer::whereIn('id', $chunk)->get());
                }
            }
            $farmers = $farmers->keyBy('id');

            $users = collect();
            if (!empty($userIds)) {
                $userChunks = array_chunk($userIds, 2000);
                foreach ($userChunks as $chunk) {
                    $users = $users->merge(\App\Models\User::whereIn('id', $chunk)->get());
                }
            }
            $users = $users->keyBy('id');

            $purchaseItems = collect();
            if (!empty($purchaseIds)) {
                $purchaseItemChunks = array_chunk($purchaseIds, 2000);
                foreach ($purchaseItemChunks as $chunk) {
                    $purchaseItems = $purchaseItems->merge(\App\Models\PurchaseItem::whereIn('purchase_id', $chunk)->get());
                }
            }

            $depotventes = collect();
            if (!empty($purchaseIds)) {
                $depotventeChunks = array_chunk($purchaseIds, 2000);
                foreach ($depotventeChunks as $chunk) {
                    $depotventes = $depotventes->merge(\App\Models\Depotvente::whereIn('purchase_id', $chunk)->get());
                }
            }

            // Grouper les purchaseItems et depotventes par purchase_id
            $purchaseItemsByPurchase = $purchaseItems->groupBy('purchase_id');
            $depotventesByPurchase = $depotventes->groupBy('purchase_id');

            foreach ($purchases as $purchase) {
                // Utiliser les données pré-chargées
                $farmer = isset($farmers[$purchase->farmer_id]) ? $farmers[$purchase->farmer_id] : null;
                $user = isset($users[$purchase->user_id]) ? $users[$purchase->user_id] : null;
                $purchaseItemsForPurchase = $purchaseItemsByPurchase->get($purchase->id, collect());
                $depotventesForPurchase = $depotventesByPurchase->get($purchase->id, collect());

                // Déterminer le statut et le type d'achat
                if ($purchase->status == 'PAYE') {
                    $status = 'PAIEMENT EFFECTUÉ';
                } else {
                    if ($depotventesForPurchase->count() > 0) {
                        $status = 'PAIEMENT NON EFFECTUÉ';
                    } else {
                        $status = 'PAIEMENT EN ATTENTE';
                    }
                }

                if ($depotventesForPurchase->count() > 0) {
                    $typeAchat = 'DEPOT VENTE';
                } else {
                    $typeAchat = 'VENTE DIRECTE';
                }

                if ($purchase->origin == 'ONLINE') {
                    $origin = 'EN LIGNE';
                } else {
                    $origin = 'HORS LIGNE';
                }

                if ($depotventesForPurchase->count() > 0) {
                    $depotvente = $depotventesForPurchase->first();
                    $dueDate = $depotvente->due_date;
                } else {
                    $dueDate = '';
                }

                // Écrire la ligne de données
                $sheet->setCellValueByColumnAndRow(1, $currentRow, $purchase->reference);
                $sheet->setCellValueByColumnAndRow(2, $currentRow, date('d/m/Y', strtotime($purchase->created_at)));
                $sheet->setCellValueByColumnAndRow(3, $currentRow, date('H:i:s', strtotime($purchase->created_at)));
                $sheet->setCellValueByColumnAndRow(4, $currentRow, $purchaseItemsForPurchase->reduce(function ($total, $item) {
                    return $total + $item->weight;
                }, 0));
                $sheet->setCellValueByColumnAndRow(5, $currentRow, $origin);
                $sheet->setCellValueByColumnAndRow(6, $currentRow, $typeAchat);
                $sheet->setCellValueByColumnAndRow(7, $currentRow, $status);
                $sheet->setCellValueByColumnAndRow(8, $currentRow, $this->format_amount($purchaseItemsForPurchase->reduce(function ($total, $item) {
                    return $total + $item->amount;
                }, 0)));
                $sheet->setCellValueByColumnAndRow(9, $currentRow, $this->format_amount($purchase->amount_push));
                $sheet->setCellValueByColumnAndRow(10, $currentRow, $depotventesForPurchase->first() && $depotventesForPurchase->first()->status == 0 ? 0 : $this->format_amount($purchaseItemsForPurchase->reduce(function ($total, $item) {
                    return $total + $item->amount;
                }, 0) - $purchase->amount_push));
                $sheet->setCellValueByColumnAndRow(11, $currentRow, $farmer ? $farmer->lastname . ' ' . $farmer->firstname . ' ' : '');
                $sheet->setCellValueByColumnAndRow(12, $currentRow, $farmer ? $farmer->phone : '');
                $sheet->setCellValueByColumnAndRow(13, $currentRow, $user ? "{$user->lastname} {$user->firstname}" : "");
                $sheet->setCellValueByColumnAndRow(14, $currentRow, $user ? $user->phone : "");
                $sheet->setCellValueByColumnAndRow(15, $currentRow, $dueDate);

                $currentRow++;
            }
        });
        
        // Enregistrer le fichier Excel
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save($outputPath);
    }
    
    private function buildPurchaseQuery($queryPurchase, $startDate, $endDate)
    {
        $year_id = $queryPurchase['year_id'];

        $user = \App\Models\User::where('id', '=', $queryPurchase['userId'])->first();

        $user_type = $user->type;
        if (!in_array($user_type, ['DELEGATION', 'CONSEIL', 'AUTRES'])) {
            $agribusiness_id = $user->agribusiness->id;
        } else {
            $agribusiness_id = session()->get('agribusiness_id');
        }

        $speculation_id = session()->get('speculation_id');
        if (is_null($speculation_id)) {
            $speculation_id = \App\Models\Speculation::first()->id;
        }

        $year_purchase_id = session()->get('year_purchase_id');
        $year_ids = null;

        if ($speculation_id !== 'tout') {
            $year_ids = \App\Models\Year::where('speculation_id', $speculation_id)->where('state', 1)->get()->first()->id;
        } else {
            $years = \App\Models\Year::where('state', 1)->get()->pluck('id')->toArray();
            $year_ids = $years;
        }

        $purchaseQuery = Purchase::query(); // Ne pas charger avec toutes les relations ici

        // Appliquer les filtres en fonction du type d'utilisateur
        if ($user->type == "DELEGATION") {
            $purchaseQuery->whereHas('user', function ($query) use ($user) {
                $query->whereHas('agribusiness', function ($query) use ($user) {
                    $query->where('delegation_id', '=', $user->delegation_id);
                });
            });

            if (isset($year_purchase_id) && !is_null($year_purchase_id)) {
                $purchaseQuery->where('year_id', $year_purchase_id);
            } else {
                $purchaseQuery->whereHas('year', function ($query) {
                    $query->where('state', '=', 1);
                });
            }
        }
        elseif ($user->type == "CONSEIL") {
            if (!is_null(session()->get('agribusiness_id'))) {
                $purchaseQuery->whereHas('user', function ($q) {
                    $q->where('agribusiness_id', session()->get('agribusiness_id'));
                });
            }

            if (is_array($year_ids)) {
                // Utiliser une méthode qui évite la limite de 2100 paramètres
                $purchaseQuery = $this->applyInFilterSafely($purchaseQuery, 'year_id', $year_ids);
            } else {
                $purchaseQuery->where('year_id', $year_ids);
            }
        }
        elseif (isset($year_purchase_id) && !is_null($year_purchase_id) && $user->isAdmin()) {
            if ($year_purchase_id == 0) {
                $year_purchase_id = \App\Models\Year::where('state', 1)->pluck('id')->toArray();
            }

            $users = \App\Models\User::where('agribusiness_id', $agribusiness_id)->pluck('id')->toArray();
            if (!is_array($year_purchase_id)) {
                $purchaseQuery->where('year_id', '=', $year_purchase_id);
                // Appliquer la limite de 2100 paramètres pour les users
                $purchaseQuery = $this->applyInFilterSafely($purchaseQuery, 'user_id', $users);
            } else {
                // Appliquer la limite de 2100 paramètres pour les years
                $purchaseQuery = $this->applyInFilterSafely($purchaseQuery, 'year_id', $year_purchase_id);
                // Et pour les users
                $purchaseQuery = $this->applyInFilterSafely($purchaseQuery, 'user_id', $users);
            }
        }
        elseif (isset($year_ids) && !is_null($year_ids) && $user->isAdmin()) {
            $users = \App\Models\User::where('agribusiness_id', session()->get('agribusiness_id'))->where('type', 'delegue')->pluck('id')->toArray();
            // Appliquer les filtres avec limite de 2100 paramètres
            $purchaseQuery = $this->applyInFilterSafely($purchaseQuery, 'user_id', $users);
            $purchaseQuery->where('year_id', '=', $year_ids);
        }
        elseif (isset($agribusiness_id) && !is_null($agribusiness_id)) {
            $users = \App\Models\User::where('agribusiness_id', $agribusiness_id)->where('type', 'delegue')->pluck('id')->toArray();

            if (is_array($year_ids)) {
                // Appliquer la limite de 2100 paramètres
                $purchaseQuery = $this->applyInFilterSafely($purchaseQuery, 'year_id', $year_ids);
            } else {
                $purchaseQuery->where('year_id', $year_ids);
            }

            // Appliquer la limite de 2100 paramètres pour les users
            $purchaseQuery = $this->applyInFilterSafely($purchaseQuery, 'user_id', $users);
        }
        elseif ($user->isAdmin() || $user->isDeveloper() || $user->isPanelysAgent()) {
            $purchaseQuery->whereHas('year', function ($query) {
                $query->where('state', '=', 1);
            });
        }
        elseif (isset($year_purchase_id) && !is_null($year_purchase_id)) {
            if (is_array($year_ids)) {
                // Appliquer la limite de 2100 paramètres
                $purchaseQuery = $this->applyInFilterSafely($purchaseQuery, 'year_id', $year_ids);
            } else {
                $purchaseQuery->where('year_id', $year_ids);
            }

            $purchaseQuery->whereHas('user.agribusiness', function ($query) use ($user) {
                $query->where('agribusiness_id', '=', $user->agribusiness->id);
            });
        }
        else {
            $purchaseQuery->whereHas('year', function ($query) {
                $query->where('state', '=', 1);
            })
            ->whereHas('user', function ($query) use ($user) {
                $query->whereHas('agribusiness', function ($query) use ($user) {
                    $query->where('agribusiness_id', '=', $user->agribusiness->id);
                });
            });
        }

        if (isset($queryPurchase['user']) && !empty($queryPurchase['user'])) {
            $dr_id = $queryPurchase['user']['delegation_id'];
            $delegation = Delegation::find($dr_id);
            $departement = $delegation->departements;
            $departement_ids = $departement->pluck('name')->toArray();

            $purchaseQuery->whereHas('user', function ($q) use ($departement_ids) {
                if (count($departement_ids) <= 2000) {
                    $q->whereIn('departement', $departement_ids);
                } else {
                    // Diviser les valeurs en lots de 2000
                    $chunks = array_chunk($departement_ids, 2000);

                    $q->where(function ($subQuery) use ($chunks) {
                        foreach ($chunks as $index => $chunk) {
                            if ($index === 0) {
                                $subQuery->whereIn('departement', $chunk);
                            } else {
                                $subQuery->orWhereIn('departement', $chunk);
                            }
                        }
                    });
                }
            });
        }

        if (is_array($year_id)) {
            // Appliquer la limite de 2100 paramètres
            $purchaseQuery = $this->applyInFilterSafely($purchaseQuery, 'year_id', $year_id);
        } else {
            $purchaseQuery->where('year_id', $year_id);
        }

        // Filtre par date si les dates sont spécifiées
        if ($startDate) {
            $purchaseQuery->where('created_at', '>=', $startDate . ' 00:00:00');
        }

        if ($endDate) {
            $purchaseQuery->where('created_at', '<=', $endDate . ' 23:59:59');
        }

        return $purchaseQuery;
    }

    /**
     * Appliquer un filtre IN de manière sécurisée en respectant la limite de 2100 paramètres
     *
     * @param \Illuminate\Database\Query\Builder $query
     * @param string $column
     * @param array $values
     * @return \Illuminate\Database\Query\Builder
     */
    private function applyInFilterSafely($query, $column, $values)
    {
        if (empty($values)) {
            return $query;
        }

        if (count($values) <= 2000) { // Utiliser 2000 pour laisser une marge de sécurité
            return $query->whereIn($column, $values);
        }

        // Diviser les valeurs en lots de 2000
        $chunks = array_chunk($values, 2000);

        $query->where(function ($q) use ($chunks, $column) {
            foreach ($chunks as $index => $chunk) {
                if ($index === 0) {
                    $q->whereIn($column, $chunk);
                } else {
                    $q->orWhereIn($column, $chunk);
                }
            }
        });

        return $query;
    }
    
    private function sendEmailWithAttachment($email, $filePath, $filename)
    {
        Mail::send([], [], function ($message) use ($email, $filePath, $filename) {
            $message->to($email)
                ->subject('SETBC | Extraction en excel')
                ->attach($filePath, [
                    'as' => $filename . '.xlsx',
                    'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]);
        });
    }
    
    private function format_amount($amount)
    {
        return number_format($amount, 0, '.', ' ');
    }
}