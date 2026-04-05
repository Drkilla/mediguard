FROM php:8.5-fpm-alpine

# Extensions système nécessaires
RUN apk add --no-cache \
    git \
    unzip \
    curl \
    icu-dev \
    libpq-dev \
    rabbitmq-c-dev \
    linux-headers \
    poppler-utils \
    $PHPIZE_DEPS

# Extensions PHP (RUN separees — opcache deja builtin dans 8.5-fpm-alpine)
RUN docker-php-ext-install intl
RUN docker-php-ext-install pdo_pgsql
RUN docker-php-ext-install pgsql

# AMQP pour RabbitMQ (Symfony Messenger)
RUN pecl install amqp && docker-php-ext-enable amqp

# APCu pour le cache Symfony
RUN pecl install apcu && docker-php-ext-enable apcu

# Xdebug pour le coverage + debug
RUN pecl install xdebug && docker-php-ext-enable xdebug

# Config PHP dev
RUN mv "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"

COPY docker/php/conf.d/symfony.ini $PHP_INI_DIR/conf.d/symfony.ini
COPY docker/php/conf.d/xdebug.ini $PHP_INI_DIR/conf.d/xdebug.ini

# Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1

# Symfony CLI (optionnel mais pratique pour le serve et les checks)
RUN curl -1sLf 'https://dl.cloudsmith.io/public/symfony/stable/setup.alpine.sh' | sh \
    && apk add --no-cache symfony-cli

WORKDIR /app

# On installe les dépendances au build si composer.json existe
COPY composer.json composer.lock* ./
RUN if [ -f composer.lock ]; then \
        composer install --no-scripts --no-autoloader --prefer-dist; \
    fi

COPY . .

RUN if [ -f composer.lock ]; then \
        composer dump-autoload --optimize; \
    fi

EXPOSE 9000

CMD ["php-fpm"]
