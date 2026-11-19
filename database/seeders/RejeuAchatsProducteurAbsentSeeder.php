<?php

namespace Database\Seeders;

use App\Models\Delegation;
use App\Models\Farmer;
use App\Models\PaiementFailed;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use App\Services\Farmer\PreEnregistrementsEnAttente;
use App\Services\Farmer\PurchaseFarmerResolver;
use App\Services\Sealed\SealedUsage;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * ============================================================================
 *  REJEU DES ACHATS REFUSÉS « CE PRODUCTEUR N'EXISTE PAS »
 * ============================================================================
 *
 * Du 12 au 17/11/2026, la limite de pré-enregistrement a refusé la création de
 * nouveaux producteurs à la synchro ; leurs achats sont partis en 400 « Ce
 * producteur n'existe pas » (purchase/store) ou en 200 avec le même message
 * (purchase/sms/store) : ~2 200 achats jamais enregistrés. Corrigé pour la
 * suite par 1df7fb9c ; ce seeder recrée ceux qui sont perdus.
 *
 * SOURCE : telescope_entries — la requête du terminal (payload complet) et,
 * pour le producteur, la fiche que la synchro a refusée (« quota_exceeded »).
 *
 * POUR CHAQUE ACHAT (par ordre du premier refus) :
 *   1. déjà en base (purchases.reference_synchro = id du terminal) → ignoré ;
 *   2. un de ses scellés est déjà dans purchase_items — ou déjà repris plus
 *      haut dans ce rejeu (renvoi du même achat sous un autre id) → ignoré ;
 *   3. achat Mobile Money → ignoré (on ne rejoue pas un versement) ;
 *   4. producteur : trouvé par id ou téléphone ; sinon créé (kyc '-2') depuis
 *      la fiche refusée à la synchro ; sinon → ignoré ;
 *   5. créé comme purchase/store l'aurait fait. Part carte push > 0 → IMPAYE
 *      + paiement_failed : le délégué le relance depuis « Paiement en
 *      attente ». Sinon (espèces) → PAYE. Aucun SMS, aucun appel Push.
 *
 * ⚠️ SIMULATION PAR DÉFAUT : rien n'est écrit, un rapport CSV est produit.
 *
 *   php artisan db:seed --class=RejeuAchatsProducteurAbsentSeeder --force
 *   REJEU_APPLIQUER=1 php artisan db:seed --class=RejeuAchatsProducteurAbsentSeeder --force
 *
 * Fenêtre : REJEU_DEPUIS (défaut 2026-11-12 00:00), REJEU_JUSQUA (défaut
 * maintenant). Rapport : storage/app/rejeu/achats_producteur_absent_<date>.csv
 *
 * ⚠️ À lancer LE SOIR : écrire sur purchases en journée fige les achats des
 * terminaux (RCSI désactivé en prod).
 */
class RejeuAchatsProducteurAbsentSeeder extends Seeder
{
    private const MESSAGE_REFUS = "%producteur n'existe pas%";

    private bool $appliquer;

    /** Scellés repris par ce rejeu (simulation comprise). */
    private array $codesPris = [];

    /** identifier => fiche telle que la synchro l'aurait insérée. */
    private array $fichesRefusees = [];

    private array $rapport = [];

    public function run(): void
    {
        $this->appliquer = in_array(strtolower((string) env('REJEU_APPLIQUER', '')), ['1', 'true', 'oui'], true);
        $depuis = Carbon::parse(env('REJEU_DEPUIS', '2026-11-12 00:00'));
        $jusqua = env('REJEU_JUSQUA') ? Carbon::parse(env('REJEU_JUSQUA')) : now();

        $this->out(($this->appliquer ? 'APPLICATION' : 'SIMULATION (rien n\'est écrit)') . " — du {$depuis} au {$jusqua}");

        $achats = $this->achatsRefuses($depuis, $jusqua);
        $this->out(count($achats) . ' achats refusés distincts trouvés dans telescope');

        $this->fichesRefusees = $this->fichesRefuseesALaSynchro($depuis->copy()->subDays(3), $jusqua);
        $this->out(count($this->fichesRefusees) . ' fiches producteur refusées à la synchro');

        // En journée : ne jamais faire attendre les achats des terminaux. Un achat
        // du rejeu qui attend un verrou plus de 5 s abandonne (« erreur » au
        // rapport, repris au passage suivant), et on souffle entre deux achats.
        $pauseMs = (int) env('REJEU_PAUSE_MS', 200);
        if ($this->appliquer && DB::connection()->getDriverName() === 'sqlsrv') {
            DB::statement('SET LOCK_TIMEOUT 5000');
        }

        foreach ($achats as $i => $achat) {
            $ligne = $this->traiter($achat);
            $this->rapport[] = $ligne;

            if ($this->appliquer && $ligne['resultat'] === 'cree' && $pauseMs > 0) {
                usleep($pauseMs * 1000);
            }
            if (($i + 1) % 100 === 0) {
                $this->out('  ' . ($i + 1) . ' / ' . count($achats) . ' traités');
            }
        }

        $this->ecrireRapport();
    }

