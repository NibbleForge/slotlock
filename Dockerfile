FROM php:8.4-cli
RUN apt-get update && apt-get install -y build-essential git unzip libssl-dev \
 && pecl install mongodb redis \
 && docker-php-ext-enable mongodb redis \
 && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY . .
RUN composer install --no-interaction --optimize-autoloader --no-scripts
RUN useradd -m -u 1000 app && chown -R app:app /var/www/html
USER app
EXPOSE 8000
CMD ["sh", "-c", "php artisan package:discover --ansi && php artisan serve --host=0.0.0.0 --port=8000"]