# Stage 1: Composer (PHP 8.4 dependencies without dev packages)
FROM php:8.4-cli-alpine AS composer

WORKDIR /app

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN apk add --no-cache git unzip

COPY composer.json composer.lock ./

# Install production PHP packages first for Docker layer caching.
# Note: if composer.json requires ext-gd or ext-zip at install time,
# add --ignore-platform-req=ext-gd --ignore-platform-req=ext-zip here
# (the real extensions are compiled into the runtime app stage below).
RUN composer install \
    --no-dev \
    --no-interaction \
    --no-progress \
    --prefer-dist \
    --no-scripts \
    --no-autoloader

COPY . .

RUN composer dump-autoload --no-dev --optimize --no-scripts


# Stage 2: Assets (PHP 8.4 + Node/pnpm -> wayfinder:generate + vite build)
FROM php:8.4-cli-alpine AS assets

WORKDIR /app

RUN apk add --no-cache nodejs npm \
    && npm install -g pnpm

COPY package.json pnpm-lock.yaml ./
RUN pnpm install --frozen-lockfile

COPY . .
COPY --from=composer /app/vendor ./vendor

RUN mkdir -p \
    bootstrap/cache \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    && APP_ENV=production \
    APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= \
    php artisan package:discover --ansi \
    && APP_ENV=production \
    APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= \
    php artisan wayfinder:generate \
    && pnpm run build


# Stage 3: App Runtime (php:8.4-fpm-alpine + su-exec + appuser)
FROM php:8.4-fpm-alpine AS app

WORKDIR /var/www/html

# Runtime libraries + su-exec + PHP 8.4 extensions (PDO MySQL, OPcache, GD for DomPDF/QR, Intl, Zip, BCMath)
RUN apk add --no-cache \
    su-exec \
    icu-libs \
    libpng \
    libjpeg-turbo \
    freetype \
    libzip \
    && apk add --no-cache --virtual .build-deps \
    $PHPIZE_DEPS \
    icu-dev \
    libpng-dev \
    libjpeg-turbo-dev \
    freetype-dev \
    libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
    pdo_mysql \
    opcache \
    bcmath \
    gd \
    intl \
    zip \
    && apk del .build-deps

# Create non-root runtime user
RUN addgroup -g 1000 -S appuser \
    && adduser -u 1000 -S -G appuser appuser

# Apply PHP ini and PHP-FPM pool tuning
COPY docker/php/99-app.ini /usr/local/etc/php/conf.d/99-app.ini
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/www.conf

# Install entrypoint and strip any accidental Windows CRLF endings
COPY docker/php/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/entrypoint.sh \
    && chmod +x /usr/local/bin/entrypoint.sh

# Copy application source, Composer vendor, and built Vite assets
COPY --chown=appuser:appuser . .
COPY --from=composer --chown=appuser:appuser /app/vendor ./vendor
COPY --from=assets --chown=appuser:appuser /app/public/build ./public/build

# Regenerate package manifest for production-only packages
RUN mkdir -p \
    bootstrap/cache \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    && php artisan package:discover --ansi \
    && chown -R appuser:appuser /var/www/html/storage /var/www/html/bootstrap/cache

EXPOSE 9000

# Container starts as root; entrypoint fixes permissions then runs su-exec appuser php-fpm
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php-fpm", "-F"]


# Target 4: Nginx Static Asset Image (copies compiled /var/www/html/public)
FROM nginx:alpine AS nginx

WORKDIR /var/www/html

COPY --from=app /var/www/html/public /var/www/html/public