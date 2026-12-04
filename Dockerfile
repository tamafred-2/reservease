FROM composer:2 AS composer-deps

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --no-interaction --no-progress --classmap-authoritative

FROM dunglas/frankenphp:1-php8.4-alpine

RUN apk add --no-cache ca-certificates \
    && update-ca-certificates \
    && install-php-extensions pdo_mysql mbstring

WORKDIR /app

COPY Caddyfile /etc/caddy/Caddyfile
COPY . /app
COPY --from=composer-deps /app/vendor /app/vendor

ENV PORT=80

CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
