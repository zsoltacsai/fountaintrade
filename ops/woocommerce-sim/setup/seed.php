<?php

declare(strict_types=1);

if (get_option('sim_seeded') === 'yes') {
    return;
}

global $wpdb;

$wpdb->insert($wpdb->prefix.'woocommerce_tax_rates', [
    'tax_rate_country' => 'HU',
    'tax_rate_state' => '',
    'tax_rate' => '27.0000',
    'tax_rate_name' => 'AFA',
    'tax_rate_priority' => 1,
    'tax_rate_compound' => 0,
    'tax_rate_shipping' => 1,
    'tax_rate_order' => 1,
    'tax_rate_class' => '',
]);

$simple = new WC_Product_Simple;
$simple->set_name('Sim simple product');
$simple->set_sku('SIM-001');
$simple->set_regular_price('1270');
$simple->set_manage_stock(true);
$simple->set_stock_quantity(10);
$simple->save();

$unmanaged = new WC_Product_Simple;
$unmanaged->set_name('Sim unmanaged stock product');
$unmanaged->set_sku('SIM-002');
$unmanaged->set_regular_price('2540');
$unmanaged->set_manage_stock(false);
$unmanaged->set_stock_status('instock');
$unmanaged->save();

$onSale = new WC_Product_Simple;
$onSale->set_name('Sim product on sale');
$onSale->set_sku('SIM-003');
$onSale->set_regular_price('5080');
$onSale->set_sale_price('3810');
$onSale->set_manage_stock(true);
$onSale->set_stock_quantity(5);
$onSale->save();

$variable = new WC_Product_Variable;
$variable->set_name('Sim variable product');
$variable->set_sku('SIM-VAR');
$attribute = new WC_Product_Attribute;
$attribute->set_name('Size');
$attribute->set_options(['S', 'M']);
$attribute->set_visible(true);
$attribute->set_variation(true);
$variable->set_attributes([$attribute]);
$variable->save();

foreach (['S' => 7, 'M' => 3] as $size => $stock) {
    $variation = new WC_Product_Variation;
    $variation->set_parent_id($variable->get_id());
    $variation->set_attributes(['size' => $size]);
    $variation->set_sku('SIM-VAR-'.$size);
    $variation->set_regular_price('3175');
    $variation->set_manage_stock(true);
    $variation->set_stock_quantity($stock);
    $variation->save();
}

WC_Product_Variable::sync($variable->get_id());

$customer = new WC_Customer;
$customer->set_email('buyer@example.invalid');
$customer->set_first_name('Sim');
$customer->set_last_name('Buyer');
$customer->set_username('simbuyer');
$customer->set_password('sim-only-buyer-password');
$customer->save();

$address = [
    'first_name' => 'Sim',
    'last_name' => 'Buyer',
    'email' => 'buyer@example.invalid',
    'phone' => '+3600000000',
    'address_1' => 'Sim utca 2',
    'city' => 'Budapest',
    'postcode' => '1011',
    'country' => 'HU',
];

$order = wc_create_order(['customer_id' => $customer->get_id(), 'status' => 'pending']);
$order->add_product(wc_get_product(wc_get_product_id_by_sku('SIM-001')), 2);
$order->add_product(wc_get_product(wc_get_product_id_by_sku('SIM-VAR-S')), 1);

$shipping = new WC_Order_Item_Shipping;
$shipping->set_method_title('Flat rate');
$shipping->set_method_id('flat_rate');
$shipping->set_total('1000');
$order->add_item($shipping);

$fee = new WC_Order_Item_Fee;
$fee->set_name('Handling fee');
$fee->set_total('500');
$fee->set_tax_status('taxable');
$order->add_item($fee);

$order->set_address($address, 'billing');
$order->set_address($address, 'shipping');
$order->set_customer_note('Sim note');
$order->calculate_totals(true);
$order->set_status('processing');
$order->save();

update_option('sim_seeded', 'yes');

$keys = [];

foreach (['read' => 'read', 'write' => 'write', 'read_write' => 'read_write'] as $label => $permissions) {
    $consumerKey = 'ck_'.wc_rand_hash();
    $consumerSecret = 'cs_'.wc_rand_hash();

    $wpdb->insert($wpdb->prefix.'woocommerce_api_keys', [
        'user_id' => 1,
        'description' => 'sim '.$label,
        'permissions' => $permissions,
        'consumer_key' => wc_api_hash($consumerKey),
        'consumer_secret' => $consumerSecret,
        'truncated_key' => substr($consumerKey, -7),
    ]);

    $keys[$label] = ['key' => $consumerKey, 'secret' => $consumerSecret];
}

file_put_contents('/output/keys.json', json_encode($keys, JSON_PRETTY_PRINT));