    // ------------------------------------------------------------------------
    //  LECTURE DE TELESCOPE
    // ------------------------------------------------------------------------

    /**
     * Les achats refusés, un par id terminal, dans l'ordre du premier refus.
     * Lu jour par jour : une requête sur toute la période dépasse les délais.
     */
    private function achatsRefuses(Carbon $depuis, Carbon $jusqua): array
    {
        $achats = [];

        foreach ($this->jours($depuis, $jusqua) as [$debut, $fin]) {
            $lignes = $this->telescope($debut, $fin)
                ->where(function ($q) {
                    $q->where('content', 'like', '%PurchaseController@store"%')
                        ->orWhere('content', 'like', '%PurchaseController@storeFromSms"%');
                })
                ->where('content', 'like', self::MESSAGE_REFUS)
                ->orderBy('created_at')
                ->get(['created_at', 'content']);

            foreach ($lignes as $ligne) {
                $contenu = json_decode($ligne->content, true);
                $payload = $contenu['payload'] ?? [];
                $id = trim((string) ($payload['id'] ?? ''));

                if ($id === '' || isset($achats[$id])) {
                    continue;
                }

                $achats[$id] = [
                    'id' => $id,
                    'refuse_le' => Carbon::parse($ligne->created_at),
                    'endpoint' => str_contains($contenu['controller_action'] ?? '', 'storeFromSms') ? 'sms/store' : 'store',
                    'user_id' => $contenu['user']['id'] ?? null,
                    'payload' => $payload,
                ];
            }

            $this->out("  {$debut->toDateString()} : " . count($achats) . ' cumulés');
        }

        return array_values($achats);
    }

    /** Les fiches que farmers-synchronisation a refusées pour la limite. */
    private function fichesRefuseesALaSynchro(Carbon $depuis, Carbon $jusqua): array
    {
        $fiches = [];

        foreach ($this->jours($depuis, $jusqua) as [$debut, $fin]) {
            $lignes = $this->telescope($debut, $fin)
                ->where('content', 'like', '%FarmerController@syncFarmer%')
                ->where('content', 'like', '%quota_exceeded_count%')
                ->where('content', 'not like', '%"quota_exceeded_count":0%')
                ->orderBy('created_at')
                ->get(['content']);

            foreach ($lignes as $ligne) {
                $contenu = json_decode($ligne->content, true);
                $refuses = array_column($contenu['response']['data']['quota_exceeded'] ?? [], 'identifier');

                foreach ($contenu['payload']['farmers'] ?? [] as $fiche) {
                    if (isset($fiche['identifier']) && in_array($fiche['identifier'], $refuses, true)) {
                        // La plus récente l'emporte : le délégué a pu corriger la fiche.
                        $fiches[$fiche['identifier']] = $fiche;
                    }
                }
            }
        }

        return $fiches;
    }

    private function telescope(Carbon $debut, Carbon $fin)
    {
        $requete = DB::table('telescope_entries')
            ->where('type', 'request')
            ->where('created_at', '>=', $debut->format('Y-m-d H:i:s'))
            ->where('created_at', '<', $fin->format('Y-m-d H:i:s'));

        // Lecture sans verrou sur SQL Server : ne bloque pas les écritures de Telescope.
        if (DB::connection()->getDriverName() === 'sqlsrv') {
            $requete->lock('WITH (NOLOCK)');
        }

        return $requete;
    }

