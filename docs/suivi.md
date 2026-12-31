# Suivi

## État

- Lots 0 à 2 terminés, pas encore fusionnés. Chaque branche part de la précédente : `feature/socle`, `feature/comptes-et-droits`, `feature/journal-fiable`.
- Aucune étiquette de version.

## Prochaine action exacte

Lot 3, sur `feature/ecrans-monitoring`, depuis `feature/journal-fiable`.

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
| D11 | Dix essais par compte et adresse IP, puis un par minute ; cinquante par adresse IP, puis cinq par minute | Valeurs de départ de `docs/SECURITE.md` | Prise | 1 |
| D12 | Un changement de rôle annule aussi « Se souvenir de moi » | Plus prudent : la personne se reconnecte avec ses nouveaux droits | Prise | 1 |
| D13 | Le journal s'écrit en SQL direct dans la transaction de Doctrine | Une ligne n'existe que si le changement existe | Prise | 2 |
| D14 | La purge laisse une ligne au journal quand elle efface | Expliquer l'absence des anciennes lignes | Prise | 2 |
| D7 | Symfony 7.4 avant la mise en ligne | 6.4 ne reçoit plus que des correctifs de sécurité, jusqu'en novembre 2027 | Proposée | 5 |

## Historique

- 31 décembre 2026 : lecture du dépôt, essai local avec des comptes fictifs, préparation des lots.
- 31 décembre 2026, lot 0 : installation par conteneurs, migrations depuis une base vide, `composer qa`, bibliothèques à jour. Prouvé depuis un clone neuf.
- 31 décembre 2026, lot 1 : droits, état des comptes, règles des mots de passe, limite d'essais, test « route × rôle ».
- 31 décembre 2026, lot 2 : journal écrit avec le changement qu'il décrit, auteurs et dates, purge, index, pagination.
