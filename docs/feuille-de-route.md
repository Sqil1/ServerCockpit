# Feuille de route

## Vers la version 1.0.0 : monitoring du serveur

| Lot | Branche | Ce que l'utilisateur ou le développeur peut faire à la fin |
|---|---|---|
| 0 | `feature/socle` | Installer le projet depuis un clone neuf et lancer tous les contrôles en une commande |
| 1 | `feature/comptes-et-droits` | Gérer les comptes, chacun n'accédant qu'à ce qui lui est permis |
| 2 | `feature/journal-fiable` | Se fier au journal d'audit |
| 3 | `feature/ecrans-monitoring` | Suivre le serveur en direct, sur ordinateur et téléphone |
| 4 | `feature/connexion-renforcee` | Se connecter avec une protection plus solide contre les essais de mots de passe |
| 5 | `feature/sites-et-services` | Suivre ses sites et les services du serveur, en lecture seule |
| 6 | `feature/symfony-7-4` | Rien ne change à l'écran : passage à la version longue durée suivante |
| 7 | `feature/mise-en-ligne` | Installer derrière le VPN, sauvegarder, surveiller, revenir en arrière |

L'ordre compte : le lot 1 a besoin des tests du lot 0, et rien n'est mis en ligne avant la fin des lots 1 à 6.

Pas de second code : l'application n'est accessible que par un VPN (décision D18).

## Ensuite

- **2.0.0** : actions sur les services (démarrer, arrêter, redémarrer), d'après une liste fermée.
- **3.0.0** : serveurs de jeu (Minecraft, Palworld, Valheim).

Les parties communes (comptes, journal, composants) ne deviennent des bundles qu'après la 1.0.0.
