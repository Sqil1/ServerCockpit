# ServerCockpit

Surveille un serveur Linux personnel depuis une page web : processeur, mémoire, disque, réseau et charge. Avec comptes et journal d'audit.

Symfony 7.4, PHP 8.2 ou plus, PostgreSQL 17, Webpack Encore.

Pour l'installer sur un serveur : `docs/INSTALLATION.md`. La suite de cette page sert à développer.

## Installer pour développer

Il faut Git et Docker, sous Linux ou dans WSL sous Windows. PHP, Node et la base tournent dans des conteneurs.

1. Créer `.env.local`, jamais commité, avec vos propres valeurs :

   ```
   APP_SECRET=une-longue-valeur-au-hasard
   POSTGRES_DB=servercockpit
   POSTGRES_USER=servercockpit
   POSTGRES_PASSWORD=un-mot-de-passe
   DATABASE_URL="postgresql://servercockpit:un-mot-de-passe@database:5432/servercockpit?serverVersion=17&charset=utf8"
   ```

   Pour une valeur au hasard : `openssl rand -hex 32`.

2. Démarrer et installer :

   ```
   docker compose up -d --build
   docker compose exec app composer install
   docker compose exec app npm ci
   docker compose exec app npm run build
   docker compose exec app php bin/console doctrine:migrations:migrate -n
   docker compose exec app php bin/console app:create-admin
   ```

3. Ouvrir <http://127.0.0.1:18090/login>.

L'ordre compte : npm utilise un paquet fourni par Composer. Si votre compte Linux n'a pas le numéro 1000, ajoutez `APP_UID` et `APP_GID` devant `docker compose`. Pour un autre port : `APP_PORT`.

### Comptes fictifs

`docker compose exec app php bin/console doctrine:fixtures:load` crée des comptes de test. **Cette commande efface d'abord toute la base.** Elle n'existe pas en production.

### Sans Docker

Installer PHP 8.2 ou plus (`intl`, `pdo_pgsql`), Node 22 et PostgreSQL 17, puis lancer les mêmes commandes sans `docker compose exec app`. Sous Windows sans WSL, `/proc` n'existe pas : `.env` explique comment utiliser les fichiers fictifs. Cette façon de faire n'est pas contrôlée.

## Commandes utiles

| Commande, après `docker compose exec app` | Rôle |
|---|---|
| `composer qa` | Lance tous les contrôles |
| `composer qa:style:corriger` | Remet le code en forme |
| `php bin/phpunit` | Lance les tests seuls |
| `php bin/console app:audit:purge --dry-run` | Compte les lignes trop anciennes du journal. Sans `--dry-run`, les efface |
| `php bin/console app:sites:check` | Contrôle les sites suivis. À lancer toutes les cinq minutes : voir `docs/SITES-ET-SERVICES.md` |
| `php bin/console app:sites:purge --dry-run` | Compte les résultats de plus de 30 jours. Sans `--dry-run`, les efface |
| `npm run watch` | Recompile les styles et les scripts à chaque changement |

Les tests effacent leur propre base, dans le conteneur `database_test`. Ils ne touchent pas à la base de développement.

`docker compose stop` arrête tout et garde les données.

## Passer de MariaDB à PostgreSQL

Pour un poste installé avant la version 0.8.0. Les données de développement ne sont pas reprises.

1. Dans `.env.local`, remplacer les lignes `MARIADB_...` et `DATABASE_URL` par celles ci-dessus.
2. `docker compose up -d --build`, puis les migrations et `app:create-admin`.

L'ancienne base reste dans le volume Docker `servercockpit_database_data`. Rien ne l'efface.
