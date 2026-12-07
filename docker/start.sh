#!/bin/sh
# Start-up on Render: listen on Render's port, create the database tables the
# first time (does nothing if they already exist), then run Apache.
set -e
sed -i "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
php /var/www/app/bin/install.php --if-empty || echo "Database install skipped (check DB_* settings)."
exec apache2-foreground
