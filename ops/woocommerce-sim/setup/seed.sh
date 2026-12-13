#!/bin/sh
set -eu

wp option update woocommerce_currency HUF
wp option update woocommerce_price_num_decimals 0
wp option update woocommerce_prices_include_tax yes
wp option update woocommerce_calc_taxes yes
wp option update woocommerce_manage_stock yes
wp option update woocommerce_default_country HU
wp option update woocommerce_store_address "Sim utca 1"
wp option update woocommerce_store_city Budapest
wp option update woocommerce_store_postcode 1011

wp eval-file /setup/seed.php
