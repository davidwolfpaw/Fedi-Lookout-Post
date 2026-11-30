#!/bin/sh
set -e

# includes/bootstrap.php runs Database::migrate() unconditionally.
# Run it as www-data so the SQLite file (and its -wal/-shm files) stay writable by Apache.
if [ "$(id -u)" = "0" ]; then
	chown -R www-data:www-data /var/www/html/data
	runuser -u www-data -- php -r "require '/var/www/html/includes/bootstrap.php';"
else
	php -r "require '/var/www/html/includes/bootstrap.php';"
fi

exec "$@"
