# Octane on FrankenPHP for the worker lane (M6.2 §8): PHP 8.3, one worker.
FROM dunglas/frankenphp:php8.3
RUN install-php-extensions pcntl pdo_sqlite
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_HOME=/tmp/composer COMPOSER_CACHE_DIR=/tmp/composer/cache
WORKDIR /app
