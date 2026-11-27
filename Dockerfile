# 1) Build do cliente React → /app/server/public/app
FROM node:22-alpine AS client
WORKDIR /app/client
COPY client/package.json client/package-lock.json ./
RUN npm ci --no-fund --no-audit
COPY client/ ./
RUN npm run build

# 2) Dependências PHP (inclui PHPUnit, para os testes correrem no mesmo container)
FROM composer:2 AS vendor
WORKDIR /app/server
COPY server/composer.json server/composer.lock ./
RUN composer install --no-interaction --no-progress --prefer-dist --no-scripts --ignore-platform-reqs

# 3) Imagem final: PHP 8.3 CLI (a imagem oficial já traz curl, openssl e pdo_sqlite)
FROM php:8.3-cli-alpine
WORKDIR /app
COPY exemplo.json ./
COPY server/ server/
COPY --from=vendor /app/server/vendor server/vendor
COPY --from=client /app/server/public/app server/public/app

WORKDIR /app/server
ENV DB_PATH=/app/data/app.sqlite \
    PHP_CLI_SERVER_WORKERS=4
RUN mkdir -p /app/data
EXPOSE 8080
CMD ["php", "-S", "0.0.0.0:8080", "-t", "public/app", "public/index.php"]
