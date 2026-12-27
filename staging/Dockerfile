FROM debian:trixie-slim
RUN apt-get update && DEBIAN_FRONTEND=noninteractive apt-get -y --with-new-pkgs upgrade && DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends \
    apache2 ca-certificates openssl curl libapache2-mod-php8.4 php8.4-cli php8.4-curl \
    php8.4-mbstring php8.4-xml php8.4-intl php8.4-ldap php8.4-soap php8.4-sqlite3 \
    && rm -rf /var/lib/apt/lists/*
COPY src/ /opt/z-push/
COPY staging/activesync.conf /etc/apache2/conf-available/zpush-test.conf
RUN install -d -o www-data -g www-data -m 0750 /var/lib/z-push /var/log/z-push \
    && sed -i "s/define('BACKEND_PROVIDER', '');/define('BACKEND_PROVIDER', 'BackendIMAP');/" /opt/z-push/config.php \
    && sed -i "s/define('TIMEZONE', '');/define('TIMEZONE', 'UTC');/" /opt/z-push/config.php \
    && a2enmod ssl \
    && a2enconf zpush-test && a2dissite 000-default \
    && install -d -m 0755 /run/apache2 \
    && php -r 'if (extension_loaded("imap")) exit(1); require "/opt/z-push/backend/imap/php-imap2/php-imap2.php"; exit(function_exists("imap_open") ? 0 : 1);'
EXPOSE 443
CMD ["/usr/sbin/apache2ctl","-D","FOREGROUND"]
