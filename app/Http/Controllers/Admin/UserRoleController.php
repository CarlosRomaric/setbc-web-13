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

        $roles = Role::getFromProfil()->whereNotIn('id', self::rolesOuvrantNova())->orderBy('name')->get();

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

        // ⚠️ Seuls les rôles que l'écran propose (Role::getFromProfil) se cochent
        // ou se décochent ici (revue appsec du second facteur). Les autres — dont
        // le rôle technique NOVA, qui ouvre /admin — sont conservés tels quels :
        // un POST forgé ne peut ni se les donner, ni les retirer à quelqu'un.
        $proposes = Role::getFromProfil()->whereNotIn('id', self::rolesOuvrantNova())->pluck('id')->map(fn ($id) => (string) $id)->all();
        $demandes = array_map('strval', (array) $request->get('role_id', []));
        $horsEcran = $user->roles()->pluck('roles.id')->map(fn ($id) => (string) $id)
            ->reject(fn ($id) => in_array($id, $proposes, true))->all();

        $create = $user->roles()->sync(array_values(array_unique(array_merge(
            array_values(array_intersect($demandes, $proposes)),
            $horsEcran
        ))));
        if (!$create) {
            return back()->with([
                'status' => 'error', 'message' => 'Enregistrement echoué'
            ]);
        }

        return back()->with([
            'status' => 'success', 'message' => 'Enregistrement reussi'
        ]);
    }

    /**
     * Rôles qui ouvrent Nova : le rôle NOVA par son nom ET tout rôle qui porte la
     * permission NOVA ACCES — par identifiant, pour qu'un renommage ne le fasse
     * pas passer pour un rôle ordinaire (contre-revue appsec).
     *
     * @return string[]
     */
    private static function rolesOuvrantNova(): array
    {
        $parPermission = \Illuminate\Support\Facades\DB::table('permission_role')
            ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
            ->where('permissions.name', \App\Support\NovaAccess::PERMISSION)
            ->pluck('permission_role.role_id');
        $parNom = Role::where('name', \App\Support\NovaAccess::ROLE)->pluck('id');

        return $parPermission->merge($parNom)->map(fn ($id) => (string) $id)->unique()->values()->all();
    }
}
