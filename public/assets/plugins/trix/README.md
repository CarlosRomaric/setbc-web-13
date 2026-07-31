# Trix — éditeur de texte enrichi

Fichiers **déposés à la main**, volontairement : le projet n'installe pas cette
bibliothèque par npm, elle est versionnée telle quelle dans le dépôt.

| | |
|---|---|
| Version | **2.1.19** |
| Auteur | 37signals, LLC (les créateurs de Basecamp) |
| Licence | MIT |
| Source | https://unpkg.com/trix@2.1.19/dist/ |

## Les deux fichiers

- `trix.umd.min.js` (207 813 octets) — la version « UMD », celle qui s'utilise
  avec une simple balise `<script>`, sans chaîne de compilation. Elle déclare
  l'élément HTML `<trix-editor>`.
- `trix.css` (19 638 octets) — l'habillage de la barre d'outils et de la zone de
  saisie.

Les tailles ci-dessus sont celles publiées par le registre npm : elles permettent
de vérifier qu'un fichier n'a pas été tronqué ou remplacé.

## Où c'est utilisé

Uniquement dans le formulaire d'une question du guide interactif
(`resources/views/livewire/guide/create-guide-question.blade.php`).

## Pour mettre à jour

Il n'y a pas de commande : on retélécharge les deux fichiers depuis l'URL
ci-dessus en changeant le numéro de version, et on met ce README à jour.

⚠️ Avant toute montée de version, relire `App\Support\GuideHtml` : c'est lui qui
décide des balises autorisées à l'enregistrement. Si une nouvelle version de Trix
produit une balise que la liste blanche ne connaît pas, la mise en forme
correspondante sera silencieusement retirée.
