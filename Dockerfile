# Imagen para publicar Gota Cero en Render (PHP 8.2 + Apache)
FROM php:8.2-apache

# Extensión para conectarse a MySQL / TiDB con PDO
RUN docker-php-ext-install pdo_mysql

# Configuración de PHP para producción (no mostrar errores al usuario)
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && { echo "upload_max_filesize = 2M"; echo "post_max_size = 4M"; echo "expose_php = Off"; } > "$PHP_INI_DIR/conf.d/gotacero.ini"

# Render indica el puerto en la variable PORT (por defecto 10000)
ENV PORT=10000
RUN sed -i 's/Listen 80/Listen ${PORT}/' /etc/apache2/ports.conf \
    && sed -i 's/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/' /etc/apache2/sites-available/000-default.conf \
    && sed -ri 's!<Directory /var/www/>!<Directory /var/www/>\n\tOptions -Indexes!' /etc/apache2/apache2.conf \
    && sed -ri '/<Directory \/var\/www\/>/,/<\/Directory>/ s/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf \
    && echo "ServerTokens Prod" >> /etc/apache2/apache2.conf \
    && echo "ServerSignature Off" >> /etc/apache2/apache2.conf

# Código de la aplicación
COPY . /var/www/html/
RUN chown -R www-data:www-data /var/www/html

EXPOSE 10000
