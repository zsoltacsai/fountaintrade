SET SESSION sql_log_bin = 0;
CREATE DATABASE IF NOT EXISTS synthetic;
USE synthetic;

CREATE TABLE lt_sales (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    register_no SMALLINT UNSIGNED NOT NULL,
    receipt_no BIGINT UNSIGNED NOT NULL,
    item_count SMALLINT UNSIGNED NOT NULL,
    total BIGINT NOT NULL DEFAULT 0,
    vat_total BIGINT NOT NULL DEFAULT 0,
    payment_method TINYINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    KEY lt_sales_tenant_created (tenant_id, created_at)
);
CREATE TABLE lt_sale_items (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    sale_id BIGINT UNSIGNED NOT NULL,
    product_id BIGINT UNSIGNED NOT NULL,
    quantity DECIMAL(14, 3) NOT NULL,
    unit_price BIGINT UNSIGNED NOT NULL,
    line_total BIGINT NOT NULL,
    vat_amount BIGINT NOT NULL,
    vat_rate SMALLINT UNSIGNED NOT NULL,
    KEY lt_sale_items_tenant_sale (tenant_id, sale_id),
    KEY lt_sale_items_tenant_product (tenant_id, product_id)
);
CREATE TABLE lt_stock_movements (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    product_id BIGINT UNSIGNED NOT NULL,
    location_id SMALLINT UNSIGNED NOT NULL,
    quantity DECIMAL(14, 3) NOT NULL,
    type TINYINT UNSIGNED NOT NULL,
    reference_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    KEY lt_stock_movements_tenant_product_created (tenant_id, product_id, created_at)
);

DELIMITER //
CREATE PROCEDURE generate(IN sales_total INT)
BEGIN
    DECLARE done INT DEFAULT 0;
    DECLARE batch INT DEFAULT 100000;
    DECLARE first_id BIGINT;
    WHILE done < sales_total DO
        SET batch = LEAST(100000, sales_total - done);
        SELECT COALESCE(MAX(id), 0) INTO first_id FROM lt_sales;
        INSERT INTO lt_sales (tenant_id, register_no, receipt_no, item_count, total, vat_total, payment_method, created_at)
            SELECT 1 + (s.seq * 7919) % 500, 1 + s.seq % 4, done + s.seq, 3, 3000 + (s.seq * 31) % 90000, 600 + (s.seq * 17) % 18000,
                   s.seq % 3, '2025-11-28' + INTERVAL ((done + s.seq) * 31536000 DIV sales_total) SECOND
            FROM seq_1_to_100000 s WHERE s.seq <= batch;
        INSERT INTO lt_sale_items (tenant_id, sale_id, product_id, quantity, unit_price, line_total, vat_amount, vat_rate)
            SELECT sa.tenant_id, sa.id, 1 + (sa.id * 104729 + i.seq * 13) % 2050000, 1 + i.seq, 1000 + (sa.id * i.seq) % 9000,
                   (1 + i.seq) * (1000 + (sa.id * i.seq) % 9000), ((1 + i.seq) * (1000 + (sa.id * i.seq) % 9000)) * 27 DIV 127, 2700
            FROM lt_sales sa JOIN seq_1_to_3 i WHERE sa.id > first_id;
        INSERT INTO lt_stock_movements (tenant_id, product_id, location_id, quantity, type, reference_id, created_at)
            SELECT sa.tenant_id, 1 + (sa.id * 104729 + i.seq * 13) % 2050000, 1, -(1 + i.seq), 2, sa.id, sa.created_at
            FROM lt_sales sa JOIN seq_1_to_3 i WHERE sa.id > first_id;
        SET done = done + batch;
    END WHILE;
END//
DELIMITER ;
