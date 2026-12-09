# syntax=docker/dockerfile:1
#
# Imagem de produção do Barber Manager (ADR-006 / TASK-080).
#
# É a MESMA imagem usada no Mac (compose.yaml) e no Coolify. Ela é montada em
# estágios: cada estágio faz uma parte do trabalho e só o resultado final vai
# para a imagem que roda. Assim, Composer, Node e node_modules não chegam à
# produção.
#
#   1. php-base  -> PHP 8.5 FPM com as extensões que o projeto exige
#   2. vendor    -> dependências PHP (composer install --no-dev)
#   3. assets    -> CSS/JS compilados pelo Vite (Node 22)
#   4. final     -> php-base + código + vendor + assets + Nginx, sem root
#
# Nada de .env, credenciais ou dados entra aqui: as variáveis chegam pelo
# ambiente (compose.yaml no Mac, painel do Coolify em produção).

# ---------------------------------------------------------------------------
# 1. Base: PHP 8.5 FPM + extensões
# ---------------------------------------------------------------------------
FROM php:8.5-fpm AS php-base

# Bibliotecas de sistema que as extensões precisam para compilar e rodar.
# Os pacotes "-dev" só são usados na compilação e são removidos no fim.
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends \
    libpq5 libpq-dev \
    libicu76 libicu-dev \
    libzip5 libzip-dev \
    libpng16-16t64 libpng-dev \
    libjpeg62-turbo libjpeg62-turbo-dev \
    libfreetype6 libfreetype-dev \
    libwebp7 libwebp-dev; \
    docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp; \
    docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql intl bcmath gd zip exif pcntl; \
    apt-get purge -y --auto-remove \
    libpq-dev libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype-dev libwebp-dev; \
    rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

# ---------------------------------------------------------------------------
# 2. Dependências PHP
# ---------------------------------------------------------------------------
FROM php-base AS vendor

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Primeiro só os arquivos do Composer: se eles não mudarem, o Docker reaproveita
# esta camada (cache) e o build seguinte fica bem mais rápido.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist \
    --no-scripts --no-autoloader

# Depois o código, o autoload otimizado e os scripts do Composer
# (package:discover e filament:upgrade, que publica os assets do Filament).
# CACHE_STORE=array evita que esses comandos procurem o banco durante o build.
COPY . .
RUN CACHE_STORE=array composer dump-autoload --no-dev --optimize --classmap-authoritative \
    && composer check-platform-reqs --no-dev

# ---------------------------------------------------------------------------
# 3. Assets (Vite + Tailwind). O tema do Filament importa CSS de vendor/.
# ---------------------------------------------------------------------------
FROM node:22-alpine AS assets

WORKDIR /var/www/html
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
COPY --from=vendor /var/www/html/vendor ./vendor
RUN npm run build

# ---------------------------------------------------------------------------
# 4. Imagem final
# ---------------------------------------------------------------------------
FROM php-base AS final

# Nginx recebe o HTTP e repassa o PHP ao PHP-FPM; o Supervisor mantém os dois
# processos de pé dentro do mesmo contêiner.
RUN apt-get update \
    && apt-get install -y --no-install-recommends nginx supervisor \
    && rm -rf /var/lib/apt/lists/* \
    && rm -f /etc/nginx/sites-enabled/default /usr/local/etc/php-fpm.d/zz-docker.conf

COPY docker/php.ini /usr/local/etc/php/conf.d/zz-barber-manager.ini
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-barber-manager.conf
COPY docker/nginx.conf /etc/nginx/nginx.conf
COPY docker/supervisord.conf /etc/supervisor/supervisord.conf
COPY --chmod=0755 docker/entrypoint.sh /usr/local/bin/entrypoint
COPY --chmod=0755 docker/queue-worker.sh /usr/local/bin/queue-worker

# O código pertence ao root (só leitura para a aplicação). Só storage/ e
# bootstrap/cache/ ficam graváveis pelo usuário www-data.
COPY --from=vendor /var/www/html /var/www/html
COPY --from=assets /var/www/html/public/build /var/www/html/public/build
RUN rm -rf tests node_modules \
    && mkdir -p storage/app/public storage/app/private storage/logs \
    storage/framework/cache/data storage/framework/sessions storage/framework/views \
    bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && ln -sfn ../storage/app/public public/storage

# Daqui em diante tudo roda sem root. HOME em /tmp porque a pasta pessoal do
# www-data (/var/www) não é gravável e ferramentas como o tinker gravam nela.
USER www-data
ENV HOME=/tmp

EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=30s --retries=3 \
    CMD php -r '$h = parse_url(getenv("APP_URL") ?: "http://localhost", PHP_URL_HOST); $c = stream_context_create(["http" => ["header" => "Host: $h\r\n", "timeout" => 4]]); exit(@file_get_contents("http://127.0.0.1:8080/up", false, $c) === false ? 1 : 0);'

ENTRYPOINT ["entrypoint"]
CMD ["supervisord", "-c", "/etc/supervisor/supervisord.conf"]
