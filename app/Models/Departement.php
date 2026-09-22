<?php

namespace App\Models;

use Illuminate\Support\Str;

class Departement extends Model
{
    /**
     * Override parent model UUID behavior for auto-incrementing ID
     */
    protected $keyType = 'int';
    
    public $incrementing = true;

    /**
     * Override the parent boot method to prevent UUID generation for this model
     */
    public static function boot()
    {
        parent::boot();
        
        // Remove the creating event listener that adds UUID
        static::getEventDispatcher()->forget('eloquent.creating: ' . static::class);
        
        // Re-register without UUID generation
        static::creating(function ($model) {
            // Do nothing - let the database handle the auto-increment ID
        });
    }

    public function farmers()
    {
        return $this->hasMany(Farmer::class, 'departement', 'name');
    }

    /**
     * ⚠️ « delegation_id » NE CONTIENT PAS L'IDENTIFIANT DE LA DÉLÉGATION.
     *
     * Il contient son « identifier » — un code court, « 07 » pour DIVO — et non
     * sa clé primaire, qui est un UUID. La migration déclare pourtant une clé
     * étrangère vers « delegations.id » : elle est trompeuse, c'est cette
     * relation-ci qui dit la vérité du schéma.
     *
     * Joindre sur « id » ne lève aucune erreur : la jointure ne ramène
     * simplement RIEN, et l'écran affiche une liste vide qu'on prend pour une
     * absence de données.
     */
    public function delegation()
    {
        return $this->belongsTo(Delegation::class,'delegation_id','identifier');
    }

    /**
     * ========================================================================
     *  LES NOMS DE DÉPARTEMENTS D'UNE DÉLÉGATION
     * ========================================================================
     *
     * Rend des NOMS et non des identifiants, parce que c'est un nom que porte
     * « farmers.departement » : la table des producteurs ne référence pas les
     * départements, elle en recopie le libellé.
     *
     * @param  mixed $delegation  L'UUID d'une délégation, son « identifier », ou null.
     * @return array<int, string> Les noms, triés ; vide si la délégation est inconnue.
     */
    public static function nomsDeLaDelegation($delegation): array
    {
        if (empty($delegation)) {
            return [];
        }

        // On accepte les deux formes : l'écran manipule l'UUID (c'est ce que
        // portent la session et les listes déroulantes), la table des
        // départements attend l'« identifier ». Traduire ici évite que chaque
        // appelant ait à connaître cette subtilité — et se trompe.
        $identifier = Delegation::where('id', $delegation)->value('identifier')
            ?: $delegation;

        return static::where('delegation_id', $identifier)
            ->orderBy('name')
            ->pluck('name')
            ->all();
    }

    /**
     * Tous les noms de départements, triés.
     *
     * @return array<int, string>
     */
    public static function tousLesNoms(): array
    {
        return static::orderBy('name')->pluck('name')->all();
    }
}

