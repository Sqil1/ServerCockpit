# Installer ServerCockpit

Pour un serveur Debian 13 qui fait déjà tourner d'autres applications, avec nginx et PostgreSQL 17. Comptez une heure la première fois, surtout pour OVH et le VPN.

Les noms et adresses de cette page sont fictifs : remplacez `cockpit.exemple.example`, `192.0.2.10` et `vous` par les vôtres.

## Ce qui va se passer

- ServerCockpit s'ouvre seulement par un VPN (un tunnel privé entre vos appareils et le serveur). Depuis Internet, il ne répond pas.
- Il a son propre programme PHP, sa base, son compte système et son certificat. Il ne partage que nginx et PostgreSQL avec vos autres applications.
- nginx et PostgreSQL sont rechargés, jamais redémarrés. Vos autres applications continuent de répondre.
- **S'il manque des extensions PHP, le script s'arrête avant tout changement et demande votre accord.** Debian redémarrerait php8.4-fpm ; le script l'en empêche. Vos autres applications auront ces extensions au prochain redémarrage de php8.4-fpm.

Partout : si un script affiche `ARRÊT`, lisez la phrase qui suit, corrigez, puis **relancez la même commande**. Ce qui est déjà fait n'est pas refait.

## 1. Préparer, sur votre poste

**Gardez une seconde fenêtre SSH ouverte sur le serveur** pendant toute l'installation, et vérifiez que la console de votre hébergeur s'ouvre. Le script ne touche pas à SSH : c'est une précaution.

### La clé des sauvegardes

```
sudo apt install age
age-keygen -o cle-sauvegardes-servercockpit.txt
```

Vous devez voir `Public key: age1...`. Notez cette ligne : elle ira sur le serveur.

Rangez le fichier dans votre gestionnaire de mots de passe, et jamais sur le serveur. **Sans lui, aucune sauvegarde ne se relit.**

### La clé OVH

Elle sert à prouver que le domaine est à vous, pour obtenir le certificat HTTPS.

1. Ouvrez <https://eu.api.ovh.com/createToken/>.
2. Validité : `Unlimited`. Droits, avec votre domaine à la place de `exemple.example` :

   | Méthode | Chemin |
   |---|---|
   | POST | `/domain/zone/exemple.example/record` |
   | POST | `/domain/zone/exemple.example/refresh` |
   | DELETE | `/domain/zone/exemple.example/record/*` |

3. Gardez la page ouverte : trois valeurs seront demandées à l'étape 3.

### L'archive

Dans le dossier du projet, tout étant commité :

```
server/preparer-archive.sh 1.0.0
```

Vous devez voir `Archive prête, avec son empreinte`, puis deux fichiers et une commande. Copiez ces deux fichiers sur le serveur :

```
scp var/archives/servercockpit-1.0.0-* vous@192.0.2.10:
```

## 2. Régler, sur le serveur

Collez la commande affichée par `preparer-archive.sh` : elle vérifie l'archive, l'ouvre et entre dans son dossier. Vous devez voir `OK` (ou `Réussi`).
Si vous voyez `FAILED` ou `ÉCHEC` : copiez de nouveau les deux fichiers.

Toutes les commandes suivantes se lancent depuis ce dossier, qui finit par `/server`.

```
sudo install -D -m 644 installation.example.conf /etc/servercockpit/installation.conf
sudo nano /etc/servercockpit/installation.conf
```

Remplissez les lignes : le domaine, votre courriel, l'adresse publique du serveur, et la clé `age1...`. Pas d'espace autour de `=`. Dans nano : `Ctrl+O`, `Entrée`, puis `Ctrl+X`.

## 3. Installer

```
sudo ./certificat.sh --cle-ovh
```

Collez les trois valeurs d'OVH, une par une. Rien ne s'affiche quand vous collez, c'est voulu. Vous devez voir `Clé OVH rangée`.

