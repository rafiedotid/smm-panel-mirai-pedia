-- ---------------------------------------------------------------
-- Backfill accounting_ledgers untuk order yang tidak punya entri
-- (order dibuat sebelum fitur akuntansi ada).
-- Aman dijalankan ulang: hanya insert untuk order yang belum ada.
-- ---------------------------------------------------------------

INSERT INTO accounting_ledgers (type, amount, description, reference_id, created_at)
SELECT 'order_revenue', o.price, CONCAT('Order #', o.id), o.id, o.created_at
FROM orders o
LEFT JOIN accounting_ledgers l ON l.reference_id = o.id AND l.type = 'order_revenue'
WHERE l.id IS NULL;

INSERT INTO accounting_ledgers (type, amount, description, reference_id, created_at)
SELECT 'provider_cost', -o.provider_cost, CONCAT('Provider cost Order #', o.id), o.id, o.created_at
FROM orders o
LEFT JOIN accounting_ledgers l ON l.reference_id = o.id AND l.type = 'provider_cost'
WHERE l.id IS NULL;
