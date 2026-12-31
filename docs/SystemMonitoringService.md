# Mesures du serveur

## Vue d'ensemble

- `SystemMonitoringService` lit les mesures dans `/proc` et sur le disque.
- `MonitoringSnapshot` les rassemble pour l'écran. Une mesure illisible n'empêche pas les autres.
- `DashboardController` affiche la page et répond à `assets/dashboard.js`, qui la met à jour.

## Mesures

| Méthode | Source | Compare deux lectures |
|---|---|---|
| `getCpuUsage()` | `stat` | Oui |
| `getNetworkStats()` | `net/dev`, réglable | Oui |
| `getMemoryUsage()` | `meminfo` | Non |
| `getDiskUsage()` | dossier réglable | Non |
| `getLoadAverage()` | `loadavg`, `cpuinfo` | Non |
| `getSystemInfo()` | `uptime`, `cpuinfo`, `os-release` | Non |

## Comparer deux lectures

`stat` et `net/dev` donnent des compteurs qui augmentent depuis le démarrage. Un pourcentage ou un débit demande deux lectures. La précédente est gardée dans le cache de Symfony (`cache.app`) :

1. pas de lecture précédente, ou plus de 60 secondes : le service enregistre et renvoie `null` ;
2. moins de 2 secondes : il renvoie le dernier résultat ;
3. sinon : il calcule l'écart avec le temps réellement écoulé.

Un compteur qui recule (redémarrage) donne `null`, jamais un chiffre faux. Un cache abîmé est ignoré.

Processeur occupé = 100 × (écart total − écart libre) ÷ écart total. Libre = `idle` + `iowait`. `guest` et `guest_nice` ne sont pas ajoutés : ils sont déjà dans `user` et `nice`.

## Réponse de l'API

`GET /dashboard/api/system-stats` :

```json
{"blocks": {
  "cpu": {"status": "waiting", "data": null},
  "memory": {"status": "ok", "data": {"percentage": 50, "formatted": {"used": "8,00 Go"}}},
  "disk": {"status": "unavailable", "data": null}
}}
```

| État | Sens | À l'écran |
|---|---|---|
| `ok` | Mesure lue | Les valeurs |
| `waiting` | Il manque une seconde lecture | « Première mesure en cours... » |
| `unavailable` | Lecture impossible | « Mesure indisponible » |

La raison d'une erreur va au journal technique, une fois toutes les cinq minutes au plus par mesure. Elle ne va jamais à l'écran.

## Réglages

| Variable | Défaut | Rôle |
|---|---|---|
| `PROC_PATH` | `/proc` | Dossier des mesures |
| `APP_OS_RELEASE_PATH` | `/etc/os-release` | Nom du système |
| `APP_NETWORK_FILE` | `net/dev` | Fichier du réseau, à partir de `PROC_PATH` |
| `APP_DISK_PATH` | `/` | Dossier dont on mesure le disque |

Dans un conteneur, `net/dev` montre le réseau du conteneur. Si le `/proc` de l'hôte est monté en lecture seule, `1/net/dev` montre celui de l'hôte.

Les tests utilisent `tests/fixtures/proc` et `tests/fixtures/os-release` (voir `.env.test`).
