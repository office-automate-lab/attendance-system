FROM php:8.3-apache

# 拡張: pdo_mysql (DB) / zip (Composer)
# git の safe.directory: ホストからマウントしたフォルダーの所有者が違っても composer が警告を出さないようにする
RUN apt-get update \
 && apt-get install -y --no-install-recommends libzip-dev unzip git default-mysql-client \
 && docker-php-ext-install -j"$(nproc)" pdo_mysql zip \
 && a2enmod headers \
 && git config --system --add safe.directory /var/www/html \
 && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
 && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
 && printf 'ServerTokens Prod\nServerSignature Off\n' > /etc/apache2/conf-enabled/zz-security.conf

COPY apache-app.conf /etc/apache2/conf-enabled/app.conf
COPY php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY entrypoint.sh /usr/local/bin/app-entrypoint
RUN chmod +x /usr/local/bin/app-entrypoint

WORKDIR /var/www/html
ENTRYPOINT ["app-entrypoint"]
CMD ["apache2-foreground"]
