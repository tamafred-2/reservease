FROM dunglas/frankenphp:1-php8.4-alpine

RUN apk add --no-cache ca-certificates \
    && update-ca-certificates \
    && install-php-extensions pdo_mysql

WORKDIR /app

COPY Caddyfile /etc/caddy/Caddyfile
COPY . /app

ENV PORT=80

CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
