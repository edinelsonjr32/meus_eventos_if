FROM mcr.microsoft.com/devcontainers/php:1-8.3-bookworm

RUN rm -f /etc/apt/sources.list.d/*yarn* \
    && apt-get update \
    && apt-get install -y --no-install-recommends ghostscript libpng-dev libjpeg-dev libfreetype6-dev libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" gd bcmath zip \
    && rm -rf /var/lib/apt/lists/*
