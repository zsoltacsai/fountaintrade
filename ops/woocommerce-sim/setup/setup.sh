#!/bin/sh
set -eu

cd /var/www/html

wp() { command wp --path=/var/www/html "$@"; }

until wp db check >/dev/null 2>&1; do sleep 2; done

if ! wp core is-installed 2>/dev/null; then
    wp core install --url="$SIM_SITE_URL" --title="Sim shop" --admin_user=simadmin --admin_password=sim-only-admin-password --admin_email=admin@example.invalid --skip-email
fi

wp option update home "$SIM_SITE_URL"
wp option update siteurl "$SIM_SITE_URL"
wp option update timezone_string Europe/Budapest
wp rewrite structure '/%postname%/' --hard

if ! wp plugin is-installed woocommerce; then
    wp plugin install "woocommerce" --version="$SIM_WOOCOMMERCE_VERSION" --activate
else
    wp plugin activate woocommerce
fi

sh /setup/seed.sh

touch /output/ready
