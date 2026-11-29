#!/bin/sh
set -eu
# This is a local-only configuration, never a production secret.
if [ -f /test-config/smtp.test.php ]; then
  install -m 0640 -o root -g www-data /test-config/smtp.test.php /opt/lirocha-mail/smtp.php
fi
exec docker-php-entrypoint "$@"