    private function jours(Carbon $depuis, Carbon $jusqua): array
    {
        $jours = [];
        for ($debut = $depuis->copy(); $debut < $jusqua; $debut = $debut->copy()->addDay()) {
            $jours[] = [$debut, min($debut->copy()->addDay(), $jusqua->copy())];
        }

        return $jours;
    }

    // ------------------------------------------------------------------------
    //  UN ACHAT
    // ------------------------------------------------------------------------

    private function traiter(array $achat): array
    {
        $payload = $achat['payload'];
        $ligne = [
            'reference_synchro' => $achat['id'],
            'refuse_le' => $achat['refuse_le']->format('Y-m-d H:i:s'),
            'endpoint' => $achat['endpoint'],
            'user_id' => $achat['user_id'],
            'farmer_id' => $payload['farmer_id'] ?? '',
            'phone' => $payload['phone'] ?? '',
            'sacs' => 0,
            'poids' => 0,
            'resultat' => '',
            'detail' => '',
        ];

        $sacs = $this->sacs($payload);
        $ligne['sacs'] = count($sacs);
        $ligne['poids'] = round(array_sum(array_column($sacs, 'weight')), 2);
        $codes = array_column($sacs, 'code');

        if (count($sacs) === 0) {
            return $this->resultat($ligne, 'ignore', 'aucun sac dans la requête');
        }

        if (Purchase::where('reference_synchro', $achat['id'])->exists()) {
            return $this->resultat($ligne, 'ignore', 'déjà enregistré');
        }

        $dejaPris = array_values(array_intersect($codes, array_keys($this->codesPris)));
        if (! $dejaPris) {
            $dejaPris = PurchaseItem::whereIn('code', $codes)->pluck('code')->map(fn ($c) => trim((string) $c))->unique()->values()->all();
        }
        if ($dejaPris) {
            return $this->resultat($ligne, 'ignore', 'scellés déjà utilisés : ' . implode(' ', $dejaPris));
        }

        if (($payload['gateway'] ?? null) === Purchase::GATEWAY_MOBILE_MONEY) {
            return $this->resultat($ligne, 'ignore', 'achat Mobile Money : versement à traiter à la main');
        }

        $user = $achat['user_id'] ? User::find($achat['user_id']) : null;
        if (! $user) {
            return $this->resultat($ligne, 'ignore', 'délégué introuvable');
        }

        $year = $this->campagne($payload);
        if (! $year) {
            return $this->resultat($ligne, 'ignore', 'campagne introuvable');
        }

        [$farmer, $origineProducteur] = $this->producteur($payload, $user);
        if (! $farmer && $origineProducteur === null) {
            return $this->resultat($ligne, 'ignore', 'producteur introuvable et absent des refus de synchro');
        }

        foreach ($codes as $code) {
            $this->codesPris[$code] = true;
        }

        if (! $this->appliquer) {
            return $this->resultat($ligne, 'a_creer', $origineProducteur);
        }

        try {
            $reference = DB::transaction(function () use ($achat, $payload, $sacs, $user, $year, &$farmer) {
                $farmer = $farmer ?: $this->creerProducteur($payload, $user);

                return $this->creerAchat($achat, $payload, $sacs, $user, $year, PurchaseFarmerResolver::resolve($farmer));
            });
        } catch (Throwable $e) {
            foreach ($codes as $code) {
                unset($this->codesPris[$code]);
            }
            Log::error('Rejeu achat producteur absent : échec', ['reference_synchro' => $achat['id'], 'error' => $e->getMessage()]);

            return $this->resultat($ligne, 'erreur', $e->getMessage());
        }

        return $this->resultat($ligne, 'cree', "{$reference} ({$origineProducteur})");
    }

    /** Les sacs de la requête : chaîne JSON (store) ou tableau (sms/store). */
    private function sacs(array $payload): array
    {
        $poids = $payload['weights'] ?? [];
        if (is_string($poids)) {
            $poids = json_decode($poids, true) ?: [];
        }

        $sacs = [];
        foreach ($poids as $sac) {
            $code = trim((string) ($sac['code'] ?? ''));
            if ($code !== '') {
                $sacs[] = ['code' => $code, 'weight' => (float) ($sac['weight'] ?? 0)];
            }
        }

        return $sacs;
    }

