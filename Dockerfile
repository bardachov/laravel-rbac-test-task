# serversideup/php is a maintained PHP image that already ships pdo_mysql, zip
# and Composer, so nothing has to be compiled or installed here.
FROM serversideup/php:8.4-cli

# Dependencies first: this layer is rebuilt only when composer.json or
# composer.lock change, not on every code edit.
COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader

COPY --chown=www-data:www-data . .
RUN cp .env.docker .env \
    && composer dump-autoload --optimize \
    && php artisan key:generate --force

EXPOSE 8000

# PHP's built-in server: fine for a demo, not meant for production.
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
