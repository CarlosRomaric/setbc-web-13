<?php

namespace Tests\Feature\Chargement;

use App\Models\Agribusiness;
use App\Models\Certification;
use App\Models\Chargement;
use App\Models\ChargementItem;
use App\Models\Delegation;
use App\Models\Departement;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Sealed;
use App\Models\Speculation;
use App\Models\Storage;
use App\Models\User;
use App\Models\Year;
use App\Support\ChargementDepuisAchatsAccess;
use Illuminate\Support\Facades\DB;
use Tests\Support\GrantsPermissions;
use Tests\Support\NeutralizesShutdownObservers;

/**
 * ============================================================================
 *  LE DÉCOR COMMUN DES TESTS « CONSTITUER DEPUIS LES ACHATS »
 * ============================================================================
 *
 * Une coopérative de cacao (et sa voisine), deux délégués, un magasin, une
 * certification, et un gestionnaire de chargement (rôle ADG) porteur de la
 * permission CHARGEMENT DEPUIS ACHATS. La coopérative est dans la liste de
 * config/chargement.php, sa voisine non.
 *
 * ⚠️ LA PERMISSION EST DONNÉE PAR GrantsPermissions, qui (re)définit le Gate :
 * créée après le démarrage de l'application, elle n'en aurait pas.
 *
 * ⚠️ fresh() SUR LES COMPTES : sortis de la fabrique, les agribusiness_id sont
 * des objets Uuid ; le scan les compare en strict, comme en production où ils
 * arrivent de la base en chaînes.
 */
trait DecorDepuisAchats
{
    use GrantsPermissions, NeutralizesShutdownObservers;

    protected Speculation $cacao;
    protected Speculation $cafe;
    protected Year $campagne;
    protected Year $campagnePassee;
    protected Year $campagneCafe;
    protected Agribusiness $coop;
    protected Agribusiness $coopVoisine;
    protected Storage $magasin;
    protected Storage $autreMagasin;
    protected Certification $bio;
    protected User $gestionnaire;
    protected User $delegueA;
    protected User $delegueB;
    protected User $delegueVoisin;

    protected function monterLeDecor(): void
    {
        // Les observateurs d'achat planifient un recalcul de hash à l'extinction
        // de PHP : sans ce garde, fatal APRÈS « OK » (code de sortie 255).
        $this->neutralizeShutdownObservers();

        $this->cacao = Speculation::factory()->cacao()->create();
        $this->cafe = Speculation::factory()->cafe()->create();
        $this->campagne = Year::factory()->current()->forSpeculation($this->cacao)->create(['name' => 'Campagne cacao en cours']);
        $this->campagnePassee = Year::factory()->past()->forSpeculation($this->cacao)->create(['name' => 'Campagne cacao passée']);
        $this->campagneCafe = Year::factory()->current()->forSpeculation($this->cafe)->create();

        // Les codes des tests (0724…, 1024…) doivent être conformes : un scellé
        // absent n'est recréé que si sa DR existe et sa campagne est connue.
        $this->drExistantes(['07', '10']);

        $delegation = Delegation::factory()->create();
        $this->coop = Agribusiness::factory()->forDelegation($delegation)->create(['departement' => 'DEPT-TEST-CHARGEMENT']);
        $this->coopVoisine = Agribusiness::factory()->forDelegation($delegation)->create();
        $this->ouvrirAuChargementDepuisAchats($this->coop);

        Departement::create(['name' => 'DEPT-TEST-CHARGEMENT', 'delegation_id' => (string) $delegation->id, 'code_ccc' => '7']);

        $this->magasin = Storage::factory()->forAgribusiness($this->coop)->create(['name' => 'Magasin principal']);
        $this->autreMagasin = Storage::factory()->forAgribusiness($this->coop)->create(['name' => 'Magasin annexe']);

        $this->bio = Certification::create(['name' => 'Bio 301', 'code' => '301', 'speculation_id' => $this->cacao->id]);

        $this->delegueA = $this->compte('delegue', $this->coop, ['firstname' => 'Awa', 'lastname' => 'KONE']);
        $this->delegueB = $this->compte('delegue', $this->coop, ['firstname' => 'Brice', 'lastname' => 'YAO']);
        $this->delegueVoisin = $this->compte('delegue', $this->coopVoisine);

        $this->gestionnaire = $this->gestionnaireDeChargement();
    }

    protected function ouvrirAuChargementDepuisAchats(Agribusiness $coop, bool $ouvert = true): void
    {
        $liste = array_diff((array) config('chargement.depuis_achats_cooperatives', []), [$coop->reference]);

        config(['chargement.depuis_achats_cooperatives' => $ouvert ? array_merge($liste, [$coop->reference]) : array_values($liste)]);
    }

