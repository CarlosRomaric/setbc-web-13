Développe une interface de recherche avec filtre dynamique et multicritère.

FONCTIONNALITÉS :
1. Liste déroulante avec cases à cocher
   - Contient tous les champs de recherche disponibles (ex: "Nom", "Prénom", "Email", "Ville", "Téléphone")
   - Chaque champ a une checkbox pour sélection/désélection
   - Support de sélection multiple

2. Champs de saisie dynamiques
   - Quand une checkbox est cochée, un champ input texte apparaît
   - Le champ input est lié au champ sélectionné
   - Décocher une checkbox supprime le champ input correspondant
   - Les valeurs saisies persistent jusqu'à décoche ou réinitialisation

3. Bouton de recherche
   - Un seul bouton "Rechercher" pour lancer la requête
   - Collecte tous les critères actifs (champs cochés + valeurs)
   - Envoie les données au backend sous format JSON

4. Affichage des résultats
   - Tableau qui s'actualise avec les résultats filtrés
   - Pagination optionnelle pour nombreux résultats
   - Message si aucun résultat trouvé

CONTRAINTES TECHNIQUES :
- HTML/CSS/JavaScript vanilla (pas de framework requis)
- Interface responsive et moderne
- Code modulaire et commenté
- Gestion des erreurs de saisie
- Option de réinitialisation des filtres

STRUCTURE DES DONNÉES :
- Filtres envoyés : { "nom": "valeur", "email": "valeur" }
- Résultats attendus : tableau d'objets avec mêmes champs

EXEMPLE D'USAGE :
1. Utilisateur coche "Nom" → champ "Nom" apparaît
2. Saisit "Dupont" dans le champ Nom
3. Coche "Ville" → champ "Ville" apparaît
4. Saisit "Paris" dans le champ Ville
5. Clique "Rechercher" → tableau affiche les "Dupont" de "Paris"

À PRODUIRE :
- Code HTML complet de l'interface
- CSS pour le style et la mise en page
- JavaScript pour la logique dynamique
- Fonction de simulation de données pour test