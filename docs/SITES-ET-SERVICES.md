# Sites et services

## Sites

Un administrateur ajoute un site par la page « Sites ». Tous les comptes voient les résultats.

| Règle | Valeur |
|---|---|
| Contrôle | toutes les cinq minutes, un seul passage à la fois |
| Adresses acceptées | http et https, ports 80 et 443, sans identifiant, sans « ? » ni « # » |
| Adresses refusées | privées, locales et réservées, à chaque contrôle et à chaque redirection |
| Limites | 10 secondes en tout, 3 redirections, 512 Ko lus, 20 sites actifs |
| Lent | plus de 2 secondes |
| Hors ligne | deux échecs de suite |
| Contrôle trop ancien | plus de 15 minutes |
| Alerte de certificat | 14 jours avant la fin |
| Résultats gardés | 30 jours |

**Disponibilité** = temps en ligne ÷ temps contrôlé. Un contrôle compte jusqu'au suivant, dix minutes au plus. Le reste est « sans contrôle » : ni en ligne, ni hors ligne.

### Protection du réseau interne

`SiteAddressGuard` relit toutes les adresses IP du nom de domaine avant chaque connexion. Une seule adresse privée suffit à refuser. La connexion se fait ensuite à l'adresse vérifiée, sans redemander au DNS. Un VPN emploie d'ordinaire des adresses privées, donc déjà refusées. S'il emploie des adresses d'apparence publique, les ajouter dans `APP_SITES_REFUSED_NETWORKS`, dans `.env.local` seulement.

Un service interne se suit par la page « Services et conteneurs ».

### Commandes

| Commande | Rôle | Quand |
|---|---|---|
| `php bin/console app:sites:check` | Contrôle tous les sites | toutes les cinq minutes |
| `php bin/console app:sites:purge` | Efface les résultats de plus de 30 jours. `--dry-run` pour compter | chaque nuit |

## Services et conteneurs

L'application ne parle ni à Docker, ni à Incus, ni à systemd. Sur le serveur, `server/service-status.sh` écrit un fichier JSON chaque minute. L'application le lit.

```json
{"version":3,"writtenAt":1800000000,
 "systemd":[{"name":"nginx.service","state":"running","startedAt":1799990000,"restarts":0,"shortName":"Site web"}],
 "docker":[{"name":"exemple-web","state":"failed","startedAt":null,"restarts":4,"shortName":null}],
 "incus":[{"name":"exemple-application","state":"running","startedAt":1799990000,"restarts":null,"shortName":null}]}
```

Le nom court vient de la liste du serveur, après le nom exact : `systemd postgresql@17-main.service Base`. 24 lettres, chiffres, espaces ou tirets au plus, accents compris. Tout autre caractère fait refuser la liste entière, avec le numéro de la ligne : rien n'est écrit. Ce nom s'affiche sur la machine, dans les problèmes et dans « Services », où le nom exact reste visible. Sans nom court, le nom exact s'affiche partout.

États : `running`, `starting`, `degraded`, `stopped`, `failed`, `missing`, `unknown`.

`missing` veut dire que Docker, Incus ou systemd a répondu clairement que ce nom n'existe pas. Une réponse incomprise, ou un outil qui ne répond pas, donne `unknown`. Le script n'utilise pas les réglages Docker de root : il interroge le Docker local par défaut.

Docker et Incus ne sont appelés que si la liste les nomme. Pour Incus, le script demande seulement l'état (`incus query local:/1.0/instances/NOM/state`), jamais les réglages ni les variables du conteneur, dans le projet « default ». Il donne à Incus un dossier de réglages vide, effacé à la fin : celui de root n'est ni lu ni modifié. Incus ne compte pas les redémarrages.

Fichier absent, abîmé, avec un champ imprévu, ou vieux de plus de trois minutes : « État inconnu ».

## Installation sur le serveur

`server/installer.sh` met tout en place : voir `docs/INSTALLATION.md`. Ensuite :

1. Écrire les vrais noms dans `/etc/servercockpit/services.list`. Ce fichier reste sur le serveur, et une mise à jour ne le change pas.
2. Attendre une minute, ou lancer `sudo systemctl start servercockpit-status.service`.
3. Vérifier : `cat /var/lib/servercockpit/services.json`.

Le script a besoin de root, car lire l'état des conteneurs demande l'accès à Docker ou à Incus. C'est pourquoi il est court, ne reçoit rien de l'application, et n'utilise que `systemctl show`, `docker inspect` et `incus query`.

**Retirer** : `systemctl disable --now servercockpit-status.timer`. La page affiche « État inconnu » après trois minutes.

## Essayer sur un poste de développement

Dans WSL, hors du conteneur, avec une liste à vous :

```
mkdir -p var/services
sh server/service-status.sh ma-liste.list var/services/services.json
```

Et dans `.env.local` : `APP_SERVICES_FILE=/app/var/services/services.json`.
