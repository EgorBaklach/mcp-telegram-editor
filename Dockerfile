FROM php:8.6-cli-alpine

# Copy composer from the official image
COPY --from=composer:2.11 /usr/bin/composer /usr/bin/composer

# Install runtime libraries, compile PHP extensions (mbstring, pdo_pgsql, zip), and clean up build dependencies
RUN apk add --no-cache libpq libzip oniguruma zip unzip && \
    apk add --no-cache --virtual .build-deps libpq-dev libzip-dev oniguruma-dev && \
    docker-php-ext-install mbstring pdo_pgsql zip && \
    apk del .build-deps

# Set PHP resource limits to preserve host resources while allowing full source syncs
RUN printf "memory_limit=128M\nmax_execution_time=300\n" > /usr/local/etc/php/conf.d/memory-limit.ini

WORKDIR /app

# Run composer install and start the PHP dev server serving the public/ directory
CMD composer install --no-interaction --prefer-dist --optimize-autoloader && \
    php -S 127.0.0.1:9001 -t public public/index.php
