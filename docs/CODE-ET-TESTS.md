# Code et tests

Deux sortes de règles ici : celles constatées dans les rapports de Duveo, et de bonnes pratiques courantes. Le style exact (nommage, dossiers, outils) se relève dans le code : voir la partie 8.

## 1. Organisation

- Un contrôleur lit la demande, appelle un service, rend la réponse. Aucun calcul dedans.
- Un service fait une chose, et porte un nom qui la décrit.
- Une règle métier n'existe **qu'à un seul endroit**. Le site, l'API et les tâches l'appellent.
- Le gabarit affiche. Il ne calcule pas et n'interroge pas la base.
- Classes courtes, `final` par défaut, propriétés `readonly` quand c'est possible, types partout, `declare(strict_types=1)`.
- Liste fermée de valeurs : une énumération, pas des textes éparpillés.
- Un commentaire explique **pourquoi**, pas ce que fait la ligne.
- Pas de code « au cas où ». Pas de code mort.

## 2. Langue

- Choisir au premier jour, l'écrire dans `CLAUDE.md`, ne jamais mélanger.
- Nouveau projet : code en anglais, textes affichés en français.
- Projet existant : garder sa langue. Tout traduire coûte cher et n'apporte rien aux utilisateurs.

## 3. Données

- **Argent en centimes, nombre entier.** Jamais de nombre à virgule flottante.
- Dates sans heure au format `AAAA-MM-JJ`, instants avec fuseau. Le jour se calcule dans le fuseau de l'utilisateur.
- Identifiants UUID : ils ne se devinent pas et ne disent pas combien il y a de clients.
- La base refuse l'impossible : clés étrangères, unicité, `NOT NULL`, contrôles de valeur.
- Une opération en plusieurs écritures : une transaction.
- Une action relancée deux fois ne compte pas double (import, paiement, courriel).
- Pas de moyenne sur une période sans données : compter seulement les mois couverts, et dire combien.

## 4. Migrations

- Une migration installée n'est **jamais** modifiée. On en écrit une nouvelle.
- Chacune sait revenir en arrière, ou dit clairement pourquoi c'est impossible.
- Essai : aller, retour, aller, sur une base remplie.
- Suppression d'une colonne en deux versions : arrêter de s'en servir, puis l'enlever.
- Toute transformation de données relit et compare avant d'effacer.
- Les droits et les règles de séparation font partie de la migration.

## 5. API

- Version dans l'adresse (`/api/v1`). Une rupture ouvre `v2`.
- Mêmes règles, mêmes limites et mêmes droits que le site. Aucun raccourci pour le mobile.
- Champs en `snake_case`, erreurs avec un code stable et un message lisible.
- Listes toujours bornées.
- Documentation OpenAPI produite depuis le code, avec un guide et des exemples fictifs vérifiés.
- Un geste sensible n'est jamais un `GET`.

## 6. Tests

| Sorte | Prouve |
|---|---|
| Unitaire | une règle, ses cas limites |
| Fonctionnel | une page ou une route, droits compris |
| Séparation | un client ne voit jamais l'autre |
| Navigateur | l'écran marche, sans erreur dans la console |
| Installation | la version s'installe et revient en arrière sur un serveur jetable |
| Vitesse | le seuil fixé est tenu |

- Une correction commence par un test qui échoue.
- Un calcul d'argent : zéro centime d'écart avec un second calcul écrit à part.
- Un test instable se répare. On ne le relance pas jusqu'à ce qu'il passe.
- Dates et hasard fixés dans les tests.
- Ne jamais baisser une exigence pour faire passer un test.
- Si `make qa` a échoué avant de réussir, le rapport le dit.

`make qa` doit lancer : mise en forme, analyse statique, tests, contrôle de la base, failles connues, secrets, gabarits, accessibilité.

## 7. Vitesse et travail en arrière-plan

- Fixer un seuil et le mesurer. Exemple : page publique en moins de 2,5 s sur un téléphone lent.
- Attention aux requêtes en boucle : compter les requêtes par page.
- Index sur les colonnes de recherche, `client_id` en tête.
- Travail long : dans une file, avec reprises limitées et échecs visibles.
- Essayer avec beaucoup de données : dix fois plus que l'utilisateur moyen.

## 8. Relever le vrai style d'un projet

À donner à Claude Code dans le projet :

```
Sans rien modifier d'autre, écris docs/STYLE.md en lisant le code, les réglages et CLAUDE.md. Décris ce qui est réellement appliqué : dossiers et rôle de chacun, nommage, langue, règles des outils (mise en forme, analyse statique et niveau), contrôleurs, services, entités, formulaires, gabarits, CSS, JavaScript, erreurs, transactions, tests, commandes make. Pour chaque règle : un exemple court et le fichier où le voir. Signale les endroits où le code ne suit pas sa propre règle. N'invente aucune règle. Aucun secret. Commite, puis arrête-toi.
Tu ne fusionnes, ne pousses ni ne déploies jamais.
```
