FROM php:8.3-cli-alpine

RUN apk add --no-cache icu-dev sqlite-dev \
    && docker-php-ext-install intl pdo_sqlite

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install --no-interaction --prefer-dist --no-dev --no-scripts

COPY . .
RUN composer dump-autoload --optimize --no-dev \
    && mkdir -p /app/data /app/temp /app/logs \
    && chmod +x /app/docker-entrypoint.sh

EXPOSE 8000

ENTRYPOINT ["/app/docker-entrypoint.sh"]
CMD ["php", "-S", "0.0.0.0:8000", "-t", "www", "local-router.php"]
