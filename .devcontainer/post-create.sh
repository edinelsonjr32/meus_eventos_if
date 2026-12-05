#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."

sudo apt-get update
sudo apt-get install -y ghostscript libpng-dev libjpeg-dev libfreetype6-dev

if ! php -m | grep -qi '^bcmath$'; then
    sudo docker-php-ext-install bcmath
fi

if ! php -m | grep -qi '^gd$'; then
    sudo docker-php-ext-configure gd --with-freetype --with-jpeg
    sudo docker-php-ext-install gd
fi

composer install --no-interaction --prefer-dist

npm install

[ -f .env ] || cp .env.example .env

if [ -n "${CODESPACE_NAME:-}" ]; then
    sed -i "s|^APP_URL=.*|APP_URL=https://${CODESPACE_NAME}-8000.${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN}|" .env
fi

if grep -q '^APP_KEY=$' .env; then
    php artisan key:generate --ansi
fi

touch database/database.sqlite
php artisan migrate --force --no-interaction

npm run build
