CREATE DATABASE IF NOT EXISTS posim;
USE posim;

CREATE TABLE control (id TINYINT PRIMARY KEY, stop TINYINT NOT NULL);
CREATE TABLE registers (id INT PRIMARY KEY, last_no INT NOT NULL);
CREATE TABLE products (id INT PRIMARY KEY, stock INT NOT NULL, initial_stock INT NOT NULL, price INT NOT NULL);
CREATE TABLE sales (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    register_id INT NOT NULL,
    receipt_no INT NOT NULL,
    item_count INT NOT NULL,
    total INT NOT NULL,
    created_at DATETIME(6) NOT NULL,
    UNIQUE KEY sales_register_receipt (register_id, receipt_no),
    KEY sales_created_at (created_at)
);
CREATE TABLE sale_items (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    sale_id BIGINT NOT NULL,
    product_id INT NOT NULL,
    qty INT NOT NULL,
    price INT NOT NULL,
    KEY sale_items_sale (sale_id),
    KEY sale_items_product (product_id)
);
CREATE TABLE stock_movements (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    sale_id BIGINT NOT NULL,
    qty INT NOT NULL,
    KEY stock_movements_sale (sale_id)
);
CREATE TABLE notes (id INT AUTO_INCREMENT PRIMARY KEY, label VARCHAR(32) NOT NULL, created_at DATETIME(6) NOT NULL);

INSERT INTO control VALUES (1, 0);
INSERT INTO registers SELECT seq, 0 FROM seq_1_to_8;
INSERT INTO products SELECT seq, 1000000, 1000000, 100 + seq FROM seq_1_to_200;

DELIMITER //
CREATE PROCEDURE sell(IN r INT, IN p1 INT, IN p2 INT, IN q1 INT, IN q2 INT)
BEGIN
    DECLARE n INT;
    DECLARE s BIGINT;
    DECLARE price1 INT;
    DECLARE price2 INT;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;
    SELECT last_no + 1 INTO n FROM registers WHERE id = r FOR UPDATE;
    UPDATE registers SET last_no = n WHERE id = r;
    UPDATE products SET stock = stock - q1 WHERE id = p1;
    UPDATE products SET stock = stock - q2 WHERE id = p2;
    SELECT price INTO price1 FROM products WHERE id = p1;
    SELECT price INTO price2 FROM products WHERE id = p2;
    INSERT INTO sales (register_id, receipt_no, item_count, total, created_at)
        VALUES (r, n, 2, q1 * price1 + q2 * price2, NOW(6));
    SET s = LAST_INSERT_ID();
    INSERT INTO sale_items (sale_id, product_id, qty, price) VALUES (s, p1, q1, price1), (s, p2, q2, price2);
    INSERT INTO stock_movements (product_id, sale_id, qty) VALUES (p1, s, -q1), (p2, s, -q2);
    COMMIT;
END//

CREATE PROCEDURE run()
BEGIN
    DECLARE p INT;
    WHILE (SELECT stop FROM control WHERE id = 1) = 0 DO
        SET p = 1 + FLOOR(RAND() * 199);
        CALL sell(1 + FLOOR(RAND() * 8), p, p + 1 + FLOOR(RAND() * (200 - p)), 1 + FLOOR(RAND() * 3), 1 + FLOOR(RAND() * 3));
    END WHILE;
END//
DELIMITER ;
