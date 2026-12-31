# Serveur et installation

Modèle utilisé pour Duveo, sans adresse ni nom réels.

## 1. Le serveur

- [ ] Connexion SSH par clé seulement, compte root refusé, `fail2ban` actif.
- [ ] Mises à jour de sécurité automatiques.
- [ ] Seuls SSH et le web sont ouverts sur Internet. La base ne l'est jamais.
- [ ] Ports relevés avec `ss -tln` : chaque port ouvert a une raison écrite.
- [ ] Disques en miroir, place surveillée.
- [ ] Une fois par mois : `ls /var/run/reboot-required`. Un noyau mis à jour ne sert qu'après un redémarrage.

**Avant un redémarrage :** services activés au démarrage, `nginx -t` correct, sauvegarde du jour faite, console de l'hébergeur accessible. Après : noyau, services, sites.

## 2. Plusieurs applications sur un serveur

- Une application par conteneur, avec sa base, ses réglages et ses limites de mémoire et de processeur.
- Conteneur non privilégié, joignable seulement par le serveur web de l'hôte.
- Installer l'une ne touche jamais à l'autre. Un contrôle le vérifie avant et après.

## 3. Droits sur les fichiers

| Élément | Droit de l'application |
|---|---|
| Code de la version | lire seulement |
| Journaux et fichiers déposés | écrire, seul endroit permis |
| Réglages du propriétaire, de la purge, de la sauvegarde | aucun |

- Rien de ce que root lance ne peut être modifié par l'application.
- Les scripts d'installation viennent de l'archive vérifiée, jamais de `/tmp`.

## 4. Réglages

- Dans un fichier hors du dépôt, avec une liste complète des variables et leur rôle, sans les valeurs.
- Une commande vérifie en lecture seule : variables, droits, base, courriel, clés, sauvegarde, tâches en attente. Elle n'affiche jamais une valeur.
- Une valeur inconnue choisit l'option la plus fermée.
- Une fonction risquée a un interrupteur, éteint par défaut.
- Rien de réservé au développement ne peut être allumé en production.

## 5. Installer une version

Une seule commande, dans cet ordre :

1. vérifier l'empreinte de l'archive ;
2. faire un instantané et une sauvegarde ;
3. préparer la version dans un nouveau dossier ;
4. contrôler, puis lancer les migrations ;
5. basculer d'un coup ;
6. vérifier le site, le worker et les tâches ;
7. revenir seule à l'ancienne version si un contrôle échoue ;
8. afficher un résumé court.

Le nom de l'archive contient la date et le numéro du commit. Chaque version a son étiquette Git.

**Retour en arrière :** la restauration d'un instantané perd ce qui a été écrit depuis. Quand une migration ne permet pas de revenir simplement, un script de retour est écrit **et essayé** avant l'installation.

## 6. Sauvegardes

- [ ] Chaque jour, et avant chaque installation.
- [ ] Chiffrées sur le serveur avec une clé publique (`age`). La clé privée est ailleurs.
- [ ] Copiées dans un autre centre de données, taille comparée après l'envoi.
- [ ] Les clés de l'application ne sont pas dedans.
- [ ] Alerte si la dernière sauvegarde réussie a plus de 26 heures.
- [ ] Durée limitée et annoncée aux utilisateurs.
- [ ] Idéalement : le serveur peut ajouter des sauvegardes, pas les effacer.
- [ ] Essai de restauration sur une machine jetable, chaque trimestre et avant une version qui transforme des données d'utilisateurs.

Un instantané sur le même serveur protège d'une fausse manœuvre, pas d'une panne du serveur.

## 7. Surveillance

- Sonde extérieure toutes les 5 minutes sur la page de connexion.
- Veille sur le serveur : conteneur, site, disque.
- Courriel si un service échoue, avec la commande à lancer, sans donnée personnelle.
- Chaque alerte est essayée une fois pour de vrai.

## 8. Courriels

- SPF, DKIM et DMARC en place.
- Une boîte d'envoi séparée, et les réponses dirigées vers une adresse lue.
- Plafond par jour, avec une part réservée aux codes de connexion.
- Aucune donnée sensible dans le texte.

## 9. Avant d'ouvrir

- [ ] Restauration réussie.
- [ ] Revue de sécurité faite, problèmes graves corrigés.
- [ ] Mentions légales, conditions, confidentialité relues.
- [ ] Inscriptions sur invitation au début.
- [ ] Moteurs de recherche éteints jusqu'à ce que tout soit prêt.
