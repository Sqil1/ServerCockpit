# Sécurité d'une application web

Règles tirées de Duveo : revue de sécurité, chiffrement et mise en ligne réels. Les chiffres sont des **valeurs de départ**, à adapter à chaque application.

Comment s'en servir : cocher ce qui est fait **et prouvé par un test**. Ce qui ne s'applique pas est noté « sans objet », avec la raison.

## 1. Connexion et comptes

- [x] Mots de passe hachés avec argon2id, 12 caractères au moins.
- [ ] Second code obligatoire : application ou courriel, avec 10 codes de secours à usage unique.
- [x] Essais de mot de passe comptés **par adresse IP et par compte**. Exemple : dix essais, puis un par minute.
- [ ] Un tiers qui se trompe exprès ne bloque pas le titulaire : ralentir plutôt que bloquer, et garder un compteur à part pour un appareil déjà connu.
- [ ] IPv6 compté par /64, sinon une seule personne dispose d'adresses presque infinies.
- [ ] Compteur commun au site et à l'API. Sinon, l'attaquant passe par l'autre porte.
- [ ] Second code limité aussi. Exemple : 5 essais par compte et par quart d'heure.
- [x] Même message **et même durée de réponse**, que l'adresse existe ou non.
- [ ] À l'inscription, le mot de passe se choisit **après** l'ouverture du lien reçu. Sinon, quelqu'un peut préparer le compte d'un autre.
- [ ] Mot de passe oublié : un tiers ne peut ni épuiser la limite du titulaire, ni annuler son lien.
- [ ] Liens et codes : au hasard, à usage unique, à durée courte, gardés sous forme d'empreinte.
- [ ] Changer le mot de passe déconnecte les autres appareils et annule les liens en cours.
- [ ] Code redemandé avant d'exporter les données, de supprimer le compte ou de changer la sécurité.
- [ ] Courriel au titulaire pour un nouvel appareil, un export, un changement de sécurité.

## 2. Séparation entre clients

C'est la règle la plus importante d'une application partagée.

- [ ] Chaque table de données porte l'identifiant du client (`client_id`).
- [ ] La base elle-même impose la séparation (Row Level Security de PostgreSQL), pas seulement le code.
- [ ] Le rôle utilisé par le site **subit** ces règles : ni propriétaire des tables, ni super-utilisateur.
- [ ] Sans client choisi, une requête ne rend rien.
- [ ] Une ressource d'un autre client répond 404, comme si elle n'existait pas.
- [ ] Les tâches en arrière-plan et les commandes choisissent aussi leur client.
- [ ] Un test croisé essaie **toutes** les routes avec les identifiants d'un autre client. Il s'agrandit tout seul quand une route est ajoutée.
- [ ] Même essai dans les formulaires, les filtres et les listes déroulantes, et directement en base.

## 3. Droits

| Rôle de base | Peut | Ne peut pas |
|---|---|---|
| application | lire et écrire, sous la séparation | modifier la structure |
| propriétaire | faire les migrations | être utilisé par le site ou le worker |
| purge | effacer les comptes arrivés à échéance | lire le reste |
| support | lire ce que le client a ouvert, pour une durée | écrire, voir le sensible |
| administration | gérer les comptes | voir les données des clients |

- [ ] Un mot de passe par rôle. Celui du propriétaire n'arrive jamais au site ni au worker.
- [ ] Les droits sont vérifiés côté serveur, à chaque route. Cacher un bouton ne protège rien.
- [ ] Le support n'entre qu'avec l'accord du client, pour une durée limitée, et chaque accès est noté.
- [ ] Quand un administrateur perd son rôle, ses invitations en attente sont annulées.
- [ ] Il reste toujours au moins un administrateur par client.

## 4. Fichiers déposés

- [ ] Taille, nombre de lignes, nombre de colonnes et nombre de fichiers limités **avant** l'analyse. Exemple : 10 Mo, 20 000 lignes, 100 colonnes, 20 fichiers.
- [ ] Limite par heure et place sur le disque plafonnée, par compte.
- [ ] Une seule analyse lourde à la fois par compte. Sur Duveo, huit petits fichiers de 40 Ko bloquaient tout le site.
- [ ] Lecture ligne à ligne, jamais tout en mémoire.
- [ ] Type vérifié sur le contenu, pas sur l'extension.
- [ ] XML : entités externes refusées. PDF : outil séparé, limité en temps et en mémoire. Images : réencodées.
- [ ] Encodages courants acceptés, UTF-16 d'Excel compris. Un fichier illisible donne un message clair, jamais une erreur 500.
- [ ] Fichiers rangés hors du dossier public, nom d'origine jamais utilisé comme chemin, effacement automatique.
- [ ] Exports CSV : neutraliser `=`, `+`, `-`, `@`, tabulation, et leurs formes larges.

## 5. Site et API

