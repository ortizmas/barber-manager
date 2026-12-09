#!/bin/sh
# Processa a fila "database" do mesmo jeito que a produção (sem worker permanente):
# a cada minuto (aprox.), roda o worker até a fila esvaziar (ou por no máximo 50 s) e para.
# Veja docs/DEPLOY_VPS_COOLIFY.md, seção 7.
set -e

while true; do
    php artisan queue:work database --stop-when-empty --max-time=50 --timeout=40 --tries=3 --no-interaction
    sleep 60
done
