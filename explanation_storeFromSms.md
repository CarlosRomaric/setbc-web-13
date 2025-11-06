# Méthode `storeFromSms` - Explication détaillée

## 🎯 Objectif
Enregistrer un achat provenant d'un SMS dans le système.

---

## 📋 Étapes de la méthode

### **Étape 1 : Génération de la référence**
```php
$reference = $this->generateRef();
```
- Génère une référence au format `P-XXX-YYY` (ex: `P-123-456`)

---

### **Étape 2 : Identification de l'agriculteur**
```php
$farmerPhone = Farmer::where('phone', $request->get('phone'))->first();
$farmerId = Farmer::where('identifier', $request->get('farmer_id'))->orWhere('id', $request->get('farmer_id'))->first();
```
- Cherche l'agriculteur par téléphone OU par identifiant
- Si trouvé par téléphone → `$farmer = $farmerPhone`
- Si trouvé par ID → `$farmer = $farmerId`
- Si rien trouvé → **ERREUR** : "Ce producteur n'existe pas"

---

### **Étape 3 : Récupération de la spéculation (culture)**
```php
$speculation = Speculation::where('speculation_name', $request->get('speculation_name'))->first();
// Si pas trouvé, utilise 'Cacao' par défaut
```
- Trouve la culture (cacao, café, etc.)
- Si pas trouvé, utilise "Cacao" comme défaut

---

### **Étape 4 : Récupération de l'année active**
```php
$year = Year::where('speculation_id', $speculation->id)->where('state', '1')->first();
```
- Trouve l'année avec la spéculation et qui est active (`state = 1`)

---

### **Étape 5 : Vérification si l'achat existe déjà**
```php
$checkPurchase = Purchase::where('reference_synchro', '=', $request->get('id'))->first();
```
- Vérifie si un achat avec ce numéro de synchronisation existe déjà

---

### **Étape 6 : Traitement si l'achat EXISTE DÉJÀ**
```php
if (!is_null($checkPurchase)) {
    // Gestion de la mise à jour ou correction du producteur
}
```
- Si le producteur est différent → corrige le producteur
- Si l'achat est incomplet ou impayé → complète l'achat
- Si l'achat est complet → message "achat déjà effectué"

---

### **Étape 7 : Traitement si l'achat N'EXISTE PAS**
```php
$purchaseSms = PurchaseSms::where('reference', '=', $request->get('id'))->first();
```
- Cherche dans la table `purchase_sms` pour voir si un paiement a été traité

---

### **Étape 8 : Création de l'achat**
```php
$purchase = Purchase::firstOrCreate(['reference_synchro' => $request->get('id')], [
    'reference' => (!is_null($purchaseSms) && $purchaseSms->reference_panelys) 
                   ? $purchaseSms->reference_panelys 
                   : $reference,
    // ... autres données
]);
```
- **POINT CLEF** : La référence peut être :
  - `reference_panelys` (venant de `purchase_sms`, potentiellement un UUID) 
  - OU `$reference` (format P-XXX-YYY)

---

### **Étape 9 : Enregistrement des détails de l'achat**
```php
foreach ($request->get('weights') as $item) {
    $purchaseItem = PurchaseItem::create([...]);
    $this->createSealed(...);
}
```
- Parcourt chaque poids dans la requête
- Crée un item d'achat pour chaque poids
- Crée/marque les scellés comme utilisés

---

### **Étape 10 : Calcul du montant en espèces**
```php
$cash_amount = $total - $amountPush;
```
- Total dû - Montant payé = Montant en espèces

---

### **Étape 11 : Traitement du paiement**
```php
$this->createOrUpdatePaymentInfo(...);
```
- Gère le paiement via le système Panelys
- Envoie des SMS de confirmation
- Gère les échecs de paiement

---

### **Étape 12 : Réponse finale**
```php
return response()->json([
    'success' => true,
    'message' => 'Purchase successfully created.',
    'meta' => []
], 200);
```
- Retourne une réponse JSON avec succès

---

## 🎯 Point de vigilance important

- **La référence peut être un UUID** si `reference_panelys` existe dans `purchase_sms`
- **Sinon** elle est au format `P-XXX-YYY` (ex: `P-123-456`)
- Le système priorise toujours `reference_panelys` si disponible

---

## 🔍 Pourquoi une référence pourrait être un UUID ?

1. **Origine du système de paiement** : Quand un paiement SMS est traité avec succès via Panelys, le système de paiement retourne un `transactionId`

2. **Stockage** : Ce `transactionId` (potentiellement un UUID) est sauvegardé dans `purchase_sms.reference_panelys`

3. **Utilisation** : Lorsque `storeFromSms` est appelée, elle utilise ce UUID comme référence officielle

4. **Conséquence** : L'achat dans la table `purchases` aura comme référence un UUID provenant du système de paiement