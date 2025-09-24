<?php

namespace App\Policies;

use App\Models\Year;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class YearPolicy
{
    use HandlesAuthorization;

    private $admins = ['kone', 'eric', 'nadou'];
    private $yearOnlyUsers = ['conseilcc']; // Add specific usernames here

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user)
    {
        // Allow admins and year-only users
        return in_array($user->username, $this->admins) || 
               in_array($user->username, $this->yearOnlyUsers);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Year $year)
    {
        return $this->viewAny($user);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user)
    {
        return in_array($user->username, $this->admins) ||
               in_array($user->username, $this->yearOnlyUsers);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Year $year)
    {
        return in_array($user->username, $this->admins) ||
               in_array($user->username, $this->yearOnlyUsers);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Year $year)
    {
        // Only admins can delete
        return in_array($user->username, $this->admins);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Year $year)
    {
        return in_array($user->username, $this->admins);
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Year $year)
    {
        return in_array($user->username, $this->admins);
    }
}