    private function campagne(array $payload): ?Year
    {
        if (! empty($payload['year_id']) && $year = Year::find($payload['year_id'])) {
            return $year;
        }

        $speculation = Speculation::where('speculation_name', $payload['speculation_name'] ?? 'Cacao')->first()
            ?? Speculation::where('speculation_name', 'Cacao')->first();

        return $speculation ? Year::where('speculation_id', $speculation->id)->where('state', '1')->first() : null;
    }

    /**
     * [producteur existant, origine] ; producteur null + origine non nulle =
     * à créer depuis la fiche refusée ; [null, null] = introuvable.
     */
    private function producteur(array $payload, User $user): array
    {
        $farmerId = trim((string) ($payload['farmer_id'] ?? ''));
        $phone = trim((string) ($payload['phone'] ?? ''));

        $farmer = Farmer::query()
            ->where(function ($q) use ($farmerId, $phone) {
                $q->where('id', $farmerId);
                if ($phone !== '') {
                    $q->orWhere('phone', $phone);
                }
            })
            ->orderBy('id')
            ->first();

        if ($farmer) {
            return [$farmer, 'producteur existant'];
        }

        // Service livré avec 1df7fb9c : absent tant que ce commit n'est pas déployé,
        // le seeder doit pouvoir tourner seul (un seul fichier copié sur le serveur).
        if ($this->appliquer && class_exists(PreEnregistrementsEnAttente::class)
            && $retenu = app(PreEnregistrementsEnAttente::class)->creerPourAchat($farmerId, $user)) {
            return [$retenu, 'producteur créé (fiche retenue)'];
        }

        if (isset($this->fichesRefusees[$farmerId])) {
            return [null, 'producteur créé (fiche refusée à la synchro)'];
        }

        return [null, null];
    }

