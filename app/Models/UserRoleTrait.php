<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

trait UserRoleTrait
{
    /**
     * User roles
     *
     * @return BelongsToMany
     */
    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * Check if user as role
     *
     * @param array $roles
     * @return bool
     */
    public function hasRole(...$roles)
    {
        foreach ($roles as $role) {
            $user = $this ?: auth()->user();
            if (in_array($role, $user->roles()->pluck('name')->toArray())) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check if user as role
     *
     * @param array $storages
     * @return bool
     */
    public function hasStorage(...$storages)
    {
        foreach ($storages as $storage) {
            $user = $this ?: auth()->user();
            if (in_array($storage, $user->storages()->pluck('name')->toArray())) {
                return true;
            }
        }
        return false;
    }

    /**
     * Determine if the user may perform the given permission.
     *
     * @param  Permission $permission
     * @return boolean
     */
    public function hasPermissionTo(Permission $permission)
    {
        return $this->hasPermissionThroughRole($permission);
    }

    /**
     * @param $permission
     * @return bool
     */
    protected function hasPermissionThroughRole($permission)
    {
        foreach ($permission->roles as $role) {
            if (in_array($role->id, $this->roles()->pluck('id')->toArray())) {
                return true;
            }
        }
        return false;
    }

    /**
     * @return bool
     */
    public function isMagasinier()
    {
        return $this->hasRole('MAGASINIER');
    }

    /**
     * @return bool
     */
    public function isPisteur()
    {
        return $this->hasRole('PISTEUR');
    }

    /**
     * @return bool
     */
    public function isDelegue()
    {
        return $this->hasRole('DELEGUE');
    }

	/**
     * @return bool
     */
    public function isPartner()
    {
        return $this->hasRole('PARTNER');
    }

    /**
     * @return bool
     */
    public function isAdmin()
    {
        return $this->hasRole('ADMINISTRATEUR');
    }

    /**
     * @return bool
     */
    public function isADG()
    {
        return $this->hasRole('ADG');
    }

    /**
     * @return bool
     */
    public function isDeveloper()
    {
        return $this->hasRole('DEVELOPER');
    }

    /**
     * @return bool
     */
    public function isPanelysAgent()
    {
        return $this->hasRole('PANELYS');
    }

    public function isDelegation()
    {
        return $this->hasRole('DELEGATION');
    }

    /**
     * @return bool
     */
    public function isConseil()
    {
        return $this->hasRole('CONSEIL');
    }

    /**
     * @return bool
     */
    public function isAgribusinessAdmin()
    {
        return $this->hasRole('ADMIN. COOPERATIVE');
    }

    /**
     * @return bool
     */
    public function isAgribusinessAdminSupervieur()
    {
        return $this->hasRole('ADMIN. COOPERATIVE SUPERVISEUR');
    }


    /**
     * @return bool
     */
    public function isAgribusinessAdg()
    {
        return $this->hasRole('ADG');
    }

    /**
     * @return bool
     */
    public function isBuyerAdmin()
    {
        return $this->hasRole('ADMIN. ACHETEUR');
    }

}
