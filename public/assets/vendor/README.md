# Bibliothèques front hébergées par nos soins

Ces fichiers étaient chargés depuis `cdn.jsdelivr.net`. Ils sont désormais
servis par l'application elle-même.

## Pourquoi

Le **réseau de l'entreprise bloque `cdn.jsdelivr.net`** : la connexion TLS est
coupée, ce que le navigateur signale par `net::ERR_CONNECTION_CLOSED`. Constaté
le 21/09/2026 sur `/inscription` en QA, la page s'affichait en HTML brut — sans
Bootstrap, il ne reste aucune mise en page. En changeant de connexion, tout
redevenait normal ; les autres CDN (`cdnjs.cloudflare.com`, `code.jquery.com`)
passaient.

Deux raisons ont fait préférer le rapatriement à une demande d'ouverture
auprès de la DSI :

1. **`/inscription` est une page publique.** Elle est remplie par des
   coopératives, depuis des connexions quelconques. Ouvrir jsdelivr sur le
   réseau interne n'aurait rien changé pour elles.
2. **Une dépendance à un tiers reste une panne possible.** Ouvrir un domaine
   aujourd'hui n'empêche pas qu'il soit refermé demain, ni que le CDN tombe.

## Provenance, et comment vérifier une mise à jour

Chaque fichier a été téléchargé depuis jsdelivr sans aucune modification.
L'empreinte SHA-384 ci-dessous est celle du fichier tel qu'il est ici ; celle de
Bootstrap a été **confrontée à l'attribut `integrity`** que portait déjà la
balise `<link>` de la vue, et elle correspond au caractère près — le fichier est
donc bien celui que l'application faisait confiance à jsdelivr de servir.

| Fichier | Source | SHA-384 (base64) |
|---|---|---|
| `bootstrap-5.1.3/css/bootstrap.min.css` | `https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css` | `1BmE4kWBq78iYhFldvKuhfTAU6auU8tT94WrHftjDbrCEXSU1oBoqyl2QvZ6jIW3` |
| `select2-4.1.0-rc.0/css/select2.min.css` | `https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css` | `OXVF05DQEe311p6ohU11NwlnX08FzMCsyoXzGOaL+83dKAb3qS17yZJxESl8YrJQ` |
| `select2-4.1.0-rc.0/js/select2.min.js` | `https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js` | `d3UHjPdzJkZuk5H3qKYMLRyWLAQBJbby2yr2Q58hXXtAGF8RSNO9jpLDlKKPv5v3` |
| `sweetalert2-11.7.3/sweetalert2.min.css` | `https://cdn.jsdelivr.net/npm/sweetalert2@11.7.3/dist/sweetalert2.min.css` | `ww0rVASXMoKHk188bKXg4fIZUrd5s80drZJWVP6tgTtu4AskG/wVqDnOEmhjJhvp` |
| `sweetalert2-11.7.3/sweetalert2.all.min.js` | `https://cdn.jsdelivr.net/npm/sweetalert2@11.7.3/dist/sweetalert2.all.min.js` | `/Wx1NuqlgALfa1Do1U6Mer7quEDHOo8REf/0izoIrV8Y3Z/gtEHQc01STCEMM1LZ` |

Pour recalculer une empreinte :

```bash
openssl dgst -sha384 -binary <fichier> | openssl base64 -A
```

`bootstrap.min.css.map` accompagne le CSS : le fichier minifié le réclame par un
commentaire `sourceMappingURL`. Sans lui, la console affiche un 404 dès que les
outils de développement sont ouverts — du bruit inutile sur une page qu'on
ouvrira justement pour diagnostiquer autre chose.

## ⚠️ La version est dans le nom du dossier, et ce n'est pas décoratif

Le projet charge **deux versions de Bootstrap** (5.1.3 ici, 5.3.2 ailleurs) et
**Chart.js par trois URL différentes**, dont une non épinglée
(`/npm/chart.js`, qui suit la dernière version publiée). Ranger chaque
bibliothèque sous sa version permet de les faire cohabiter sans choisir à la
place de personne : unifier ces versions est un chantier à part, avec un risque
de régression visuelle, et non quelque chose à faire en passant.

## ⚠️ Pas d'attribut `integrity` sur les balises locales

Les balises réécrites ne portent plus ni `integrity` ni `crossorigin`. Ces
attributs protègent contre un CDN compromis ; ici le fichier est dans le dépôt,
sous revue de code, et cette menace a disparu. En revanche le piège reste : une
montée de version qui oublierait de mettre à jour l'empreinte ferait échouer le
chargement **en silence**. D'où les empreintes ci-dessus, dans un document qu'on
lit, plutôt que dans un attribut qui casse.

## Ce qui reste servi par un tiers

- **reCAPTCHA** (`www.google.com/recaptcha/api.js`) — impossible à héberger.
  ⚠️ Si le filtrage réseau s'étend un jour à Google, le formulaire d'inscription
  public cesse d'être soumettable, et il n'y a pas de correctif côté code.
- **Google Fonts** (police Nunito) — hébergeable, non traité ici : la page reste
  lisible avec la police de repli.
- **`cdnjs.cloudflare.com`** et **`code.jquery.com`** — non bloqués aujourd'hui,
  mais 31 et 25 vues en dépendent. Même raisonnement que ci-dessus le jour où
  l'un des deux tombe.

## Portée de ce rapatriement

Les **six vues accessibles sans authentification** sont traitées :

| Vue | Route | Fichiers locaux |
|---|---|---|
| `login.blade.php` | `/login` | Bootstrap |
| `forget.blade.php` | mot de passe oublié | Bootstrap |
| `changePassword.blade.php` | changement de mot de passe | Bootstrap |
| `signup-unavailable.blade.php` | `/inscription-indisponible` | Bootstrap |
| `signup-step-1.blade.php` | `/inscription` | les 5 |
| `signup-step-2.blade.php` | `/inscription_` | les 5 |

C'est le bon découpage : ce sont les pages qu'un utilisateur rencontre **avant
d'avoir un compte**, donc depuis n'importe quel réseau. La panne a été constatée
sur `/inscription`, mais `/login` avait exactement le même défaut — même fichier
Bootstrap, même domaine bloqué — et une page de connexion cassée ferme
l'application à tout le monde.

⚠️ **`sign-up.blade.php` n'a pas été traitée**, bien qu'elle charge encore les
cinq fichiers depuis jsdelivr. Ses deux routes sont commentées dans
`routes/web.php`, et la vue appelle elle-même `route('backend.auth.sign-up')` —
un nom qui n'existe plus, donc elle lèverait une exception si on l'affichait.
C'est l'ancêtre des vues en deux étapes : à supprimer, plutôt qu'à maintenir.

**Il reste 32 vues du back-office qui chargent jsdelivr** — 14 URL distinctes,
environ 1,4 Mo au total. Elles sont derrière une authentification, donc utilisées
depuis le réseau de l'entreprise : elles sont cassées elles aussi, mais pour des
utilisateurs internes qui peuvent être prévenus. Le motif est celui-ci ; il reste
à l'appliquer.
