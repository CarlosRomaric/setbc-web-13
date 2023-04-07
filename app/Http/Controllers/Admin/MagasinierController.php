<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Storage;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MagasinierController extends Controller
{
    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */
    public function index()
    {
        $this->authorize('MAGASINIER LISTE');

        return view('backend.magasinier.index');
    }

    /**
     * @param User $user
     * @return Application|Factory|View
     */
    public function createAssignStorage(User $user)
    {
        $storages = Storage::query()
            ->latest('created_at')
            ->retrievingForAgribusinessAndBuyer()
            ->get();

        return view('backend.magasinier.storage', compact('storages', 'user'));
    }


    /**
     * @param Request $request
     * @param User $user
     * @return RedirectResponse
     * @throws AuthorizationException
     */
    public function storeAssignStorage(Request $request, User $user)
    {
        $this->authorize('MAGASINIER LISTE'); //TODO Change permission after

        $create = $user->storages()->sync($request->get('storage_id'));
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
