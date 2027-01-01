# Installer ServerCockpit

Pour un serveur Debian 13 qui fait déjà tourner d'autres applications, avec nginx et PostgreSQL 17.

Les noms et adresses de cette page sont fictifs : remplacez `cockpit.exemple.example`, `192.0.2.10` et `vous` par les vôtres.

| Geste | Où | Commande |
|---|---|---|
| Envoyer une version | votre poste | `bin/deployer-construire` |
| Installer la première fois | serveur | celle affichée par l'envoi |
| Mettre à jour | serveur | `sudo servercockpit-mise-a-jour ~/NOM.tar.gz` |
| Revenir à la version d'avant | serveur | `sudo servercockpit-retour` |
| Régler les copies chez OVH et le courriel | serveur | `sudo servercockpit-reglages` |

Ce qu'il faut savoir :

- ServerCockpit s'ouvre seulement par un VPN, un tunnel privé entre vos appareils et le serveur.
- nginx, PostgreSQL et le PHP des autres applications ne sont jamais redémarrés.
- Rien n'est changé avant votre `oui`. Si un script affiche `ARRÊT`, lisez la phrase, corrigez, puis **relancez la même commande** : ce qui est fait n'est pas refait.

## 1. Préparer, sur votre poste

**La clé des sauvegardes**

```
sudo apt install age
age-keygen -o cle-sauvegardes-servercockpit.txt
```

La ligne `Public key: age1...` sera demandée par le serveur. Rangez le fichier dans votre gestionnaire de mots de passe, jamais sur le serveur. **Sans lui, aucune sauvegarde ne se relit.**

**La clé OVH du domaine**, pour le certificat HTTPS

1. Ouvrez <https://eu.api.ovh.com/createToken/>.
2. Validité : `Unlimited`. Droits, avec votre domaine à la place de `exemple.example` :

   | Méthode | Chemin |
   |---|---|
   | POST | `/domain/zone/exemple.example/record` |
   | POST | `/domain/zone/exemple.example/refresh` |
   | DELETE | `/domain/zone/exemple.example/record/*` |

3. Gardez la page ouverte : ses trois valeurs seront demandées.

## 2. Installer

Sur votre poste, dans le dossier du projet. La première ligne ne se tape qu'une fois :

```
echo 'export SERVERCOCKPIT_SERVEUR=vous@192.0.2.10' >> ~/.bashrc && . ~/.bashrc
bin/deployer-construire
```

La branche `main` est envoyée. Pour une autre : `bin/deployer-construire --ref develop`.

Gardez une seconde fenêtre SSH ouverte sur le serveur, par précaution, puis collez la commande affichée. Elle pose ses questions, contrôle le serveur, montre un résumé et attend `oui` (ou `corriger`). Après l'installation, elle propose de créer votre compte et d'ajouter votre premier appareil. Coupée, elle se relance : vos réponses sont gardées.

Rien ne s'affiche quand vous collez une clé, c'est voulu.

**Votre appareil** : installez l'application WireGuard, puis « Ajouter un tunnel », « Créer ». Copiez sa clé **publique** quand le serveur la demande, puis recopiez dans l'application les réglages affichés. La clé privée reste sur l'appareil.

**L'adresse** : chez OVH, dans la zone DNS du domaine, ajoutez l'entrée **A** affichée à la fin. Son adresse est privée : elle ne sert que dans le VPN.

Activez le tunnel, puis ouvrez `https://cockpit.exemple.example`.

| Si vous voyez | Faites |
|---|---|
| `l'archive ne correspond pas à son empreinte` | Relancez `bin/deployer-construire` |
| `le certificat n'a pas été obtenu` | Refaites la clé OVH, relancez, et tapez `corriger` au résumé |
| `nginx refuse déjà sa configuration` | Le problème existait avant : `sudo nginx -t` dit où |
| `Incus est installé mais ne répond pas` | `systemctl status incus`. Le redémarrer peut couper vos conteneurs |
| WireGuard : « Dernier échange » reste vide | Ouvrez le port UDP 51820 dans le pare-feu de votre hébergeur |
| Le tunnel marche, le nom est introuvable | Attendez une heure. Sinon, ajoutez `DNS = 9.9.9.9` dans la partie `[Interface]` de l'appareil : certaines box refusent les adresses privées |

## 3. Copier les sauvegardes chez OVH

Dans l'espace client OVH : **Public Cloud**, votre projet, puis **Stockage › Object Storage**.

**L'utilisateur, pour ServerCockpit seul**

1. Onglet **Utilisateurs**, **Créer un utilisateur**, nom `servercockpit`, **Créer**.
2. Gardez la page ouverte : la clé secrète n'est affichée qu'une fois.

**L'espace**

1. Onglet **Conteneurs**, **Créer un conteneur d'objets**.
2. Type : **API compatible S3**. Nom : `servercockpit-sauvegardes`. S'il est déjà pris, ajoutez une fin, comme `servercockpit-sauvegardes-7k2`.
3. Région : une **autre** que celle du serveur, par exemple Strasbourg. Notez son code : `sbg`.
4. Utilisateur : `servercockpit`. Puis **Créer**.

**Les droits : cet espace et aucun autre**

1. Sur votre poste, enregistrez ce texte dans `politique.json`, avec le nom exact de votre espace aux deux endroits :

   ```json
   {"Statement":[{"Sid":"ServerCockpit","Effect":"Allow",
     "Action":["s3:ListBucket","s3:GetBucketLocation","s3:GetObject","s3:PutObject","s3:DeleteObject",
               "s3:ListBucketMultipartUploads","s3:ListMultipartUploadParts","s3:AbortMultipartUpload"],
     "Resource":["arn:aws:s3:::servercockpit-sauvegardes","arn:aws:s3:::servercockpit-sauvegardes/*"]}]}
   ```

