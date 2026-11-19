# Octane on Swoole for the worker lane on PHP 8.1: there is no
# memory_reset_peak_usage() before 8.2, so the peak is not reset and the
# payload says so.
FROM php:8.1-cli
ADD --chmod=0755 https://github.com/mlocati/docker-php-extension-installer/releases/latest/download/install-php-extensions /usr/local/bin/
RUN apt-get update && apt-get install -y --no-install-recommends git unzip curl && rm -rf /var/lib/apt/lists/* \
  && install-php-extensions swoole pcntl
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_HOME=/tmp/composer COMPOSER_CACHE_DIR=/tmp/composer/cache
WORKDIR /app
