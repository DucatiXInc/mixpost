FROM composer:2 AS composer
FROM alpine:3.22
ARG PHP
RUN apk add --no-cache bash git unzip ca-certificates "$PHP" \
    $(for ext in bcmath ctype curl dom exif fileinfo gd iconv intl mbstring mysqli openssl pcntl pdo pdo_mysql pdo_sqlite pecl-imagick pecl-redis phar posix session simplexml soap sodium sqlite3 tokenizer xml xmlreader xmlwriter zip; do echo "$PHP-$ext"; done) \
    && ln -sf "/usr/bin/$PHP" /usr/local/bin/php
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_ROOT_VERSION=dev-main
WORKDIR /test
