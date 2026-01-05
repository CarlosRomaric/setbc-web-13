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
        return self::hasRole('MAGASINIER');
    }

    /**
     * @return bool
     */
    public function isPisteur()
    {
        return self::hasRole('PISTEUR');
    }

    /**
     * @return bool
     */
    public function isDelegue()
    {
        return self::hasRole('DELEGUE');
    }

	/**
     * @return bool
     */
    public function isPartner()
    {
        return self::hasRole('PARTNER');
    }

    /**
     * @return bool
     */
    public function isAdmin()
    {
        return self::hasRole('ADMINISTRATEUR');
    }

    /**
     * @return bool
     */
    public function isADG()
    {
        return self::hasRole('ADG');
    }

    /**
     * @return bool
     */
    public function isDeveloper()
    {
        return self::hasRole('DEVELOPER');
    }

    /**
     * @return bool
     */
    public function isPanelysAgent()
    {
        return self::hasRole('PANELYS');
    }
    
    public function isDelegation()
    {
        return self::hasRole('DELEGATION');
    }

    /**
     * @return bool
     */
    public function isConseil()
    {
        return self::hasRole('CONSEIL');
    }

    /**
     * @return bool
     */
    public function isAgribusinessAdmin()
    {
        return self::hasRole('ADMIN. COOPERATIVE');
    }

    /**
     * @return bool
     */
    public function isAgribusinessAdminSupervieur()
    {
        return self::hasRole('ADMIN. COOPERATIVE SUPERVISEUR');
    }


    /**
     * @return bool
     */
    public function isAgribusinessAdg()
    {
        return self::hasRole('ADG');
    }

    /**
     * @return bool
     */
    public function isBuyerAdmin()
    {
        return self::hasRole('ADMIN. ACHETEUR');
    }

}
