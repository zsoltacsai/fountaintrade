SELECT COUNT(*) = 0 FROM fountaintrade.migrations
SELECT COUNT(*) FROM posim.sales s LEFT JOIN (SELECT sale_id, COUNT(*) c, SUM(qty * price) t FROM posim.sale_items GROUP BY sale_id) i ON i.sale_id = s.id WHERE i.c IS NULL OR i.c <> s.item_count OR i.t <> s.total
SELECT COUNT(*) FROM (SELECT sale_id, SUM(qty) q FROM posim.sale_items GROUP BY sale_id) a LEFT JOIN (SELECT sale_id, -SUM(qty) q FROM posim.stock_movements GROUP BY sale_id) b ON b.sale_id = a.sale_id WHERE b.q IS NULL OR a.q <> b.q
SELECT COUNT(*) FROM posim.products p LEFT JOIN (SELECT product_id, SUM(qty) q FROM posim.sale_items GROUP BY product_id) i ON i.product_id = p.id WHERE p.stock + COALESCE(i.q, 0) <> p.initial_stock
SELECT COUNT(*) FROM posim.registers r LEFT JOIN (SELECT register_id, COUNT(*) c, MAX(receipt_no) m FROM posim.sales GROUP BY register_id) s ON s.register_id = r.id WHERE r.last_no <> COALESCE(s.c, 0) OR r.last_no <> COALESCE(s.m, 0)
SELECT COUNT(*) FROM posim.stock_movements m LEFT JOIN posim.sales s ON s.id = m.sale_id WHERE s.id IS NULL
