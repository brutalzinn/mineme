# ---------------------------------------------------------------------------
# Stage 1: build front-end assets with Vite
# ---------------------------------------------------------------------------
FROM node:20-alpine AS assets

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci

COPY vite.config.js tailwind.config.js postcss.config.js ./
COPY resources ./resources
RUN npm run build

# ---------------------------------------------------------------------------
# Stage 2: PHP-FPM application image (Debian-based)
# ---------------------------------------------------------------------------
FROM php:8.4-fpm AS app

# System dependencies for the PHP extensions below
RUN apt-get update && apt-get install -y --no-install-recommends \
        git \
        unzip \
        libpng-dev \
        libjpeg62-turbo-dev \
        libfreetype6-dev \
        libwebp-dev \
        libzip-dev \
        libicu-dev \
        libonig-dev \
        default-mysql-client \
    && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_mysql \
        mbstring \
        exif \
        pcntl \
        bcmath \
        gd \
        zip \
        intl

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Install PHP dependencies first for better layer caching
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

# Application source
COPY . .

# Built assets from the Vite stage
COPY --from=assets /app/public/build ./public/build

RUN composer dump-autoload --optimize --no-dev \
    && php artisan package:discover --ansi || true

# PHP runtime overrides (upload limits, etc.)
COPY docker/php/local.ini /usr/local/etc/php/conf.d/local.ini
COPY --chmod=755 docker/php/entrypoint.sh /usr/local/bin/entrypoint.sh

# Writable dirs for www-data
RUN chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache

USER www-data

EXPOSE 9000
ENTRYPOINT ["entrypoint.sh"]
CMD ["php-fpm"]

# ---------------------------------------------------------------------------
# Stage 3: nginx image that carries the public/ directory (incl. Vite build)
# ---------------------------------------------------------------------------
FROM nginx:alpine AS web

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=app /var/www/html/public /var/www/html/public

# Equivalent of `php artisan storage:link`, so /storage/* assets resolve when
# storage/app/public is bind-mounted into this container as well.
RUN ln -sfn /var/www/html/storage/app/public /var/www/html/public/storage