2. Onglet **Utilisateurs**, bouton `...` de `servercockpit`, **Importer une politique**, choisissez ce fichier, **Importer**.

**Le ménage**, utile si OVH garde les anciennes versions des fichiers

1. Onglet **Conteneurs**, cliquez sur l'espace, onglet **Cycle de vie**, **Créer une règle**. Nom : `menage`.
2. **Appliquer à tous les objets du conteneur**, puis activez :
   - **Supprimer les marqueurs de suppression d'objets expirés** ;
   - **Faire expirer les versions non courantes après un nombre de jours** : `1` jour, `0` version à conserver ;
   - **Interrompre et supprimer les multipart uploads incomplets** : `1` jour.
3. **Créer**.

**Sur le serveur**

```
sudo servercockpit-reglages ovh
```

La clé est essayée avant d'être gardée : écrire, relire, effacer, et ne pouvoir ouvrir aucun autre espace. Une première copie part aussitôt.

## 4. Recevoir un courriel en cas d'échec

```
sudo servercockpit-reglages courriel
```

Donnez le serveur SMTP, le compte et le mot de passe de votre fournisseur. Un essai part aussitôt : vérifiez qu'il arrive, aussi dans les indésirables. Ensuite, un courriel part chaque fois que la sauvegarde de la nuit échoue, sur le serveur ou chez OVH.

## 5. Mettre à jour, revenir

`bin/deployer-construire` sur votre poste, puis la commande affichée, sur le serveur. Une sauvegarde est faite avant. Si la nouvelle version répond mal, l'ancienne est remise toute seule, avec sa base.

Pour revenir vous-même : `sudo servercockpit-retour`. Si la mise à jour avait changé la base, ce qui a été écrit depuis ne sera plus visible : le script le dit avant.

Une ancienne base n'est jamais effacée : elle reste à côté, sous un nom comme `servercockpit_avant_DATE` ou `servercockpit_abandonnee_DATE`. Après quelques semaines, vous pouvez effacer ces deux sortes de bases, comme dans « Tout effacer ».

## 6. Sauvegardes

| Sorte | Sur le serveur, `/var/backups/servercockpit` | Chez OVH |
|---|---|---|
| Chaque nuit | les 14 dernières | 30 jours |
| Avant une mise à jour, un retour ou un retrait | les 5 dernières | 30 jours |
| À la main : `sudo /usr/local/lib/servercockpit/sauvegarder.sh` | les 5 dernières | 30 jours |

Chaque sorte est comptée à part. Seul le fichier déjà chiffré part chez OVH. Si OVH ne répond pas, la copie part la fois suivante.

Pour restaurer, choisissez une copie, sur le serveur ou chez OVH :

```
sudo ls /var/backups/servercockpit
sudo /usr/local/lib/servercockpit/restaurer.sh /var/backups/servercockpit/base-DATE-nuit.dump.age

sudo /usr/local/lib/servercockpit/restaurer.sh --ovh
sudo /usr/local/lib/servercockpit/restaurer.sh --ovh base-DATE-nuit.dump.age
```

Collez la ligne `AGE-SECRET-KEY-1...` de votre gestionnaire. La copie est ouverte à part : rien ne change encore. Comparez les deux lignes `en service` et `restaurée`, puis, si c'est la bonne :

```
sudo /usr/local/lib/servercockpit/restaurer.sh --remplacer
```

Serveur perdu : installez ServerCockpit sur un nouveau, réglez OVH, puis restaurez avec `--ovh`. Faites un essai, sans la dernière commande, tous les trois mois.

## 7. Au quotidien

| Besoin | Commande |
|---|---|
| Ajouter un appareil | `sudo /usr/local/lib/servercockpit/installer-vpn.sh ajouter-appareil telephone CLE-PUBLIQUE` |
| Retirer un appareil perdu | `sudo /usr/local/lib/servercockpit/installer-vpn.sh retirer-appareil telephone` |
| Créer un compte administrateur | `sudo /usr/local/lib/servercockpit/installer.sh --administrateur` |
| Choisir les services surveillés | `sudo nano /etc/servercockpit/services.list` |
| Les pages tournent-elles ? | `systemctl status servercockpit-web` |
| Quelles erreurs ? | `sudo journalctl -t servercockpit -n 30` |
| Quelle version ? | `readlink /opt/servercockpit/current` |

## 8. Désinstaller

Connectez-vous par l'adresse publique du serveur, pas par le VPN.

```
sudo /usr/local/lib/servercockpit/desinstaller.sh
```

Gardés : les bases, les sauvegardes et les réglages. Une nouvelle installation les retrouve.

### Tout effacer

Après la désinstallation seulement. **Rien de tout cela ne se récupère.** D'abord, la liste des bases :

```
sudo -u postgres psql -Atc "SELECT datname FROM pg_database WHERE datname ~ '^servercockpit(_|$)'"
```

Pour chaque nom affiché, et aucun autre : `sudo -u postgres dropdb NOM`. Puis :

```
sudo -u postgres dropuser servercockpit
sudo -u postgres dropuser servercockpit_migration
sudo userdel servercockpit_migration
sudo userdel servercockpit
sudo rm -rf /etc/servercockpit /usr/local/lib/servercockpit /var/backups/servercockpit /var/lib/servercockpit-installation /root/servercockpit-installation
sudo rm -f /etc/wireguard/servercockpit0.cle
```

Chez OVH, supprimez l'entrée A, la clé du domaine, l'espace et son utilisateur. Les paquets Debian restent : une autre application s'en sert peut-être.

Réservé au développement : le fichier `/etc/servercockpit/essai` remplace OVH et Let's Encrypt par de faux services. Il ne doit pas exister sur un vrai serveur.
