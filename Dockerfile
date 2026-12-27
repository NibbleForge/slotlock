FROM php:8.4-cli

RUN apt-get update && apt-get install -y build-essential git unzip libssl-dev \
 && pecl install mongodb redis \
 && docker-php-ext-enable mongodb redis \
 && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-install pcntl posix

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=node:22-bookworm-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-bookworm-slim /usr/local/lib/node_modules /usr/local/lib/node_modules

RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm

WORKDIR /var/www/html

COPY . .

RUN composer install --no-interaction --optimize-autoloader --no-scripts

RUN npm ci && npm run build

RUN mkdir -p \
    bootstrap/cache \
    storage/app/private \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
 && useradd -m -u 1000 app \
 && chown -R app:app /var/www/html

USER app

EXPOSE 8000

CMD ["sh", "-c", "php artisan package:discover --ansi && php artisan serve --host=0.0.0.0 --port=8000"]
