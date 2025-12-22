Ton erreur memory exhausted vient surtout de deux choses combinées :

Tu charges énormément d’IDs en mémoire (pluck()->toArray()), parfois des dizaines ou centaines de milliers.

Ensuite tu les re-découpes en chunks PHP, ce qui explose la mémoire avant même que la base n’ait fini son boulot.

👉 Bonne nouvelle : tout ce que tu fais peut être calculé directement en SQL, sans charger de tableaux géants en PHP.

🎯 Objectif

❌ Éviter pluck()->toArray()

❌ Éviter array_chunk

❌ Éviter les relations inutiles (with)

✅ Laisser la base de données compter (COUNT DISTINCT / JOIN)

✅ Une seule requête optimisée

🧠 Principe d’optimisation

Au lieu de :

récupérer les purchases

puis compter les purchase_items en PHP

👉 On fait un JOIN direct entre purchase_items et purchases, avec les filtres nécessaires.

✅ Version optimisée (rapide + memory-safe)
💡 Fonction réécrite (logique conservée)
public function calculateTotalnumberBagsYearActive(Request $request)
{
$year = (new GetSelectedYear())->run();
$yearId = $year->id;
$speculationId = session()->get('speculation_id');

    $query = PurchaseItem::query()
        ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
        ->join('users', 'purchases.user_id', '=', 'users.id')
        ->join('years', 'purchases.year_id', '=', 'years.id');

    /**
     * ADMIN / ADG / SUPERVISEUR
     */
    if (
        auth()->user()->isAgribusinessAdmin() ||
        auth()->user()->isAgribusinessAdg() ||
        auth()->user()->isAgribusinessAdminSupervieur()
    ) {
        $query->where('users.agribusiness_id', auth()->user()->agribusiness->id);
    }

    /**
     * CONSEIL
     */
    elseif (!is_null(session()->get('agribusiness_id')) && auth()->user()->type === "CONSEIL") {
        $query->where('users.agribusiness_id', session()->get('agribusiness_id'));
    }

    /**
     * AUTRES PROFILS (delegation)
     */
    else {
        $delegationId = trim(auth()->user()->delegation_id);

        if ($delegationId !== '') {
            $query->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
                  ->where('agribusinesses.delegation_id', $delegationId);
        }
    }

    /**
     * Filtre année / spéculation
     */
    if ($speculationId !== 'tout') {
        $query->where('purchases.year_id', $yearId);
    } else {
        $query->where('years.state', 1);
    }

    /**
     * COUNT DISTINCT pour éviter les doublons
     */
    $totalBags = $query
        ->distinct('purchase_items.code')
        ->count('purchase_items.code');

    return response()->json(['result' => $totalBags]);

}

🚀 Pourquoi cette version est beaucoup plus performante
✅ Avant

Chargement massif d’IDs en RAM

Découpage PHP (array_chunk)

Plusieurs requêtes SQL

💥 Risque élevé de Allowed memory size exhausted

✅ Maintenant

1 seule requête SQL

Aucun tableau géant en PHP

COUNT DISTINCT géré par la base

Mémoire quasi nulle côté PHP

⚡ 10x à 100x plus rapide selon le volume

🔧 Index SQL recommandés (très important)

Si ce n’est pas déjà fait, ajoute ces index :

CREATE INDEX idx_purchase_items_purchase_id ON purchase_items(purchase_id);
CREATE INDEX idx_purchase_items_code ON purchase_items(code);
CREATE INDEX idx_purchases_year_id ON purchases(year_id);
CREATE INDEX idx_users_agribusiness_id ON users(agribusiness_id);
CREATE INDEX idx_agribusinesses_delegation_id ON agribusinesses(delegation_id);

🧠 En résumé

❌ PHP ne doit jamais compter de gros volumes

✅ SQL est fait pour ça

❌ pluck()->toArray() = bombe mémoire

✅ JOIN + COUNT DISTINCT = solution propre

Si tu veux, je peux aussi :

te donner la version SQL pure

analyser le plan d’exécution

ou adapter la requête à MySQL / PostgreSQL / SQL Server précisément 👌