    /** Campagnes de scellés connues, et délégations portant ces DR. */
    protected function drExistantes(array $drs): void
    {
        config(['sealeds.campaign_codes' => ['2324', '2425', '2526', '2627', '2728']]);

        foreach ($drs as $dr) {
            if (! Delegation::where('identifier', $dr)->exists()) {
                Delegation::factory()->create(['identifier' => $dr]);
            }
        }
    }

    /** Un compte ADG de la coopérative, avec la permission. */
    protected function gestionnaireDeChargement(?Agribusiness $coop = null): User
    {
        $user = $this->compteAvecRole('ADG', $coop ?? $this->coop, 'ADG');
        $this->grantPermission($user, ChargementDepuisAchatsAccess::PERMISSION);

        return $user->fresh();
    }

    protected function compte(string $type, Agribusiness $coop, array $attributs = []): User
    {
        return User::factory()->create(array_merge([
            'type' => $type,
            'agribusiness_id' => $coop->id,
        ], $attributs))->fresh();
    }

    protected function compteAvecRole(string $role, Agribusiness $coop, string $type = 'COOPERATIVE'): User
    {
        $user = $this->compte($type, $coop);
        $this->attacherRole($user, $role);

        return $user->fresh();
    }

    protected function attacherRole(User $user, string $role): void
    {
        $roleModele = \App\Models\Role::firstOrCreate(['name' => $role]);

        DB::table('role_user')->insert([
            'role_id' => $roleModele->id,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Un achat, ses sacs (code => poids) et ses attributs (certifications,
     * created_at, year, reference…).
     */
    protected function acheter(User $delegue, array $sacs, array $attributs = []): Purchase
    {
        $campagne = $attributs['year'] ?? $this->campagne;
        unset($attributs['year']);

        $achat = Purchase::factory()
            ->byUser($delegue)
            ->forYear($campagne)
            ->forFarmer($attributs['farmer'] ?? Farmer::factory()->create())
            ->create(array_merge(['certifications' => 'BIO 301'], array_diff_key($attributs, ['farmer' => 1])));

        foreach ($sacs as $code => $poids) {
            PurchaseItem::create([
                'purchase_id' => $achat->id,
                'code' => (string) $code,
                'weight' => $poids,
                'amount' => 0,
            ]);
        }

        return $achat;
    }

    /**
     * Un chargement déjà constitué par le SCAN, qui porte ces codes — ce que
     * StoreChargementJob laisse en base.
     */
    protected function chargementScanne(array $codes, string $statut = 'Terminé', ?User $auteur = null): Chargement
    {
        $magasinier = $this->compte('MAGASINIER', $this->coop);

        $chargement = Chargement::factory()
            ->byUser($auteur ?? $this->compte('ADG', $this->coop))
            ->forYear($this->campagne)
            ->withStatus($statut)
            ->create(['quantity' => 5000, 'load_quantity' => 0, 'certification_id' => $this->bio->id]);

        $chargement->storages()->attach([$this->magasin->id]);

        $poids = 0;
        foreach ($codes as $code) {
            $scelle = Sealed::where('code', (string) $code)->first()
                ?? Sealed::create(['code' => (string) $code, 'statut' => 'USED']);
            $sac = (float) PurchaseItem::where('code', (string) $code)->sum('weight');

            ChargementItem::create([
                'chargement_id' => $chargement->id,
                'storage_id' => $this->magasin->id,
                'user_id' => $magasinier->id,
                'sealed_id' => $scelle->id,
                'weight' => $sac,
            ]);
            $poids += $sac;
        }

        $chargement->update(['load_quantity' => $poids]);

        return $chargement->fresh();
    }

    /** L'en-tête d'un nouveau chargement, comme la fenêtre « Nouveau chargement ». */
    protected function entete(array $surcharges = []): array
    {
        return array_merge([
            'speculation_id' => $this->cacao->id,
            'certification_id' => $this->bio->id,
            'storage_id' => $this->magasin->id,
            'quantity' => 5000,
        ], $surcharges);
    }

    /** Les codes des sacs d'un chargement. */
    protected function codesDuChargement(Chargement $chargement): array
    {
        return DB::table('chargement_items')
            ->join('sealeds', 'sealeds.id', '=', 'chargement_items.sealed_id')
            ->where('chargement_items.chargement_id', $chargement->id)
            ->orderBy('sealeds.code')
            ->pluck('sealeds.code')
            ->map(function ($code) {
                return (string) $code;
            })
            ->all();
    }
}
