#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."

if ! php -m | grep -qi '^bcmath$'; then
    sudo docker-php-ext-install bcmath
fi

sudo apt-get update
sudo apt-get install -y ghostscript

composer install --no-interaction --prefer-dist

npm install

[ -f .env ] || cp .env.example .env

if grep -q '^APP_KEY=$' .env; then
    php artisan key:generate --ansi
fi

touch database/database.sqlite
php artisan migrate --force --no-interaction
