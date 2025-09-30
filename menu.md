# Plan Détaillé des Corrections à Effectuer

## 1. Fichier: views/backend/partials/sidebar.blade.php

- [x] Modifier le libellé "Demande création délégué / pisteur" à la ligne 235 pour afficher "Demande de création délégué" si la référence de l'agribusiness commence par "SC", sinon "Demande de création pisteur"
- [x] Modifier le libellé "Historique débit - crédit délégué / pisteur" à la ligne 263 pour afficher "Historique débit - crédit délégué" si la référence de l'agribusiness commence par "SC", sinon "Historique débit - crédit pisteur"
- [ ] Vérifier la structure HTML du menu latéral
- [ ] Corriger les éventuelles erreurs de balisage
- [ ] S'assurer que tous les liens du menu fonctionnent correctement
- [ ] Vérifier la cohérence des classes CSS utilisées
- [ ] S'assurer que le menu est responsive sur différentes tailles d'écran
- [ ] Vérifier que les icônes sont correctement affichées
- [ ] S'assurer que les droits d'accès sont correctement gérés pour chaque élément du menu
- [ ] Optimiser la lisibilité et l'accessibilité du menu
- [ ] Corriger tout problème de hiérarchie dans les éléments du menu
- [ ] Vérifier que le menu s'affiche correctement dans différentes pages du backend

## 2. Composant CreateDelegueSave.php

- [x] Modification pour que l'utilisateur n'ait à saisir que 13 chiffres pour la référence
- [x] Ajout du préfixe AX automatiquement lors de l'enregistrement
- [x] Affichage du préfixe AX fixe dans le champ d'entrée

## 3. Composant CreateAdg.php

- [x] Suppression du champ de saisie du matricule
- [x] Génération automatique de la référence au format "GES-<référence de la coopérative>-<incrément>"
- [x] Affichage de la référence générée dans un champ en lecture seule

## 4. Commits à effectuer

- [ ] git add resources/views/backend/partials/sidebar.blade.php
- [ ] git commit -m "feat: update menu item labels based on user's agribusiness reference"
- [ ] git add app/Http/Livewire/DelegueSave/CreateDelegueSave.php resources/views/livewire/delegue-save/create-delegue-save.blade.php
- [ ] git commit -m "feat: implement AX prefix with 13 digits input for delegate references"
- [ ] git add app/Http/Livewire/Adg/CreateAdg.php resources/views/livewire/adg/create-adg.blade.php
- [ ] git commit -m "feat: auto-generate ADG reference and display it in readonly field"
- [ ] git add menu.md
- [ ] git commit -m "docs: add plan for tracking corrections"
- [ ] git add inscription.md
- [ ] git commit -m "docs: add inscription documentation"
- [ ] git add .
- [ ] git commit -m "chore: apply various minor updates and fixes"

## 5. Autres fichiers à vérifier (à compléter)

- [ ] ...