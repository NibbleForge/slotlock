FROM php:8.4-cli@sha256:d651ca5519da2540f5c7c90488f6e6296a8a768abe6d379a6f53b73d5c413b89 AS build

# pecl ships in php:8.4-cli; fallback removed (DEBT-07)
RUN apt-get update && apt-get install -y --no-install-recommends \
    build-essential=12.12 git=1:2.47.3-0+deb13u1 unzip=6.0-29+deb13u1 libssl-dev=3.5.10-1~deb13u1 \
 && pecl install mongodb-2.6.0 redis-6.4.0 \
 && docker-php-ext-enable mongodb redis \
 && docker-php-ext-install pcntl posix \
 && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2@sha256:e9b7acaf51666397cca0df2e570b7e1bf01a3bb8154737244025b6e215baaa0e /usr/bin/composer /usr/bin/composer

COPY --from=node:22-bookworm-slim@sha256:c88745c2d38bc82ba20d2bdfdb18423b1d2b8968dbcfc6dbae140044ed14b31e /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-bookworm-slim@sha256:c88745c2d38bc82ba20d2bdfdb18423b1d2b8968dbcfc6dbae140044ed14b31e /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm

WORKDIR /var/www/html

# Install PHP deps first so source changes don't bust this layer.
COPY composer.json composer.lock ./
RUN composer install --no-interaction --optimize-autoloader --no-dev --no-scripts

# Install JS deps first so source changes don't bust this layer.
COPY package.json package-lock.json .npmrc ./
RUN npm ci

COPY . .

RUN npm run build

# --- runtime image ---
FROM php:8.4-cli@sha256:d651ca5519da2540f5c7c90488f6e6296a8a768abe6d379a6f53b73d5c413b89

# linux-libc-dev is removed to clear Trivy CVEs reported against the
# kernel headers shipped in the pinned runtime base image digest below.
# Base image (keep in sync with the runtime FROM line): php:8.4-cli@sha256:d651ca5519da2540f5c7c90488f6e6296a8a768abe6d379a6f53b73d5c413b89
# When the base image digest changes, re-check whether linux-libc-dev still
# ships a vulnerable header and remove this line if it no longer does.
# Safe to keep unconditionally: apt-get remove exits 0 when the package is
# absent, so a base image that never shipped it is unaffected.
# hadolint ignore=DL3008
RUN apt-get update && apt-get install -y --no-install-recommends libssl3t64 \
 && apt-get remove --purge -y linux-libc-dev \
 && apt-get autoremove --purge -y \
 && rm -rf /var/lib/apt/lists/* \
 && useradd -m -u 1000 app

COPY --from=build /usr/local/lib/php/extensions /usr/local/lib/php/extensions
COPY --from=build /usr/local/etc/php/conf.d /usr/local/etc/php/conf.d

WORKDIR /var/www/html

COPY --from=build --chown=app:app /var/www/html /var/www/html
RUN rm -rf /var/www/html/node_modules

USER 1000

EXPOSE 8000

HEALTHCHECK --interval=10s --timeout=5s --start-period=10s --retries=5 \
  CMD ["php", "-r", "exit(str_contains((@get_headers('http://127.0.0.1:8000/health') ?: [''])[0], '200') ? 0 : 1);"]

# shortcut: PHP built-in server is single-process, suitable for local/dev only; use php-fpm behind a reverse proxy for production.
CMD ["sh", "-c", "mkdir -p storage/framework/cache/data storage/framework/cache/locks storage/framework/views storage/framework/sessions storage/logs bootstrap/cache && php artisan package:discover --ansi && exec php -S 0.0.0.0:8000 -t public public/index.php"]
