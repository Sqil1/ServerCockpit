# Ce que la méthode devient pour ServerCockpit

Ce fichier l'emporte sur les fichiers généraux de `docs/`.

## Sans objet

| Règle | Raison |
|---|---|
| Séparation entre clients, `client_id`, Row Level Security | Un seul propriétaire, aucune donnée de client. Remplacée par le test « route × rôle ». |
| Rôles de base « purge », « support », « administration » | Trop pour cette taille. Deux suffisent : application et propriétaire (migrations). |
| Fichiers déposés, exports CSV | L'application n'en a pas. |
| Argent en centimes | Aucun montant. |
| Chiffrement champ par champ | Peu de données personnelles. Les sauvegardes, elles, sont chiffrées. |
| Inscription, invitation, mot de passe oublié par courriel | Les comptes sont créés par un administrateur. |
| API versionnée, OpenAPI | Une seule route interne, lue par la page. À revoir si un autre programme la lit. |
| Identifiants UUID | Les pages concernées sont réservées aux administrateurs. |

## Adapté

| Règle générale | Ici |
|---|---|
| `make qa` | `docker compose exec app composer qa`. |
| Poste de développement | WSL. PHP, Node et PostgreSQL dans des conteneurs propres au projet, ouverts sur 127.0.0.1 seulement. |
| Base de données | PostgreSQL 17, en développement, en test et en ligne (décision D32). Tri et majuscules par ICU, langue « fr ». |
| Clair et sombre | L'interface n'a qu'un thème. Contrôle à 360 et 1280 pixels. |
| Second code obligatoire | Pas de second code : l'application n'est accessible que par un VPN, jamais depuis Internet. L'accès demande déjà le VPN et un mot de passe. **À revoir si l'application s'ouvre à Internet.** |
| Export et suppression par la personne | Désactivation par un administrateur, et durée de conservation du journal. |
| Rapports et captures | Dans `docs/prive/`, car le dépôt est public. |

## Ajouté

- **Lire `/proc` depuis un conteneur** : le réseau et le disque vus depuis un conteneur sont ceux du conteneur, pas ceux de l'hôte. Le `/proc` de l'hôte se monte en lecture seule. Le réseau de l'hôte se lit alors dans `1/net/dev`, car `net` renvoie vers le processus qui lit. Le chemin du disque doit être réglable.
- **Socket Docker ou Incus** : y donner accès revient à donner les droits root sur le serveur. L'application lit donc un fichier écrit par un script du serveur, qui ne regarde qu'une liste fermée de noms (lot 5).
- **Page « Sites »** : une adresse saisie que le serveur va interroger permet de viser le réseau interne, VPN compris. Refuser les adresses privées à chaque contrôle et à chaque redirection, limiter le temps et la lecture. Un service interne se suit par la page « Services et conteneurs ».