```
sudo ./installer.sh --verifier
```

Cette commande ne change rien. Elle dit ce qui serait fait. Vous devez arriver au bout sans `ARRÊT`.

```
sudo ./installer.sh
```

Si elle pose une question, lisez-la, puis tapez `oui` pour continuer. Toute autre réponse arrête tout, sans rien changer.

À la fin, vous devez voir :

```
  santé : page de connexion, styles et base corrects
  nginx, php8.4-fpm et PostgreSQL : toujours les mêmes programmes, non redémarrés
  ServerCockpit 1.0.0-... répond à https://cockpit.exemple.example, par le VPN seulement.
  À FAIRE chez OVH : une entrée A pour cockpit.exemple.example, vers 10.x.x.1.
```

| Si vous voyez | Faites |
|---|---|
| `le certificat n'a pas été obtenu` | Refaites la clé OVH : les droits ou le nom du domaine sont souvent en cause. Puis `sudo ./certificat.sh --cle-ovh` et `sudo ./installer.sh` |
| `nginx refuse déjà sa configuration` | Le problème existait avant. `sudo nginx -t` dit où |
| `ServerCockpit est arrêté et retiré de nginx` | Vos autres applications continuent. `sudo journalctl -u servercockpit-web -n 30`, puis relancez |
| `Incus est installé mais ne répond pas` | `systemctl status incus`. Le redémarrer peut couper vos conteneurs : à faire au bon moment. Puis relancez |
| La connexion est coupée pendant l'installation | Reconnectez-vous, revenez dans le même dossier, relancez la même commande |

## 4. Se connecter

### L'adresse

Chez OVH, dans la zone DNS du domaine, ajoutez une entrée **A** : le nom `cockpit`, vers l'adresse `10.x.x.1` affichée à la fin de l'installation. Cette adresse est privée : elle ne sert que dans le VPN.

### Votre compte

```
sudo /usr/local/lib/servercockpit/installer.sh --administrateur
```

Répondez aux questions. Vous devez voir `Utilisateur administrateur créé`.

### Votre appareil

1. Installez l'application WireGuard (téléphone ou ordinateur), puis « Ajouter un tunnel », « Créer ». Elle fabrique deux clés. Copiez la clé **publique**.
2. Sur le serveur, avec un nom simple et cette clé :

   ```
   sudo /usr/local/lib/servercockpit/installer-vpn.sh ajouter-appareil telephone CLE-PUBLIQUE
   ```

3. Recopiez dans l'application les réglages affichés. Gardez la clé privée déjà présente, et ne l'envoyez nulle part.
4. Activez le tunnel, puis ouvrez `https://cockpit.exemple.example`. Vous devez voir la page de connexion.

Recommencez pour chaque appareil. Un appareil perdu se retire avec `sudo /usr/local/lib/servercockpit/installer-vpn.sh retirer-appareil telephone`.

| Si la page ne s'ouvre pas | Faites |
|---|---|
| « Dernier échange » (ou « poignée de main ») reste vide dans WireGuard | Le tunnel n'arrive pas. Si votre hébergeur a son propre pare-feu, ouvrez-y le port UDP 51820 |
| Le tunnel marche, mais le nom est introuvable | L'entrée DNS met parfois une heure. Certaines box refusent aussi les noms qui mènent à une adresse privée : ajoutez la ligne `DNS = 9.9.9.9` dans la partie `[Interface]` de l'appareil, ou autorisez ce domaine dans la box |
| « Connexion refusée » | `sudo systemctl status servercockpit-web nginx` |

### Les services à surveiller

```
sudo nano /etc/servercockpit/services.list
```

Le fichier explique lui-même quoi écrire. La page change dans la minute.

## 5. Mettre à jour

Comme la première fois : `server/preparer-archive.sh 1.0.1` et `scp` sur votre poste, la commande affichée sur le serveur, puis :

```
sudo ./installer.sh
```

