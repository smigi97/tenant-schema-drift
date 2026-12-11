FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --ignore-platform-reqs \
 && composer dump-autoload --no-dev --optimize

FROM php:8.4-cli-alpine
RUN docker-php-ext-install pdo_mysql
WORKDIR /app
COPY --from=vendor /app/vendor ./vendor
COPY src ./src
COPY bin ./bin
USER nobody
ENTRYPOINT ["php", "bin/schema-drift"]
CMD ["--help"]
