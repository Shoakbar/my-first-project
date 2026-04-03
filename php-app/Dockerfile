FROM php:8.3-apache

# Apache mod_rewrite yoqish (URL routing uchun)
RUN a2enmod rewrite

# Apache config - barcha URL larni index.php ga yo'naltirish
RUN echo '<Directory /var/www/html>\n\
    AllowOverride All\n\
    RewriteEngine On\n\
    RewriteCond %{REQUEST_FILENAME} !-f\n\
    RewriteRule ^(.*)$ /index.php [L,QSA]\n\
</Directory>' > /etc/apache2/conf-available/rewrite.conf \
    && a2enconf rewrite

# Log papkasini yaratish
RUN mkdir -p /var/log/app && chmod 777 /var/log/app

# Ilovani nusxalash
COPY index.php /var/www/html/index.php

EXPOSE 80
