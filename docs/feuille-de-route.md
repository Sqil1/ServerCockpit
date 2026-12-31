# Feuille de route

## Vers la version 1.0.0 : monitoring du serveur

| Lot | Branche | Ce que l'utilisateur ou le développeur peut faire à la fin |
|---|---|---|
| 0 | `feature/socle` | Installer le projet depuis un clone neuf et lancer tous les contrôles en une commande |
| 1 | `feature/comptes-et-droits` | Gérer les comptes, chacun n'accédant qu'à ce qui lui est permis |
| 2 | `feature/journal-fiable` | Se fier au journal d'audit |
| 3 | `feature/ecrans-monitoring` | Suivre le serveur en direct, sur ordinateur et téléphone |
| 4 | `feature/second-code` | Se connecter avec un second code |
| 5 | `feature/symfony-7-4` | Rien ne change à l'écran : passage à la version longue durée suivante |
| 6 | `feature/mise-en-ligne` | Installer, sauvegarder, surveiller, revenir en arrière |

L'ordre compte : le lot 1 a besoin des tests du lot 0, et rien n'est mis en ligne avant la fin des lots 1 à 5.

## Ensuite

- **2.0.0** : sites web surveillés (adresse, état, temps de réponse).
- **3.0.0** : serveurs de jeu (Minecraft, Palworld, Valheim).
- **4.0.0** : conteneurs Docker, lecture seule d'abord.

Les parties communes (comptes, journal, composants) ne deviennent des bundles qu'après la 1.0.0.
