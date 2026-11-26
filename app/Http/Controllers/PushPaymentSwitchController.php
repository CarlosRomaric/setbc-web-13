<?php

namespace App\Http\Controllers;

use App\Services\Push\PushPaymentSwitch;
use Illuminate\Http\Request;

/**
 * Bascule de l'interrupteur des paiements Push, depuis le portail développeur.
 * Réservée au rôle DEVELOPER (Gate « viewDeveloper »). Voir PushPaymentSwitch
 * pour ce que la coupure bloque.
 */
class PushPaymentSwitchController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function update(Request $request)
    {
        $this->authorize('viewDeveloper');

        $data = $request->validate([
            'enabled' => 'required|boolean',
            // Le motif est obligatoire pour couper : c'est la première chose
            // qu'on cherchera en voyant tous les paiements échouer.
            'reason' => 'nullable|required_if:enabled,0|string|max:500',
        ], [
            'reason.required_if' => 'Indiquez le motif de la coupure des paiements Push.',
        ]);

        $enabled = (bool) $data['enabled'];

        PushPaymentSwitch::set($enabled, $data['reason'] ?? null, $request->user());

        return redirect()
            ->route('developer.dashboard')
            ->with('push_payments_status', $enabled
                ? 'Paiements Push réactivés.'
                : 'Paiements Push désactivés : tous les paiements Push échouent et le dépôt-vente est bloqué.');
    }
}
