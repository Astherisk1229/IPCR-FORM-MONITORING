# Container for Render (or any Docker host). PHP 8.3 with Apache.
FROM php:8.3-apache

# Production PHP settings; curl and openssl (needed for Firestore) are built in.
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && printf 'expose_php=Off\nupload_max_filesize=10M\npost_max_size=12M\n' > "$PHP_INI_DIR/conf.d/ipcr.ini" \
 && a2enmod headers deflate \
 && printf 'ServerTokens Prod\nServerSignature Off\n' > /etc/apache2/conf-enabled/zz-ipcr.conf

COPY . /var/www/html/
RUN rm -rf /var/www/html/data/*.sqlite* \
 && chown -R www-data:www-data /var/www/html/data

# Render sends traffic to $PORT (default 10000).
ENV PORT=10000
CMD sed -i "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf \
 && sed -i "s/<VirtualHost \*:[0-9]*>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-enabled/000-default.conf \
 && exec apache2-foreground
