<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Roles\RolePermissionAssignmentRequest;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class RoleController extends Controller
{

    /**
     * @return Application|Factory|\Illuminate\Contracts\View\View
     * @throws AuthorizationException
     */
    public function index()
    {
        $this->authorize('ROLE LISTE');

        return view('backend.role.index');
    }

    /**
     * @param Role $role
     * @return Factory|View
     //* @throws AuthorizationException
     */
    public function showAssignPermissionForm(Role $role)
    {
        $this->authorize('ROLE ASSIGN PERMISSION');

        $permissions = Permission::orderBy('name')->get();
        $perPage = intdiv(count($permissions), 4);

        return view('backend.role.permission', compact('role', 'permissions', 'perPage'));
    }

    /**
     * @param RolePermissionAssignmentRequest $request
     * @param Role $role
     * @return RedirectResponse
     * @throws AuthorizationException
     */
    public function assignPermission(RolePermissionAssignmentRequest $request, Role $role)
    {
        $this->authorize('ROLE ASSIGN PERMISSION');

        $assign = $role->permissions()->sync($request->get('permission_id'));

        if (!$assign) {
            return back()->with([
                'status' => 'error', 'message' => 'L\'assignation des permissions a echouée'
            ]);
        }

        return back()->with([
            'status' => 'success', 'message' => 'L\'assignation des permissions a reussie'
        ]);
    }
}
