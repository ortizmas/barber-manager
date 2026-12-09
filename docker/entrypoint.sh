#!/bin/sh
# Roda toda vez que um contêiner da imagem inicia, antes do comando principal.
#
# Variáveis opcionais:
#   CONTAINER_ROLE=app|scheduler|queue  (padrão: app)
#   RUN_MIGRATIONS=true                 roda "migrate --force" ao iniciar (só no Mac;
#                                       no Coolify isso fica no Post-deployment command)
set -e

cd /var/www/html
ROLE="${CONTAINER_ROLE:-app}"

# Um volume novo e vazio montado em storage/ não tem as pastas que o Laravel espera.
mkdir -p storage/app/public storage/app/private storage/logs \
    storage/framework/cache/data storage/framework/sessions storage/framework/views

if [ -z "${APP_KEY:-}" ]; then
    echo "ERRO: APP_KEY não definida. Veja docs/DOCKER_LOCAL.md." >&2
    exit 1
fi

if [ "$ROLE" = "app" ] && [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    php artisan migrate --force --no-interaction
fi

# Caches de configuração, rotas e eventos ficam em bootstrap/cache/, que é de
# cada contêiner. As views compiladas ficam no volume de storage/, então só o
# contêiner web as gera, para os três não escreverem ao mesmo tempo.
if [ "$ROLE" = "app" ]; then
    php artisan optimize --no-interaction
    php artisan filament:optimize --no-interaction
else
    php artisan config:cache --no-interaction
    php artisan event:cache --no-interaction
fi

exec "$@"
