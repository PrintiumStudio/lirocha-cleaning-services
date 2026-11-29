FROM composer:2.9 AS composerbin
FROM php:8.5-fpm
RUN apt-get update && apt-get install -y --no-install-recommends libonig-dev libzip-dev libcurl4-openssl-dev unzip git && docker-php-ext-install mbstring zip curl && rm -rf /var/lib/apt/lists/*
COPY --from=composerbin /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
WORKDIR /opt/lirocha-mail
COPY backend/composer.* ./
# Until the lock is reviewed and committed, this is provisional. Release gate fails closed.
RUN if [ -f composer.lock ]; then composer install --no-interaction --prefer-dist --no-progress --no-scripts --no-plugins; else composer update --no-interaction --prefer-dist --no-progress --no-scripts --no-plugins; fi
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-lirocha-test.ini
COPY docker/php/start.sh /usr/local/bin/lirocha-test-start
RUN chmod 0755 /usr/local/bin/lirocha-test-start && mkdir -p /var/www/lirocha
ENTRYPOINT ["/usr/local/bin/lirocha-test-start"]
CMD ["php-fpm"]
