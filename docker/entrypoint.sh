#!/usr/bin/env bash
set -e
cd /var/www/html

# Primera vez: aún no existe Laravel, el contenedor espera a que se instale.
if [ ! -f artisan ]; then
  echo "[app] Laravel todavía no está instalado. Esperando..."
  exec tail -f /dev/null
fi

if [ ! -d vendor ]; then
  composer install --no-interaction --prefer-dist
fi

# Se lanza php -S directamente (no "artisan serve") para que PHP_CLI_SERVER_WORKERS llegue siempre al servidor,
# sin depender del .env: el agente llama por HTTP a /api/v1/predict en este mismo servidor y necesita varios workers.
export PHP_CLI_SERVER_WORKERS="${PHP_CLI_SERVER_WORKERS:-4}"
cd public
exec php -S 0.0.0.0:8000 -t . ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
