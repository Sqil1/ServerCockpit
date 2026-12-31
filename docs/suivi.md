# Suivi

## État

- Lot 0 terminé sur `feature/socle`, pas encore fusionné.
- Aucune étiquette de version.

## Prochaine action exacte

Lot 1, sur `feature/comptes-et-droits`, depuis `feature/socle`.

## Décisions

« Prise » : choix prudent fait pendant un lot, à relire. « Proposée » : choix prudent, à confirmer ou à changer avant le lot indiqué.

| N° | Décision | Raison | État | Lot |
|---|---|---|---|---|
| D1 | Claude Code écrit le code ; chaque rapport a une partie « À comprendre » | Avancer sans perdre l'apprentissage | Validée | 0 |
| D2 | MySQL ou MariaDB, pas PostgreSQL | La migration existante est écrite pour MySQL | Validée | 0 |
| D3 | `ROLE_USER` consulte le monitoring ; comptes et journal réservés à `ROLE_ADMIN` | La page montre déjà ces chiffres à tout compte connecté | Validée | 1 |
| D4 | Un compte se désactive, il ne se supprime pas | Le journal doit garder son auteur | Validée | 1 |
| D5 | Trop d'essais : on ralentit, on ne verrouille plus automatiquement ; le verrou reste un geste d'administrateur | Sinon, un inconnu peut bloquer le seul administrateur | Validée | 1 |
| D6 | Journal gardé 6 mois, visites de pages 30 jours | Limiter la taille et les données personnelles | Validée | 2 |
| D8 | Développement dans WSL, avec des conteneurs propres au projet ; plus de WAMP | Même système que la cible, rien à installer sur le poste | Validée | 0 |
| D9 | webpack reste en 5.111 | Encore 5 ne copie pas les images avec les versions suivantes | Prise | 0 |
| D10 | Rattacher `main` à la première mise en ligne | Rien n'est en ligne | Validée | 6 |
| D7 | Symfony 7.4 avant la mise en ligne | 6.4 ne reçoit plus que des correctifs de sécurité, jusqu'en novembre 2027 | Proposée | 5 |

## Historique

- 31 décembre 2026 : lecture du dépôt, essai local avec des comptes fictifs, préparation des lots.
- 31 décembre 2026, lot 0 : installation par conteneurs, migrations depuis une base vide, `composer qa`, bibliothèques à jour. Prouvé depuis un clone neuf.
