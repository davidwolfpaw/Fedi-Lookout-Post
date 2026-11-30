FROM php:8.5-apache AS base

RUN apt-get update \
    && apt-get install -y --no-install-recommends curl libcurl4-openssl-dev libsqlite3-dev unzip \
    && docker-php-ext-install pdo pdo_sqlite curl \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

ENV APACHE_DOCUMENT_ROOT /var/www/html/public

RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' \
    /etc/apache2/sites-available/*.conf \
    /etc/apache2/apache2.conf \
    /etc/apache2/conf-enabled/*.conf

# Runs the test suite against the same base image/PHP version.
FROM base AS test
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY . .
RUN composer install --no-interaction --no-progress \
    && vendor/bin/phpunit

FROM base
COPY . /var/www/html

# Make this step depend on `test` above, so Docker won't build this image if tests failed.
COPY --from=test /var/www/html/phpunit.xml /tmp/.tests-passed

RUN mkdir -p /var/www/html/data \
    && chown -R www-data:www-data /var/www/html/data \
    && chmod +x /var/www/html/docker-entrypoint.sh

ENTRYPOINT ["/var/www/html/docker-entrypoint.sh"]
CMD ["apache2-foreground"]