- [ ] Requêtes préparées partout, sorties échappées, jeton CSRF sur chaque formulaire.
- [ ] Politique CSP stricte, sans script écrit dans la page.
- [ ] Cookies `Secure`, `HttpOnly`, `SameSite`, préfixe `__Host-`.
- [ ] HTTPS forcé : un jour au début, un an quand tout est stable.
- [ ] En-têtes contre l'affichage dans un cadre, la fuite de l'adresse d'origine et la devinette du type de fichier.
- [ ] Hôtes et relais de confiance déclarés précisément.
- [ ] Aucune redirection vers une adresse fournie par l'utilisateur.
- [ ] API : jeton gardé sous forme d'empreinte, lié à un appareil et à un client, révocable depuis l'écran.
- [ ] Formulaires publics : champ piège, délai minimal, limites. Ne jamais bloquer d'après la langue ou les mots.
- [ ] Limites sur tout ce qui coûte : courriels, exports, recherches, créations, invitations.

## 6. Chiffrement

**D'abord, se demander : si la base est volée sans la clé, que peut-on lire ?** Suivre une personne fictive de table en table. Chiffrer un seul champ ne sert à rien si huit autres donnent la même information.

- [ ] Inventaire de chaque champ : en clair, chiffré, ou empreinte.
- [ ] Chiffrer ce qui identifie : nom, courriel, téléphone, adresse IP, texte libre, nom de fichier.
- [ ] Chaque valeur chiffrée est liée à son client, sa table, sa colonne et sa ligne : copiée ailleurs, elle ne s'ouvre plus.
- [ ] Bibliothèque reconnue (libsodium). Jamais d'algorithme maison.
- [ ] Recherche exacte par empreinte **à clé** (HMAC). Une empreinte simple se devine.
- [ ] Numéro de version dans le format, pour pouvoir changer de clé.
- [ ] Dire honnêtement ce qui reste en clair, et pourquoi. Le site doit pouvoir calculer et trier.

**Chiffrer une base déjà remplie** se fait en deux versions :
1. Écrire en double, clair et chiffré.
2. Relire et comparer **chaque valeur**, puis seulement effacer le clair et réécrire les tables sur le disque.

Un seul écart arrête tout, sans rien effacer. Prévoir le retour en arrière et la durée de vie des anciennes copies.

**Limite à connaître :** les clés sont sur le serveur. Quelqu'un qui prend le contrôle du serveur entier peut tout lire.

## 7. Clés et secrets

- [ ] Aucun secret dans le dépôt, son historique, les journaux, les captures ou une conversation. Un outil le contrôle (gitleaks).
- [ ] Un fichier de réglages par usage, lisible par le strict nécessaire.
- [ ] Chaque clé est copiée à **deux endroits différents**, hors du serveur.
- [ ] La clé qui ouvre les sauvegardes n'est **jamais** sur le serveur.
- [ ] Savoir ce qu'on perd avec chaque clé, et l'écrire.

## 8. Journaux

- [ ] Journal d'audit : qui, quoi, quand. En ajout seulement, chaque ligne liée à la précédente, avec une commande de contrôle.
- [ ] Journal technique : type d'erreur et endroit, jamais une donnée de client. **Liste des messages autorisés**, plutôt qu'une liste de mots à masquer.
- [ ] Jetons masqués dans le journal du serveur web.
- [ ] Durée écrite pour chaque journal, effacement automatique.
- [ ] Une erreur 500 prévient par courriel, sans donnée personnelle, avec une limite par heure.

## 9. Données personnelles

- [ ] Ne demander que le nécessaire. Ne pas garder ce dont on ne se sert plus.
- [ ] Export complet et suppression par la personne elle-même.
- [ ] Suppression : délai pour changer d'avis, puis effacement réel, **sauvegardes comprises**, avec la durée affichée.
- [ ] Page Confidentialité exacte : chaque phrase correspond à une ligne de code ou à un réglage.
- [ ] Registre des traitements, liste des sous-traitants, lieu d'hébergement.
- [ ] Procédure en cas de fuite, répétée une fois : détecter, couper, garder les preuves, évaluer, prévenir. En cas de risque pour les personnes, la CNIL doit être prévenue sous 72 heures.
- [ ] Un moyen de prévenir tous les utilisateurs.

## 10. Bibliothèques

- [ ] Contrôle des failles connues à chaque `make qa` (`composer audit`, `npm audit`).
- [ ] Versions figées, mises à jour régulières, peu de dépendances.
- [ ] Rien chargé depuis un site extérieur sans nécessité.

## 11. La revue avant d'ouvrir

En local, avec des données fictives, **jamais contre le site en ligne**. Sans corriger pendant la revue. Pour chaque problème : gravité, preuve qui se rejoue, conséquence, correction. Séparer le prouvé du supposé.

Refaire la revue après un gros changement de connexion, de droits ou de fichiers. Elle ne remplace pas un test par quelqu'un d'extérieur.