    /** La fiche que la synchro aurait insérée (FarmerController::syncFarmer). */
    private function creerProducteur(array $payload, User $user): Farmer
    {
        $fiche = $this->fichesRefusees[trim((string) $payload['farmer_id'])];
        $delegation = Delegation::find(optional($user->agribusiness)->delegation_id);

        Farmer::insert([
            'id' => $fiche['identifier'],
            'identifier' => $fiche['identifier'],
            'numPieceIdentite' => $fiche['numPieceIdentite'] ?? null,
            'lastname' => $fiche['lastname'] ?? '',
            'firstname' => $fiche['firstname'] ?? '',
            'phone' => $fiche['phone'] ?? ($payload['phone'] ?? null),
            'other_phone' => $fiche['other_phone'] ?? null,
            'residence' => $fiche['residence'] ?? null,
            'sub_prefecture' => $fiche['sub_prefecture'] ?? null,
            'birthday' => $fiche['birthday'] ?? null,
            'birth_place' => $fiche['birth_place'] ?? null,
            'departement' => $user->departement,
            'delegation' => optional($delegation)->delegation_name,
            'agribusiness_id' => $user->agribusiness_id,
            'kyc' => Farmer::KYC_PRE_ENREGISTRE,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Farmer::findOrFail($fiche['identifier']);
    }

    /** Comme PurchaseController::store, sans paiement ni SMS. */
    private function creerAchat(array $achat, array $payload, array $sacs, User $user, Year $year, Farmer $farmer): string
    {
        $reference = $this->reference();
        $amountPush = (int) ($payload['amount_push'] ?? 0);
        $date = $achat['refuse_le'];

        $purchase = Purchase::create([
            'reference_synchro' => $achat['id'],
            'reference' => $reference,
            'setbc_reference' => $reference,
            'farmer_id' => $farmer->id,
            'user_id' => $user->id,
            'amount_push' => $amountPush,
            'latitude' => $payload['latitude'] ?? null,
            'longitude' => $payload['longitude'] ?? null,
            'origin' => $payload['origin'] ?? 'ONLINE',
            'type' => $payload['type'] ?? null,
            'year_id' => $year->id,
            'certifications' => $payload['certifications'] ?? null,
            'total_amount_purchase' => $payload['total_amount_purchase'] ?? null,
            'created_at' => $date,
            'updated_at' => $date,
        ]);

        $total = 0;
        foreach ($sacs as $sac) {
            $montant = $year->price * $sac['weight'];
            $total += $montant;

            $item = PurchaseItem::create([
                'purchase_id' => $purchase->id,
                'code' => $sac['code'],
                'weight' => number_format($sac['weight'], 2, '.', ''),
                'amount' => $montant,
                'created_at' => $date,
                'updated_at' => $date,
            ]);

            app(SealedUsage::class)->markUsed($user, $sac['code'], $item->id);
        }

        $cash = (isset($payload['amount_cash']) && $payload['amount_cash'] !== '')
            ? $payload['amount_cash']
            : $total - $amountPush;
        DB::update('UPDATE purchases SET cash_amount = ? WHERE id = ?', [$cash, $purchase->id]);

        $purchase = Purchase::find($purchase->id);

        if ($amountPush > 0) {
            // Le crédit carte n'est jamais parti : le délégué le relance.
            PaiementFailed::updateOrCreate(['reference' => $reference], [
                'pos_id' => optional($user->agribusiness)->pos_id,
                'sender' => $user->username_panelys,
                'receiver' => $farmer->phone,
                'amount' => $amountPush,
                'type' => 'ONLINE',
                'reason' => 'Rejeu : achat refusé le ' . $date->format('d/m/Y H:i') . ' (producteur absent)',
                'user_id' => $user->id,
            ]);
            $purchase->status = 'IMPAYE';
        } else {
            $purchase->status = 'PAYE';
            $purchase->date_paiement = $date->copy()->startOfHour();
        }

        // Ce save déclenche aussi le calcul hash / poids total (PurchaseObserver).
        $purchase->save();

        Log::info('Rejeu achat producteur absent : créé', [
            'reference_synchro' => $achat['id'],
            'purchase_id' => $purchase->id,
            'reference' => $reference,
            'farmer_id' => $farmer->id,
        ]);

        return $reference;
    }

    /** Même format et mêmes exclusions que PurchaseController::generateRef(). */
    private function reference(): string
    {
        $exclues = json_decode(@file_get_contents(storage_path('app/references.json')) ?: '[]', true) ?: [];

        do {
            $code = 'P-' . random_int(100, 999) . '-' . random_int(1000, 9999);
        } while (in_array($code, $exclues, true)
            || Purchase::where('reference', $code)->orWhere('setbc_reference', $code)->exists());

        return $code;
    }

    // ------------------------------------------------------------------------
    //  RAPPORT
    // ------------------------------------------------------------------------

    private function resultat(array $ligne, string $resultat, string $detail): array
    {
        $ligne['resultat'] = $resultat;
        $ligne['detail'] = $detail;

        return $ligne;
    }

    private function ecrireRapport(): void
    {
        $compte = array_count_values(array_column($this->rapport, 'resultat'));
        foreach ($compte as $resultat => $nombre) {
            $this->out("  {$resultat} : {$nombre}");
        }

        $motifs = [];
        foreach ($this->rapport as $ligne) {
            if ($ligne['resultat'] === 'ignore') {
                $motif = preg_replace('/ : .*/', '', $ligne['detail']);
                $motifs[$motif] = ($motifs[$motif] ?? 0) + 1;
            }
        }
        foreach ($motifs as $motif => $nombre) {
            $this->out("    ignoré — {$motif} : {$nombre}");
        }

        $dossier = storage_path('app/rejeu');
        if (! is_dir($dossier)) {
            mkdir($dossier, 0775, true);
        }
        $fichier = $dossier . '/achats_producteur_absent_' . now()->format('Ymd_His') . ($this->appliquer ? '' : '_simulation') . '.csv';

        $f = fopen($fichier, 'w');
        fputcsv($f, array_keys($this->rapport[0] ?? ['vide' => '']));
        foreach ($this->rapport as $ligne) {
            fputcsv($f, $ligne);
        }
        fclose($f);

        $this->out("Rapport : {$fichier}");
    }

    private function out(string $message): void
    {
        if ($this->command) {
            $this->command->info($message);
        }
    }
}
