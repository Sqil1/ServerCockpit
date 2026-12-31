# Méthode de travail pour une application web

Méthode éprouvée sur Duveo. À copier dans `docs/METHODE.md` de chaque projet.

## Les fichiers du dossier

| Fichier | Contenu |
|---|---|
| `METHODE.md` | Organisation, lots, Git, messages à Claude Code |
| `CLAUDE-modele.md` | Règles lues par Claude Code à chaque session |
| `SECURITE.md` | Comptes, séparation des clients, fichiers, chiffrement, données personnelles |
| `CODE-ET-TESTS.md` | Organisation du code, base, API, tests, vitesse |
| `SERVEUR-ET-INSTALLATION.md` | Serveur, conteneur, sauvegardes, mise à jour, surveillance |
| `ECRANS-ET-TEXTES.md` | Textes, téléphone, accessibilité |

Tout n'est pas utile partout. Une petite application sans compte n'a pas besoin du chiffrement ni de la séparation des clients.

## Qui fait quoi

| Rôle | Fait | Ne fait jamais |
|---|---|---|
| **Moi** | Je décide, je fusionne, je pousse, j'installe | Coller un secret dans une conversation |
| **Claude (conversation)** | Prépare les messages, relit les rapports et les captures, guide l'installation | Dire « c'est bon » sans avoir vérifié |
| **Claude Code** | Écrit le plan, le code, les tests et le rapport | Fusionner, pousser, déployer |

## Le cycle d'un lot

1. **Besoin** : dire en une phrase ce que l'utilisateur doit pouvoir faire.
2. **Plan** : sans code. Écrans, base, risques, mesures, questions.
3. **Validation** : je réponds aux questions, je corrige le plan.
4. **Code** : une branche par lot, des commits réguliers.
5. **Rapport et captures** : ordinateur et téléphone, clair et sombre.
6. **Relecture** : les défauts se corrigent avant l'installation.
7. **Fusion**, étiquette de version, installation.
8. **Vérification en ligne**, puis `/clear` avant le lot suivant.

Un petit correctif saute le plan. Un changement de base, de droits, de calcul d'argent ou de sécurité ne le saute jamais.

## Git

- `main` : ce qui est en ligne. `develop` : ce qui est prêt. `feature/...` : le travail en cours.
- Une étiquette `vX.Y.Z` par version installée, envoyée sur GitHub.
- Avant une pause : tout commiter, puis envoyer la branche.

Fusion d'un lot :
```
git status --short && git switch develop && git pull --ff-only && git merge --no-ff --no-edit feature/NOM && git push origin develop
```

Préparation d'une version :
```
git switch main && git pull --ff-only && git merge --no-ff --no-edit develop && git push origin main && git tag vX.Y.Z && git push origin vX.Y.Z
```

## Écrire un bon message à Claude Code

1. **L'état actuel** : ce qui est en ligne et depuis quand.
2. **Quoi relire** : `CLAUDE.md`, la fin de `docs/suivi.md`, le plan.
3. **La branche et la version.**
4. **Les demandes**, numérotées et vérifiables.
5. **Ce qu'il ne faut pas faire.**
6. **Les contrôles** à lancer.
7. **Où mettre** le rapport et les captures.
8. **La fin** : « Commite, puis arrête-toi. Tu ne fusionnes, ne pousses ni ne déploies jamais. »

## Tests et mesures

- Chaque correction a un test qui échoue avant et réussit après.
- Un calcul important est vérifié par un second calcul, écrit séparément.
- Pour une fonction qui « devine » : fixer l'objectif et les exemples avant de mesurer, mesurer une seule fois, ne jamais baisser l'objectif après coup.
- Une fonction qui se trompe trop souvent est retirée.
- Données fictives partout : tests, captures, rapports.

## Sécurité, code et serveur

Voir les fichiers dédiés. Trois règles à retenir par cœur :

1. Aucun secret dans le dépôt, les journaux, les captures ou une conversation.
2. La séparation entre clients est imposée par la base et prouvée par un test.
3. Une sauvegarde qu'on n'a jamais restaurée n'est pas une sauvegarde.

## Économiser le quota

- `/clear` entre deux lots. `claude --continue` seulement pour un travail interrompu.
- Tout ce qui doit durer va dans `docs/suivi.md`, pas dans la conversation.
- Garder une réserve pour réparer une panne.

## Leçons apprises

- Les captures montrent des erreurs que les tests ne voient pas.
- Une liste vide ne prouve rien : vérifier qu'il y avait quelque chose à trouver.
- Une copie n'est valable que si sa taille est identique à l'original.
- Les vraies données révèlent en une heure ce que les exemples cachent.
- Quelques vrais utilisateurs valent mieux que dix fonctions de plus.
