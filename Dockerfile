# Own image (no third-party Moodle image). Check PHP version against the release notes of the chosen branch.
ARG PHP_VERSION=8.3
FROM php:${PHP_VERSION}-fpm-bookworm
ARG MOODLE_BRANCH=MOODLE_501_STABLE
RUN apt-get update && apt-get install -y --no-install-recommends \
      git unzip ghostscript libpq-dev libzip-dev libicu-dev libxml2-dev libpng-dev libjpeg-dev \
      libfreetype6-dev libonig-dev libsodium-dev libldap2-dev libxslt1-dev postgresql-client cron \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && docker-php-ext-install -j"$(nproc)" gd intl mbstring pgsql pdo_pgsql soap sodium xml xsl zip exif opcache bcmath \
 && pecl install redis >/dev/null && docker-php-ext-enable redis \
 && rm -rf /var/lib/apt/lists/*
COPY moodle/php.ini /usr/local/etc/php/conf.d/moodle.ini
RUN git clone --depth 1 --branch ${MOODLE_BRANCH} https://github.com/moodle/moodle.git /var/www/html \
 && chown -R www-data:www-data /var/www/html
WORKDIR /var/www/html
