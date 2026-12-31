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
| Poste de développement | WSL. PHP, Node et MariaDB dans des conteneurs propres au projet, ouverts sur 127.0.0.1 seulement. |
| PostgreSQL | MySQL ou MariaDB : la migration existante et le serveur l'utilisent déjà. Développement et tests sur MariaDB 10.11. |
| Clair et sombre | L'interface n'a qu'un thème. Contrôle à 360 et 1280 pixels. |
| Second code obligatoire | Application d'authentification et codes de secours, avant la mise en ligne (lot 4). Pas de courriel. |
| Export et suppression par la personne | Désactivation par un administrateur, et durée de conservation du journal. |
| Rapports et captures | Dans `docs/prive/`, car le dépôt est public. |

## Ajouté

- **Lire `/proc` depuis un conteneur** : le réseau et le disque vus depuis un conteneur sont ceux du conteneur, pas ceux de l'hôte. Le `/proc` de l'hôte se monte en lecture seule. Le réseau de l'hôte se lit alors dans `1/net/dev`, car `net` renvoie vers le processus qui lit. Le chemin du disque doit être réglable.
- **Socket Docker** : y donner accès revient à donner les droits root sur le serveur. Pour la v4, prévoir un intermédiaire qui n'autorise que la lecture, puis une liste fermée d'actions.
- **Module « Sites Web »** : une adresse saisie que le serveur va interroger permet de viser le réseau interne. Refuser les adresses privées, limiter le temps et les redirections.
