# ServerCockpit

## Le projet

- Nom : ServerCockpit
- But : surveiller un serveur Linux personnel depuis une page web (processeur, mémoire, disque, réseau, charge), avec comptes et journal d'audit.
- Utilisateurs : le propriétaire du serveur et quelques comptes de confiance. Pas d'inscription publique, pas de clients.
- Technique : Symfony 7.4, PHP 8.2 ou plus, Doctrine, MySQL ou MariaDB, Twig, Webpack Encore, Bootstrap 5, SCSS.
- Développement : WSL, avec PHP, Node et MariaDB dans des conteneurs Docker propres au projet. Le code lit `/proc` par `PROC_PATH`, jamais en dur.
- Cible : un serveur Linux.
- En ligne : pas encore de version étiquetée.

## Règles absolues

1. Tu ne fusionnes, ne pousses ni ne déploies jamais.
2. Tu n'accèdes jamais au serveur en ligne, aux vraies données ni aux vraies clés.
3. Aucun secret dans le code, les journaux, les captures ou les rapports. Si tu en trouves un, dis où il est, sans l'afficher.
4. Données fictives uniquement.
5. Tu ne touches à aucun autre projet ni conteneur.
6. Tu ne supprimes pas de données ni de migration déjà installée.
7. Le dépôt est public. Un défaut de sécurité non corrigé ne se décrit que dans `docs/prive/`, jamais dans un commit, un commentaire ou un autre fichier. `docs/prive/` n'est jamais commité.

## Langue

- Textes affichés, commentaires, rapports et commits : français, mots simples, vouvoiement.
- Classes, méthodes et variables : anglais. Les champs existants `usrCre`, `usrUpd`, `datCre`, `datUpd` gardent leur nom.

## Façon de travailler

- Au début : relis la fin de `docs/suivi.md`, `docs/ADAPTATION.md` et le plan du lot.
- Un lot à la fois, une branche `feature/...` depuis `develop`.
- Pour un nouveau lot sans plan validé : plan d'abord, sans code, puis attends ma validation.
- Si le code contredit le plan, arrête-toi et dis-le.
- Commits petits et réguliers. Travail interrompu : commit « En cours : ... ».
- Fais ce qui est demandé, rien de plus. Un défaut trouvé ailleurs se signale, il ne se corrige pas sans accord.
- Bloqué ou devant un choix risqué : demande. Sinon, prends le choix le plus prudent et note-le.
- Une nouvelle dépendance se justifie dans le rapport. Celles nommées dans un plan validé sont acceptées.

## Contrôles

- Commande complète : `docker compose exec app composer qa`. Elle doit être verte avant de dire « terminé ».
- Une correction : un test qui échoue avant et réussit après.
- Un écran modifié : contrôle dans le navigateur à 360 et 1280 pixels, console sans erreur.
- Une migration : aller, retour, aller, sur une base remplie.
- Une route ajoutée : elle entre dans le test « route × rôle ».
- Une lecture de `/proc` : testée avec des fichiers fictifs dans `tests/fixtures/proc`.

## À lire selon le travail

- Compte, droits, donnée personnelle : `docs/SECURITE.md`.
- Base, calcul, tests : `docs/CODE-ET-TESTS.md`, et `docs/STYLE.md` s'il existe.
- Installation, réglages, sauvegarde : `docs/SERVEUR-ET-INSTALLATION.md`.
- Écran ou texte : `docs/ECRANS-ET-TEXTES.md`.
- Sites et services suivis : `docs/SITES-ET-SERVICES.md`.
- Ce qui change ou ne s'applique pas ici : `docs/ADAPTATION.md`. Il l'emporte sur les autres fichiers.

Ne coche une case de ces fichiers que si un test ou un contrôle le prouve.

## Jamais, même si c'est plus rapide

- Un droit vérifié seulement à l'écran.
- Une route sans test de droits.
- Une commande système construite avec une valeur venue du navigateur.
- Un accès au socket Docker depuis l'application web.
- Un mot de passe, un jeton ou une clé dans le journal d'audit.
- Une limite retirée pour faire passer un test.
- Une migration installée, modifiée après coup.

## Suivi

Dans `docs/suivi.md`, après chaque étape : ce qui est fait, ce qui reste, la prochaine action exacte, et les décisions numérotées avec leur raison.

## Rapport de fin de lot

Court, dans `docs/prive/rapports/lot-N.md`. Captures dans `docs/prive/captures/lot-N/`.

1. Ce qui est fait, et où le voir en clics.
2. Ce qui n'est pas fait ou pas vérifié.
3. Résultat des contrôles, échecs compris.
4. La base change-t-elle ? Des données existantes sont-elles transformées ?
5. Réglages du serveur à modifier.
6. Ce que je dois relire ou décider.
7. **À comprendre** : trois notions Symfony utilisées dans ce lot. Pour chacune : pourquoi ce choix, le fichier et la méthode à lire, une question pour vérifier que j'ai compris. Je développe aussi pour apprendre.

Sépare toujours ce qui est prouvé de ce qui est supposé.
