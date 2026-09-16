<?php

namespace App\Http\Livewire\Adg;

use App\Models\User;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

class EditAdg extends ModalComponent
{
    use LivewireAlert;
    use \Illuminate\Foundation\Auth\Access\AuthorizesRequests;

    public $user;
    public $password;
    public $password_confirmation;
    public $loading = false;
    protected $rules = [
        'user.reference' => 'required|string',
        'user.lastname' => 'required|string',
        'user.firstname' => 'required|string',
        //'user.email' => 'required|email|min:8',
        //'user.username' => 'required',
        'user.phone' => 'required|numeric|digits:10',
        'password' => 'nullable|required_with:password_confirmation|min:4|same:password_confirmation',
        'password_confirmation' => 'nullable|required_with:password|min:4|same:password',
    ];

    /**
     * ⚠️ **LA PORTE EST ICI, PAS DANS LE TABLEAU.** AdgTable masque le bouton
     * « Modifier » quand le droit manque — mais un composant Livewire est
     * joignable par sa propre route interne, avec son nom pour seule clé. Sans ce
     * contrôle, tout utilisateur connecté pourrait ouvrir ce formulaire et
     * réécrire le compte d'un gestionnaire de chargements, MOT DE PASSE COMPRIS.
     *
     * C'est exactement ce que la demande vise : « appliquer également la
     * restriction backend/API si ces opérations peuvent être exécutées
     * directement ».
     */
    public function mount(User $user)
    {
        $this->authorize('ADG EDITION');

        $this->user = $user;
    }

    public function update()
    {
        // ⚠️ Revérifié à l'ENREGISTREMENT, et pas seulement à l'ouverture. Entre
        // les deux, le composant a fait un aller-retour par le navigateur : c'est
        // une nouvelle requête, qui doit prouver le même droit.
        $this->authorize('ADG EDITION');

        $this->validate();
        $this->loading = true;
        if (isset($this->password) && !empty($this->password)) {
            $this->user->password = bcrypt($this->password);
        }
        $this->user->phone = str_replace(' ', '', $this->user->phone);
        $this->user->update();

        $this->reset();
        $this->closeModal();

        $this->alert('success', 'Modification reussie.', [
            'position' => 'top-end',
            'timer' => 3000,
            'toast' => true,
            'text' => '',
            'width' => '300',
        ]);
        sleep(5);
        $this->loading = false;
        $this->emit('refreshList');
    }

    public function render()
    {
        return view('livewire.adg.edit-adg');
    }

}