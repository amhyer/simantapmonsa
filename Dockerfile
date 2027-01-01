# syntax=docker/dockerfile:1

# ── Stage 1: Build aset frontend (Vite + Tailwind CSS) ────────────────────────
FROM node:22-alpine AS assets

WORKDIR /app

COPY package.json package-lock.json .npmrc ./
RUN npm ci

COPY vite.config.js tailwind.config.js postcss.config.js ./
COPY resources ./resources
COPY public ./public

RUN npm run build

# ── Stage 2: Runtime PHP 8.4-FPM + Nginx (SIMANTAP) ───────────────────────────
FROM php:8.4-fpm-bookworm

WORKDIR /var/www/html

# Paket sistem, Nginx, envsubst (gettext-base), dan library ekstensi PHP SIMANTAP
RUN apt-get update && apt-get install -y --no-install-recommends \
    nginx \
    gettext-base \
    git \
    unzip \
    ca-certificates \
    libpq-dev \
    libfreetype6-dev \
    libjpeg62-turbo-dev \
    libpng-dev \
    libwebp-dev \
    libzip-dev \
    libicu-dev \
    libgmp-dev \
    libxml2-dev \
    libsqlite3-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_pgsql \
        pgsql \
        pdo_sqlite \
        bcmath \
        gd \
        zip \
        intl \
        gmp \
        opcache \
    && rm -rf /var/lib/apt/lists/*

# Salin binary Composer 2 resmi
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Instal dependensi PHP produksi terlebih dahulu agar layer Docker ter-cache optimal
COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --no-scripts \
    --no-autoloader \
    --prefer-dist

# Salin kode aplikasi & hasil build Vite dari Stage 1
COPY . .
COPY --from=assets /app/public/build ./public/build

# Optimalkan autoloader & package discovery Laravel
RUN composer dump-autoload --no-dev --optimize \
    && php artisan package:discover --ansi \
    && mkdir -p \
        storage/app/public \
        storage/app/private \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

# Konfigurasi PHP, PHP-FPM, Nginx, dan skrip entrypoint
COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-simantap.ini
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/zz-simantap.conf
COPY docker/nginx/default.conf.template /etc/nginx/templates/default.conf.template
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh

RUN rm -f /etc/nginx/sites-enabled/default \
    && chmod +x /usr/local/bin/entrypoint.sh

ENV PORT=10000
EXPOSE 10000

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
