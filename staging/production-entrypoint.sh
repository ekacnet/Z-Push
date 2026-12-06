#!/bin/bash
set -euo pipefail
if [[ -n ${TIMEZONE:-} && -f /usr/share/zoneinfo/$TIMEZONE ]]; then ln -sf /usr/share/zoneinfo/$TIMEZONE /etc/localtime; fi
rm -f /etc/apache2/sites-enabled/*
cp -a /etc/config/apache2 /etc/
cp -a /etc/config/z-push /etc/
# Preserve deployed settings and supply defaults introduced in Z-Push 2.8.
printf '\nif (!defined("ICONV_OPTION")) define("ICONV_OPTION", "");\nif (!defined("DAV_SSL_VERIFY")) define("DAV_SSL_VERIFY", DAV_SSL_VERIFY_AUTO);\n' >> /etc/z-push/config.php
printf '\nif (!defined("IMAP_SEARCH_CHARSET")) define("IMAP_SEARCH_CHARSET", "UTF-8");\nif (!defined("IMAP_RECEIVED")) define("IMAP_RECEIVED", false);\n' >> /etc/z-push/backend_imap_config.php
mkdir -p /var/log/z-push /var/log/apache2 /var/lib/z-push
chown www-data:www-data /var/lib/z-push /var/log/z-push
chown root:adm /var/log/apache2
set +u
source /etc/apache2/envvars
set -u
apache2 -t
exec apache2 "$@"
