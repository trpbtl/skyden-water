#!/bin/sh
# Start-up on Render: listen on Render's port, create the database tables the
# first time (does nothing if they already exist), then run Apache.
set -e
sed -i "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
php /var/www/app/bin/install.php --if-empty || echo "Database install skipped (check DB_* settings)."
php /var/www/app/bin/migrate.php || echo "Database update skipped."
php /var/www/app/bin/sync_catalog.php || echo "Brand update skipped."
php /var/www/app/bin/sync_photos.php || echo "Photo update skipped."
php /var/www/app/bin/demo_stock.php || echo "Demo stock skipped."
exec apache2-foreground
