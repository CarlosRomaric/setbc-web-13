# Fonctionnalités du formulaire de connexion et de réinitialisation du mot de passe

## Vue d'ensemble
Le système d'authentification comprend trois formulaires principaux :
- Formulaire de connexion permettant aux utilisateurs enregistrés de se connecter à leur compte
- Formulaire de réinitialisation du mot de passe pour les utilisateurs ayant oublié leurs identifiants
- Formulaire de changement de mot de passe pour les utilisateurs connectés souhaitant modifier leur mot de passe

Tous ces formulaires font partie du système backend du Système National de Traçabilité Bord-Champ.

## Formulaire de connexion

### Interface utilisateur
- **Design responsive** : Interface s'adaptant aux différentes tailles d'écrans
- **Logo et bannière** : Affichage du logo de l'application et d'une image de cacao pour l'identité visuelle
- **Style personnalisé** : Utilisation de couleurs spécifiques (vert foncé #768801) pour l'identité visuelle du système

### Champs de connexion
- **Identifiant** : Champ de texte pour saisir l'identifiant de l'utilisateur (peut être un email ou un nom d'utilisateur)
- **Mot de passe** : Champ de mot de passe avec option d'affichage/masquage

### Fonctionnalités spéciales
- **Affichage/masquage du mot de passe** : Bouton permettant de basculer entre l'affichage et le masquage du mot de passe saisi
- **Soumission du formulaire** : Bouton "Se connecter" pour envoyer les informations d'identification
- **Mot de passe oublié** : Lien permettant à l'utilisateur de réinitialiser son mot de passe

### Validation et sécurité
- **Protection CSRF** : Jeton CSRF intégré pour la sécurité des formulaires
- **Validation côté serveur** : Affichage des erreurs de validation pour les champs incorrects
- **Limitation des tentatives** : Système de limitation des tentatives de connexion (throttling) pour prévenir les attaques par force brute
- **Gestion des erreurs** : Messages d'erreur spécifiques pour différents types de problèmes (identifiants incorrects, compte bloqué, etc.)

### Messages système
- **Messages de succès/erreur** : Affichage des messages de session pour informer l'utilisateur de l'état de sa requête
- **Messages de limitation** : Affichage spécifique en cas de dépassement du nombre de tentatives autorisées

### Navigation
- **Lien vers la réinitialisation du mot de passe** : Accès direct à la page de réinitialisation pour les utilisateurs ayant oublié leurs identifiants

## Formulaire de réinitialisation du mot de passe (Mot de passe oublié)

### Vue d'ensemble
Ce formulaire permet aux utilisateurs de demander un lien de réinitialisation de mot de passe en fournissant leur adresse email.

### Champs de saisie
- **Email** : Champ de texte pour saisir l'adresse email associée au compte

### Interface utilisateur
- **Titre clair** : "Mot de passe oublié" pour indiquer la fonction du formulaire
- **Design cohérent** : Même style visuel que les autres formulaires d'authentification
- **Bouton d'action** : Bouton "Réinitialiser" pour envoyer la demande

### Validation et sécurité
- **Protection CSRF** : Jeton CSRF intégré
- **Validation de l'email** : Vérification que l'email est au bon format et existe dans le système
- **Messages de confirmation** : Affichage de messages de succès ou d'erreur selon le résultat de la demande

## Formulaire de changement de mot de passe

### Vue d'ensemble
Ce formulaire permet aux utilisateurs connectés de modifier leur mot de passe actuel.

### Champs de saisie
- **Mot de passe actuel** : Champ de mot de passe pour vérifier l'identité de l'utilisateur (avec option d'affichage/masquage)
- **Nouveau mot de passe** : Champ de mot de passe pour le nouveau mot de passe (avec option d'affichage/masquage)
- **Confirmation du mot de passe** : Champ de mot de passe pour confirmer le nouveau mot de passe (avec option d'affichage/masquage)

### Fonctionnalités spéciales
- **Triple option d'affichage/masquage** : Boutons pour afficher/masquer chaque champ de mot de passe individuellement
- **Validation de correspondance** : Vérification que le nouveau mot de passe et sa confirmation sont identiques
- **Lien de déconnexion** : Bouton permettant à l'utilisateur de se connecter à nouveau s'il le souhaite

### Validation et sécurité
- **Protection CSRF** : Jeton CSRF intégré
- **Vérification du mot de passe actuel** : Confirmation que le mot de passe actuel saisi est correct
- **Validation de la correspondance** : Vérification que le nouveau mot de passe et sa confirmation sont identiques
- **Messages d'erreur spécifiques** : Pour chaque type d'erreur possible (mot de passe incorrect, confirmation non conforme, etc.)