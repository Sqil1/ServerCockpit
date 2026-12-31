# Suivi

## État

- Lots 0 à 3 relus et fusionnés dans `develop`.
- Lot 4 terminé, sur `feature/connexion-renforcee`, pas encore fusionné.
- Aucune étiquette de version.

## Prochaine action exacte

Lot 5, sur `feature/sites-et-services`, depuis `feature/connexion-renforcee`.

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
| D9 | webpack reste en 5.111 | Encore 5 ne copie pas les images avec les versions suivantes | Validée | 0 |
| D10 | Rattacher `main` à la première mise en ligne | Rien n'est en ligne | Validée | 7 |
| D11 | Dix essais par compte et adresse IP, puis un par minute ; cinquante par adresse IP, puis cinq par minute | Valeurs de départ de `docs/SECURITE.md` | Validée | 1 |
| D12 | Un changement de rôle annule aussi « Se souvenir de moi » | Plus prudent : la personne se reconnecte avec ses nouveaux droits | Validée | 1 |
| D13 | Le journal s'écrit en SQL direct dans la transaction de Doctrine | Une ligne n'existe que si le changement existe | Validée | 2 |
| D14 | La purge laisse une ligne au journal quand elle efface | Expliquer l'absence des anciennes lignes | Validée | 2 |
| D15 | Un compteur du serveur qui recule affiche « Première mesure en cours », pas zéro | Un chiffre faux est pire qu'une attente | Validée | 3 |
| D16 | Une mesure en erreur est notée au journal technique une fois toutes les cinq minutes | La page se met à jour toutes les cinq secondes | Validée | 3 |
| D17 | Sous 1100 pixels, chaque ligne de tableau devient une fiche | Lisible sans zoom sur téléphone | Validée | 3 |
| D18 | L'application n'est accessible que par un VPN, jamais depuis Internet. Pas de second code. À revoir si elle s'ouvre à Internet | L'accès demande déjà le VPN et un mot de passe | Validée | 4 |
| D19 | Un refus de connexion dure au moins une seconde | Une ancienne empreinte se calcule moins vite qu'une nouvelle : sans durée commune, la réponse renseignerait sur le compte | Prise | 4 |
| D20 | Une empreinte refaite a sa propre ligne au journal, « mot de passe inchangé » | « Mot de passe modifié » serait faux | Prise | 4 |
| D7 | Symfony 7.4 avant la mise en ligne | 6.4 ne reçoit plus que des correctifs de sécurité, jusqu'en novembre 2027 | Proposée | 6 |

## Historique

- 31 décembre 2026 : lecture du dépôt, essai local avec des comptes fictifs, préparation des lots.
- 31 décembre 2026, lot 0 : installation par conteneurs, migrations depuis une base vide, `composer qa`, bibliothèques à jour. Prouvé depuis un clone neuf.
- 31 décembre 2026, lot 1 : droits, état des comptes, règles des mots de passe, limite d'essais, test « route × rôle ».
- 31 décembre 2026, lot 2 : journal écrit avec le changement qu'il décrit, auteurs et dates, purge, index, pagination.
- 31 décembre 2026, lot 3 : mesures testées avec des fichiers fictifs, mise à jour toutes les 5 secondes, menu, téléphone, textes en français, icônes servies par l'application.
- 31 décembre 2026, lot 4 : essais de connexion comptés un par un, durée de réponse commune, argon2id, tableau des comptes et en-tête sur téléphone.
