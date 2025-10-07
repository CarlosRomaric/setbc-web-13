# Documentation de l'API syncFarmer

## Vue d'ensemble

L'API `syncFarmer` est une méthode dans le contrôleur `API\\FarmerController` qui permet de synchroniser les données des producteurs agricoles (farmers) entre l'application mobile et la base de données centrale. Cette fonction gère l'ajout de nouveaux producteurs, la mise à jour des informations existantes, et la détection des numéros de téléphone en double. Le processus est maintenant conçu pour continuer même si certaines erreurs surviennent sur des producteurs spécifiques.

## Étapes détaillées de la méthode

### 1. Validation des données d'entrée
- La méthode commence par valider les données envoyées dans la requête
- Elle s'assure que le tableau `farmers` est présent et que chaque producteur contient les champs obligatoires :
  - `identifier` (identifiant unique du producteur)
  - `lastname` (nom de famille)
  - `firstname` (prénom)
  - `phone` (numéro de téléphone principal - 10 chiffres exactement)
  - `other_phone` (numéro de téléphone secondaire, optionnel - 10 chiffres)
  - `residence` (lieu de résidence)
- Le `user_id` doit également être fourni et correspondre à un utilisateur existant

### 2. Vérification des informations utilisateur
- La méthode récupère l'utilisateur spécifié par `user_id` et ses relations (agribusiness)
- Elle vérifie que l'utilisateur a bien un `agribusiness_id`, un `departement`, et un `delegation_id`
- Si ces informations sont manquantes, la méthode renvoie une erreur

### 3. Récupération des numéros de téléphone existants
- La méthode récupère tous les numéros de téléphone déjà enregistrés dans la base de données
- Cela permet de détecter les doublons avant de traiter les nouvelles données

### 4. Récupération des informations de délégation
- La méthode récupère les détails de la délégation de l'utilisateur pour les utiliser dans les enregistrements

### 5. Processus de synchronisation par producteur
Contrairement à l'ancienne version, chaque producteur est traité individuellement dans sa propre transaction de base de données, ce qui permet de continuer le traitement même si une erreur survient sur un producteur spécifique.

### 6. Traitement de chaque producteur
Pour chaque producteur dans le tableau reçu :

#### a. Début de transaction individuelle
- Chaque producteur est traité dans sa propre transaction de base de données
- Cela permet d'isoler les erreurs et de ne pas affecter le traitement des autres producteurs

#### b. Vérification des doublons
- La méthode vérifie si les numéros de téléphone (principal et secondaire) existent déjà dans la base de données
- Si des doublons sont trouvés, le producteur est ajouté à la liste `duplicateFarmers` et ignoré pour le traitement

#### c. Vérification dans le système PUSH
- La méthode vérifie si les numéros de téléphone existent déjà dans le système PUSH
- Si c'est le cas, un commentaire est ajouté à l'information du producteur

#### d. Traitement des producteurs existants
- Si un producteur avec le même identifiant existe déjà :
  - Les informations sont mises à jour dans la base de données
  - Un enregistrement de synchronisation est créé avec l'action "updated"
  - La transaction est validée et le traitement continue avec le producteur suivant

#### e. Traitement des nouveaux producteurs
- Si le producteur n'existe pas :
  - Un nouvel enregistrement est créé dans la base de données
  - Un enregistrement de synchronisation est créé avec l'action "created"
  - Le producteur est ajouté à la liste des nouveaux producteurs pour y envoyer un SMS
  - La transaction est validée et le traitement continue avec le producteur suivant

#### f. Gestion des erreurs
- Si une erreur survient lors du traitement d'un producteur spécifique :
  - La transaction est annulée (rollback) uniquement pour ce producteur
  - Le producteur est ajouté à la liste `errorFarmers`
  - Le traitement continue avec le producteur suivant
  - L'erreur est journalisée dans les logs

### 7. Finalisation
- Une fois tous les producteurs traités, les SMS de bienvenue sont envoyés à tous les nouveaux producteurs enregistrés avec succès

### 8. Réponse finale
- La méthode renvoie une réponse JSON avec :
  - Le statut de l'opération (success, partial_success ou error)
  - Un message indiquant le résultat global de la synchronisation
  - Des données détaillées sur :
    - Le nombre de producteurs créés avec succès
    - Le nombre de producteurs mis à jour
    - La liste des doublons détectés
    - La liste des erreurs survenues avec les détails des producteurs affectés

## Gestion des erreurs
- Si une erreur survient à n'importe quelle étape pour un producteur spécifique :
  - Seule la transaction concernée est annulée
  - Le processus continue avec les autres producteurs
  - Une journalisation d'erreur est effectuée dans les logs
  - Les détails de l'erreur sont inclus dans la réponse finale

## Cas spéciaux
- Si des numéros de téléphone en double sont détectés, le processus continue mais le statut est changé à "partial_success"
- Si des erreurs surviennent sur certains producteurs, le processus continue mais le statut est changé à "partial_success"
- Les producteurs avec des numéros déjà existants dans PUSH reçoivent un commentaire dans leur enregistrement
- Les producteurs conformes sont enregistrés même si d'autres échouent