<?php


namespace App\Http\Controllers\Admin;


use App\Http\Controllers\Controller;
use App\Http\Requests\Users\UserRoleRequest;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class UserRoleController extends Controller
{
    /**
     * Show the form for creating a new resource.
     *
     * @param User $user
     * @return Application|Factory|View
     * @throws AuthorizationException
     */
    public function create(User $user)
    {
        $this->authorize('USER ASSIGN ROLE');

        $roles = Role::getFromProfil()->orderBy('name')->get();

        return view('backend.user.role', compact('user', 'roles'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param UserRoleRequest $request
     * @param User $user
     * @return RedirectResponse
     * @throws AuthorizationException
     */
    public function store(UserRoleRequest $request, User $user)
    {
        $this->authorize('USER ASSIGN ROLE');

        $create = $user->roles()->sync($request->get('role_id'));
        if (!$create) {
            return back()->with([
                'status' => 'error', 'message' => 'Enregistrement echoué'
            ]);
        }

        return back()->with([
            'status' => 'success', 'message' => 'Enregistrement reussi'
        ]);
    }
}
