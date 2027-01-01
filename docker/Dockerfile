# Image de développement : PHP, Apache, Composer, Node et gitleaks.
# Ne pas utiliser en ligne.
FROM php:8.4-apache-trixie

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY --from=node:22-trixie-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-trixie-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
COPY --from=ghcr.io/gitleaks/gitleaks:v8.28.0 /usr/bin/gitleaks /usr/local/bin/gitleaks

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libicu-dev libpq-dev \
    && docker-php-ext-install -j"$(nproc)" intl pdo_pgsql \
    && rm -rf /var/lib/apt/lists/* \
    && ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx \
    && a2enmod rewrite \
    && mv "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"

COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini "$PHP_INI_DIR/conf.d/servercockpit.ini"

# Port au-dessus de 1024 : Apache tourne sans les droits root.
RUN echo 'Listen 8080' > /etc/apache2/ports.conf

ENV HOME=/tmp COMPOSER_HOME=/tmp/composer npm_config_cache=/tmp/npm
WORKDIR /app
