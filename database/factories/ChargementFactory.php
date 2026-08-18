<?php

namespace Database\Factories;

use App\Models\Chargement;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * ============================================================================
 *  UN CHARGEMENT
 * ============================================================================
 *
 * Un chargement est une DEMANDE d'enlèvement : une quantité annoncée
 * (« quantity »), que des lignes de chargement (« chargement_items ») viennent
 * ensuite remplir peu à peu. L'écart entre les deux est ce que l'écran appelle
 * « quantité demandée » et « quantité chargée ».
 *
 * ⚠️ LE RATTACHEMENT À UNE COOPÉRATIVE EST INDIRECT. La table « chargements »
 * ne porte PAS de agribusiness_id : elle porte un « user_id ». La coopérative se
 * lit donc sur l'AUTEUR du chargement (users.agribusiness_id), et c'est ce
 * chemin-là que le cloisonnement de l'écran emprunte. Créer un chargement sans
 * se soucier de son auteur revient à le placer hors de tout périmètre.
 *
 * ⚠️ « status » est une CHAÎNE LIBRE, pas une énumération : la base accepte
 * n'importe quoi. Les valeurs réellement écrites par l'application sont
 * « En attente », « Démarré », « En pause » et « Terminé ». Voir la constante
 * ci-dessous — s'en servir plutôt que de recopier la chaîne évite les fautes
 * d'accent, qui ne produisent aucune erreur mais vident l'écran.
 */
class ChargementFactory extends Factory
{
    protected $model = Chargement::class;

    /** Les statuts que l'application écrit réellement. */
    public const STATUTS = ['En attente', 'Démarré', 'En pause', 'Terminé'];

    public function definition(): array
    {
        return [
            'reference' => 'CHG-' . strtoupper($this->faker->unique()->bothify('??####')),
            'user_id' => User::factory(),
            'speculation_id' => Speculation::factory(),
            'year_id' => Year::factory(),
            'quantity' => 1000,
            'load_quantity' => 0,
            'date' => now()->toDateString(),
            'status' => 'En attente',
            'type_produit' => null,
            'certification_id' => null,
        ];
    }

    /** Le chargement est demandé par cet utilisateur — donc par SA coopérative. */
    public function byUser(User $user): self
    {
        return $this->state(fn () => ['user_id' => $user->id]);
    }

    /** Le chargement appartient à cette campagne. */
    public function forYear(Year $year): self
    {
        return $this->state(fn () => [
            'year_id' => $year->id,
            'speculation_id' => $year->speculation_id,
        ]);
    }

    /** Le chargement porte ce statut (voir STATUTS). */
    public function withStatus(string $statut): self
    {
        return $this->state(fn () => ['status' => $statut]);
    }
}
