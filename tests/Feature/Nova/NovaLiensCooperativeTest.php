<?php

namespace Tests\Feature\Nova;

use App\Models\User as UserModel;
use App\Nova\DepotVente;
use App\Nova\Farmer;
use App\Nova\MonitoringActivity;
use App\Nova\Purchase;
use App\Nova\Storage;
use App\Nova\User;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Http\Requests\NovaRequest;
use Tests\TestCase;

/**
 * ============================================================================
 *  LA DÉFINITION DES LIENS NOVA QUI EFFAÇAIENT DES DONNÉES EN SILENCE
 * ============================================================================
 *
 * 🐞 LE DÉFAUT PROTÉGÉ ICI. Un champ BelongsTo de Nova SANS « searchable() »
 * affiche une liste déroulante qui charge TOUTE la table liée avant de retenir
 * la valeur actuelle. Un enregistrement envoyé avant la fin de ce chargement
 * part VIDE, et un champ « nullable() » l'accepte : le lien passe à NULL, sans
 * erreur ni message. En PROD, le journal Nova (action_events) en montre 23 sur
 * des fiches utilisateur et 9 sur des fiches producteur.
 *
 * Ce test lit la DÉFINITION des champs — sans base, sans requête HTTP :
 *
 *   1. les liens vers les grosses tables sont en mode recherche ;
 *   2. les liens qui ne doivent jamais être vides ne sont plus « nullable » ;
 *   3. la délégation du producteur reste modifiable, en recherche, et protégée
 *      contre l'effacement par un enregistrement vide ;
 *   4. les recherches qu'ouvrent ces liens sont plafonnées.
 *
 * ⚠️ LA VALIDATION, ELLE, EST TESTÉE AILLEURS : NovaEnregistrementCooperativeTest
 * envoie les formulaires sur les vraies routes Nova et vérifie la base. On ne la
 * reconstruit pas ici à la main : une copie de la logique de fusion des règles
 * de Nova divergerait un jour de l'original, et les deux tests se
 * contrediraient sur la même règle.
 */
class NovaLiensCooperativeTest extends TestCase
{
    /** Une requête Nova quelconque : la définition des champs en a besoin. */
    private function requete(): NovaRequest
    {
        return NovaRequest::create('/nova-api/users/1', 'PUT');
    }

    /** Le champ BelongsTo d'attribut donné, dans les champs d'une ressource. */
    private function champ($ressource, string $attribut): BelongsTo
    {
        $champ = collect($ressource->fields($this->requete()))->first(
            fn ($f) => $f instanceof BelongsTo && $f->attribute === $attribut
        );

        $this->assertNotNull($champ, get_class($ressource) . " : le champ BelongsTo « {$attribut} » est introuvable.");

        return $champ;
    }

    /** @test */
    public function les_liens_vers_les_grosses_tables_sont_en_mode_recherche()
    {
        // [ressource, attribut] : chaque lien vers une table volumineuse
        // (coopératives, producteurs, achats) qu'un formulaire Nova modifie.
        $liens = [
            [new User(new UserModel()), 'agribusiness'],
            [new Storage(new \App\Models\Storage()), 'agribusiness'],
            [new DepotVente(new \App\Models\Depotvente()), 'agribusiness'],
            [new DepotVente(new \App\Models\Depotvente()), 'farmer'],
            [new DepotVente(new \App\Models\Depotvente()), 'purchase'],
            [new MonitoringActivity(new \App\Models\MonitoringActivity()), 'agribusiness'],
        ];

        foreach ($liens as [$ressource, $attribut]) {
            $this->assertTrue(
                $this->champ($ressource, $attribut)->searchable,
                get_class($ressource) . " : le lien « {$attribut} » doit rester searchable(), "
                    . "sinon un enregistrement rapide l'efface en silence."
            );
        }
    }

    /** @test */
    public function les_liens_qui_ne_doivent_jamais_etre_vides_ne_sont_plus_nullable()
    {
        // Sans « nullable() », Nova pose lui-même « required » : un champ vide
        // est refusé au lieu d'effacer le lien. Données PROD au 28/10/2026 :
        // aucun dépôt-vente ni aucun achat n'a l'un de ces liens vide.
        $liens = [
            [new DepotVente(new \App\Models\Depotvente()), 'agribusiness'],
            [new DepotVente(new \App\Models\Depotvente()), 'farmer'],
            [new DepotVente(new \App\Models\Depotvente()), 'purchase'],
            [new Purchase(new \App\Models\Purchase()), 'year'],
        ];

        foreach ($liens as [$ressource, $attribut]) {
            $this->assertFalse(
                $this->champ($ressource, $attribut)->nullable,
                get_class($ressource) . " : le lien « {$attribut} » ne doit pas redevenir nullable()."
            );
        }
    }

    /** @test */
    public function la_delegation_du_producteur_reste_modifiable_et_protegee()
    {
        $champ = $this->champ(new Farmer(new \App\Models\Farmer()), 'delegationRegional');

        // Le support s'en sert tous les jours (541 saisies en PROD) : le champ
        // reste dans le formulaire, en mode recherche…
        $this->assertTrue($champ->showOnUpdate, 'La délégation doit rester modifiable dans Nova.');
        $this->assertTrue($champ->searchable, 'La délégation doit être en mode recherche.');

        // … et son écriture passe par fillUsing(), qui ignore un vide au lieu
        // d'effacer. Le comportement lui-même est prouvé sur la vraie route par
        // NovaRecetteCooperativeTest.
        $this->assertNotNull($champ->fillCallback, 'Un enregistrement vide ne doit pas effacer la délégation.');
    }

    /** @test */
    public function les_recherches_ouvertes_par_ces_liens_sont_plafonnees()
    {
        // Sans plafond, Nova renvoie TOUTES les correspondances : sur ~305 000
        // achats, taper « 1 » ramenait des dizaines de milliers de lignes.
        foreach ([\App\Nova\Purchase::class, \App\Nova\Agribusiness::class] as $ressource) {
            $this->assertNotNull($ressource::$relatableSearchResults, "{$ressource} : la recherche doit être plafonnée.");
            $this->assertLessThanOrEqual(100, $ressource::$relatableSearchResults);
        }
    }
}