Une sauvegarde est faite avant. Si la nouvelle version ne répond pas bien, l'ancienne est remise toute seule, avec sa base.

Pour revenir vous-même à la version d'avant :

```
sudo /usr/local/lib/servercockpit/installer.sh --retour
```

Si la mise à jour avait changé la base, ce qui a été écrit depuis ne sera plus visible. Le script le dit et demande votre accord.

Ces scripts n'effacent jamais une base : l'ancienne reste à côté, sous un nom comme `servercockpit_avant_DATE` ou `servercockpit_abandonnee_DATE`. Quand tout va bien depuis quelques semaines, vous pouvez effacer ces deux sortes de bases, jamais `servercockpit` : la liste et la commande sont dans « Tout effacer ».

## 6. Sauvegardes

Chaque nuit, et avant chaque mise à jour, dans `/var/backups/servercockpit`. Les 14 plus récentes sont gardées, chiffrées.

**Elles restent sur le serveur : elles ne protègent pas d'une panne de celui-ci.** Copiez-les ailleurs de temps en temps.

Pour restaurer :

```
sudo ls /var/backups/servercockpit
sudo /usr/local/lib/servercockpit/restaurer.sh /var/backups/servercockpit/base-DATE.dump.age
```

Collez la ligne `AGE-SECRET-KEY-1...` du fichier créé à l'étape 1. Vous devez voir deux lignes, `en service` et `restaurée`, avec le nombre de comptes et de sites. À ce stade, rien n'a changé. Si la copie est la bonne :

```
sudo /usr/local/lib/servercockpit/restaurer.sh --remplacer
```

L'ancienne base est gardée à côté. Faites un essai de restauration, sans la seconde commande, tous les trois mois.

## 7. Désinstaller

Connectez-vous par l'adresse publique du serveur, pas par le VPN.

```
sudo /usr/local/lib/servercockpit/desinstaller.sh
```

Gardés : les bases, les sauvegardes et les réglages. Une nouvelle installation les retrouve.

### Tout effacer

Après la désinstallation seulement. **Rien de tout cela ne se récupère.** D'abord, la liste des bases de ServerCockpit :

```
sudo -u postgres psql -Atc "SELECT datname FROM pg_database WHERE datname ~ '^servercockpit(_|$)'"
```

Pour chaque nom affiché, et aucun autre :

```
sudo -u postgres dropdb NOM
```

Puis les comptes, les réglages, les clés et les sauvegardes :

```
sudo -u postgres dropuser servercockpit
sudo -u postgres dropuser servercockpit_migration
sudo userdel servercockpit_migration
sudo userdel servercockpit
sudo rm -rf /etc/servercockpit /usr/local/lib/servercockpit /var/backups/servercockpit /var/lib/servercockpit-installation
sudo rm -f /etc/wireguard/servercockpit0.cle
```

Supprimez aussi l'entrée A et la clé chez OVH. Les paquets Debian restent : une autre application s'en sert peut-être.

## 8. En cas de doute

| Question | Commande |
|---|---|
| Les pages tournent-elles ? | `systemctl status servercockpit-web` |
| Quelles erreurs ? | `sudo journalctl -t servercockpit -n 30` |
| Les tâches régulières passent-elles ? | `systemctl list-timers 'servercockpit*'` |
| Le VPN est-il en marche ? | `sudo wg show servercockpit0` |
| Quelle version ? | `readlink /opt/servercockpit/current` |

## 9. Essai dans une machine jetable

Réservé au développement. Le fichier `/etc/servercockpit/essai` remplace OVH et Let's Encrypt par de faux services :

```
ESSAI_OVH=http://127.0.0.1:8066
ESSAI_ACME=https://127.0.0.1:14000/dir
ESSAI_DNS=127.0.0.1:8053
```

Sur un vrai serveur, ce fichier ne doit pas exister : le certificat ne serait accepté par aucun navigateur.
