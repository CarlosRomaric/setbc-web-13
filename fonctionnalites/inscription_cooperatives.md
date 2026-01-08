# Fonctionnalités du formulaire d'inscription des coopératives

## Vue d'ensemble
Le système d'inscription des coopératives est composé de deux étapes distinctes :
- Formulaire d'inscription étape 1 (signup-step-1.blade.php)
- Formulaire d'inscription étape 2 (signup-step-2.blade.php)

Ces formulaires permettent aux coopératives de s'inscrire au Système National de Traçabilité Bord-Champ.

## Formulaire d'inscription étape 1

### Informations générales de la coopérative
- **Matricule** : Champ obligatoire pour identifier la coopérative
- **Nom complet** : Champ obligatoire pour le nom complet de la coopérative
- **Sigle** : Champ obligatoire pour le sigle de la coopérative (ex. : SOCIETE COOPERATIVE TIEN- OULA (SCTO))
- **Délégation régionale** : Sélection obligatoire parmi les délégations existantes
- **Département du siège** : Sélection obligatoire parmi les départements (chargés dynamiquement selon la délégation sélectionnée)
- **Sous-préfecture du siège** : Champ obligatoire
- **Adresse physique** : Champ obligatoire (max 50 caractères)
- **Adresse postale** : Champ obligatoire (max 50 caractères)

### Informations sur les certifications et banques
- **Liste des certifications** : Sélection multiple de certifications disponibles
- **Liste des banques** : Sélection multiple de banques (max 3 choix)

### Documents requis
- **Registre de commerce** : Téléchargement obligatoire (formats acceptés : png, jpg, jpeg, pdf ; taille max : 2 Mo)
- **DFE** : Téléchargement obligatoire (formats acceptés : png, jpg, jpeg, pdf ; taille max : 2 Mo)

### Informations sur les membres
- **Nombre de sections** : Champ obligatoire (max 3 chiffres)
- **Nombre de délégués** : Champ obligatoire (max 5 chiffres)
- **Nombre de producteurs** : Champ obligatoire (max 7 chiffres)
- **Fichier des producteurs** : Téléchargement optionnel (formats acceptés : xlsx, xls, csv ; taille max : 2 Mo)

## Formulaire d'inscription étape 2

### Informations sur le Président du Conseil d'Administration (PCA)
- **Nom** : Champ obligatoire
- **Prénoms** : Champ obligatoire
- **Email personnelle** : Champ obligatoire
- **Contact** : Champ obligatoire (numéro de téléphone)
- **Type de pièce d'identité** : Sélection obligatoire parmi : CNI, passeport, permis de conduire, carte consulaire, carte de résident, attestation d'identité, pièce d'identité CEDEAO
- **Pièce d'identité (recto)** : Téléchargement obligatoire (formats acceptés : png, jpeg ; taille max : 2 Mo)
- **Pièce d'identité (verso)** : Téléchargement optionnel (formats acceptés : png, jpeg ; taille max : 2 Mo)

### Informations sur le Gérant
- **Nom** : Champ obligatoire (max 70 caractères)
- **Prénoms** : Champ obligatoire (max 30 caractères)
- **Email coopérative** : Champ obligatoire
- **Contact** : Champ obligatoire (numéro de téléphone)
- **Photo d'identité** : Téléchargement obligatoire (selfie ou photo d'identité, formats acceptés : png, jpeg ; taille max : 2 Mo)
- **Type de pièce d'identité** : Sélection obligatoire parmi les mêmes options que pour le PCA
- **Pièce d'identité (recto)** : Téléchargement obligatoire (formats acceptés : png, jpeg ; taille max : 2 Mo)
- **Pièce d'identité (verso)** : Téléchargement optionnel (formats acceptés : png, jpeg ; taille max : 2 Mo)

### Fonctionnalités spéciales
- **Option "Même personne pour PCA et Gérant"** : Case à cocher permettant d'indiquer si la même personne occupe les deux postes
- **Validation en temps réel** : Les champs sont validés en temps réel avec affichage d'erreurs
- **Téléchargement de fichiers** : Interface conviviale pour le téléchargement de documents avec indication des formats acceptés et de la taille maximale
- **Sélection multiple** : Utilisation de composants Selectize pour les sélections multiples (certifications, banques)
- **Masque de saisie** : Pour les numéros de téléphone
- **Protection CSRF** : Jeton CSRF intégré pour la sécurité des formulaires

## Validation et sécurité
- Validation côté client pour tous les champs obligatoires
- Vérification des formats de fichiers et des tailles maximales
- Protection contre les attaques CSRF via jeton
- Vérification des extensions de fichiers autorisées
- Messages d'erreur clairs et détaillés
- Bouton de validation désactivé tant que des erreurs existent

## Interface utilisateur
- Design responsive avec Bootstrap
- Icônes pour guider l'utilisateur
- Messages d'aide et d'instructions clairs
- Indication visuelle des champs obligatoires avec astérisque rouge
- Bouton de continuation pour passer à l'étape suivante