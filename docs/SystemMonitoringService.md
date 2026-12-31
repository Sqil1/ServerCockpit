# SystemMonitoringService - Documentation

## Vue d'ensemble

Service Symfony qui lit les métriques système depuis `/proc` (Linux) et fournit des données formatées pour le dashboard.

## Architecture

### Métriques disponibles

| Méthode | Source | Cache | Description |
|---------|--------|-------|-------------|
| `getCpuUsage()` | `/proc/stat` | Oui (2s) | Utilisation CPU globale + par cœur |
| `getMemoryUsage()` | `/proc/meminfo` | Non | Utilisation RAM instantanée |
| `getDiskUsage($path)` | `disk_*_space()` | Non | Utilisation disque pour un chemin |
| `getNetworkStats()` | `/proc/net/dev` | Oui (2s) | Débit par interface |
| `getLoadAverage()` | `/proc/loadavg`, `/proc/cpuinfo` | Non | Charge sur 1, 5 et 15 minutes |
| `getSystemInfo()` | `/proc/uptime`, `/proc/cpuinfo`, `os-release` | Non | Nom, système, noyau, durée de fonctionnement |

### Calcul des écarts (processeur et réseau)

`/proc/stat` et `/proc/net/dev` donnent des compteurs qui ne font qu'augmenter. Le service garde la mesure précédente dans `var/cache/cpu_cache.json` et `var/cache/network_cache.json` :

1. pas de mesure précédente : il enregistre et renvoie un tableau vide ;
2. mesure de moins de 2 secondes : il renvoie le dernier résultat ;
3. sinon : il calcule l'écart, enregistre et renvoie le résultat.

## Utilisation

### Dans un contrôleur
```php
public function dashboard(SystemMonitoringService $monitoring): Response
{
    return $this->render('dashboard/dashboard.html.twig', [
        'cpu' => $monitoring->getCpuUsage(),
        'memory' => $monitoring->getMemoryUsage(),
        'disk' => $monitoring->getDiskUsage('/'),
    ]);
}
```

### Format de retour

**CPU :**
```php
[
    'cpu' => ['percentage' => 45.2],    // Global
    'cpu0' => ['percentage' => 67.0],   // Cœur 0
    'cpu1' => ['percentage' => 34.5],   // Cœur 1
    // ...
]
```

**Mémoire :**
```php
[
    'total' => 16777216,           // en kB
    'available' => 8388608,
    'used' => 8388608,
    'percentage' => 50.0,
    'formatted' => [
        'total' => '16.00 GB',
        'available' => '8.00 GB',
        'used' => '8.00 GB',
    ]
]
```

**Disque :**
```php
[
    'total' => 500107862016,       // en bytes
    'free' => 250053931008,
    'used' => 250053931008,
    'percentage' => 50.0,
    'formatted' => [
        'total' => '465.76 GB',
        'free' => '232.88 GB',
        'used' => '232.88 GB',
    ]
]
```

## Configuration

Deux variables, lues par `config/services.yaml` :

| Variable | Défaut | Rôle |
|---|---|---|
| `PROC_PATH` | `/proc` | Dossier des mesures |
| `APP_OS_RELEASE_PATH` | `/etc/os-release` | Nom du système |

Les tests utilisent `tests/fixtures/proc` et `tests/fixtures/os-release` (voir `.env.test`).

## Gestion d'erreurs

| Erreur | Exception | Raison |
|--------|-----------|--------|
| Fichier `/proc/*` illisible | `RuntimeException` | Permissions, système non-Linux |
| Chemin disque invalide | `RuntimeException` | Dossier inexistant |
| `disk_*_space()` retourne false | `RuntimeException` | Permissions, filesystem spécial |

## Points techniques

### Pourquoi un cache pour le CPU ?

`/proc/stat` contient des **valeurs cumulatives** depuis le boot. Pour calculer l'utilisation actuelle, on doit comparer deux mesures espacées dans le temps.

### Pourquoi pas de cache pour mémoire/disque ?

Ces métriques sont **instantanées**, pas besoin de delta.

### Performance

- **CPU** : 1 lecture `/proc/stat` toutes les 2s minimum
- **Mémoire** : 1 lecture `/proc/meminfo` par appel (~1ms)
- **Disque** : 2 appels système `disk_*_space()` (~5ms)
