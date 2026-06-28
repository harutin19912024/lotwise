# lotwise API — Laravel 13 / PHP 8.4
FROM php:8.4-cli

# System deps + PHP extensions needed for Postgres (pdo_pgsql) and zip (composer).
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libpq-dev libzip-dev unzip git \
    && docker-php-ext-install pdo_pgsql pgsql zip \
    && rm -rf /var/lib/apt/lists/*

# Composer (from the official composer image).
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
COPY . .

# Install PHP deps. (The compose volume mounts ./api over this, so the host
# vendor/ is what's used at runtime; this keeps the image self-contained too.)
RUN composer install --no-interaction --prefer-dist --no-progress --no-scripts || true

EXPOSE 8000
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
