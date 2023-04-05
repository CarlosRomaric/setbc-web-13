<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Role extends Model
{

    protected $dates = [
        'created_at',
        'updated_at',
    ];

    public function roles()
    {
        return $this->belongsToMany(User::class, 'role_user');
    }

    public function scopeFilter($query, array $filters)
    {
        $query->when($filters['search'] ?? null, function ($query, $search) {
            $query->where('name', 'like', '%'.$search.'%');
        });
    }

    /**
     * Role Permission
     *
     * @return BelongsToMany
     */
    public function permissions()
    {
        return $this->belongsToMany(Permission::class)->withTimestamps();
    }

    /**
     * Grant the given permission to a role.
     *
     * @param  Permission $permission
     * @return mixed
     */
    public function givePermissionTo(Permission $permission)
    {
        return $this->permissions()->save($permission);
    }

    /**
     * Grant the given permission to a role.
     *
     * @param  Permission $permission
     * @return mixed
     */
    public function hasPermission(Permission $permission)
    {
        return $this->permissions()->get()->whereIn('id', $permission->id)->isNotEmpty();
    }

    protected function serializeDate(DateTimeInterface $date)
    {
        return $date->format('Y-m-d H:i:s');
    }

    public function scopeGetFromProfil(Builder $builder)
    {
        if (auth()->user()->isDeveloper()) {
            $builder->whereIn('name', [
                'ADMINISTRATEUR',
                'PANELYS',
                'DEVELOPER',
                'ADMIN. COOPERATIVE',
                'ADMIN. ACHETEUR',
                'PISTEUR',
                'DELEGUE',
                'MAGASINIER',
            ]);
        }

        if (auth()->user()->isPanelysAgent()) {
            $builder->whereIn('name', [
                'ADMINISTRATEUR',
                'PANELYS',
                'ADMIN. COOPERATIVE',
                'ADMIN. ACHETEUR',
            ]);
        }

        if (auth()->user()->isAdmin()) {
            $builder->whereIn('name', [
                'ADMINISTRATEUR',
                'ADMIN. COOPERATIVE',
                'ADMIN. ACHETEUR',
            ]);
        }

        if (auth()->user()->isAgribusinessAdmin()) {
            $builder->whereIn('name', [
                'ADMIN. COOPERATIVE',
                'DELEGUE',
                'MAGASINIER',
            ]);
        }

        if (auth()->user()->isBuyerAdmin()) {
            $builder->whereIn('name', [
                'ADMIN. ACHETEUR',
                'PISTEUR',
                'MAGASINIER',
            ]);
        }
    }
}
