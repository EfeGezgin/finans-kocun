# İnternette (ör. Render) çalıştırmak için. XAMPP'ta kullanılmaz.
FROM php:8.2-apache
RUN a2enmod rewrite \
    && groupadd -g 1000 gizli && usermod -aG gizli www-data
COPY . /var/www/html/
RUN rm -f /var/www/html/Dockerfile /var/www/html/*aktarim.json && chown -R www-data:www-data /var/www/html/veri
# Sunucu hangi portu verirse Apache o portu dinler
CMD ["sh", "-c", "sed -i \"s/^Listen .*/Listen ${PORT:-80}/\" /etc/apache2/ports.conf && sed -i \"s/:80>/:${PORT:-80}>/\" /etc/apache2/sites-enabled/000-default.conf && exec apache2-foreground"]
