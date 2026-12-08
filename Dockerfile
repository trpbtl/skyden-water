# ---------------------------------------------------------------
# Skyden on Render: PHP 8.3 + Apache.
# Only /public is served; src/, templates/, sql/ and bin/ sit
# outside the web root, so they can never be opened in a browser.
# ---------------------------------------------------------------
FROM php:8.3-apache

# MySQL driver (Aiven) + modules for clean URLs, headers and caching.
RUN docker-php-ext-install pdo_mysql \
 && a2enmod rewrite headers expires \
 && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

# PHP settings: hide version, limit uploads to product-photo size.
RUN { \
      echo 'expose_php = Off'; \
      echo 'display_errors = Off'; \
      echo 'log_errors = On'; \
      echo 'upload_max_filesize = 2M'; \
      echo 'post_max_size = 3M'; \
      echo 'session.cookie_httponly = 1'; \
      echo 'session.use_strict_mode = 1'; \
    } > "$PHP_INI_DIR/conf.d/skyden.ini"

COPY docker/apache-site.conf /etc/apache2/sites-available/000-default.conf
RUN echo 'ServerTokens Prod' >> /etc/apache2/conf-available/security.conf \
 && echo 'ServerSignature Off' >> /etc/apache2/conf-available/security.conf

WORKDIR /var/www/app
COPY . /var/www/app
RUN rm -f config.local.php && chown -R www-data:www-data /var/www/app && sed -i 's/\r$//' docker/start.sh && chmod +x docker/start.sh

# Render tells the app which port to use through $PORT.
ENV PORT=10000
EXPOSE 10000
CMD ["docker/start.sh"]
