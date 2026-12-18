-- Запуск из корня проекта в локальной MySQL
-- ./vendor/bin/sail mysql < docs/db-audit/debt-chain-balances.sql
-- Одна строка на конечное начисление. При ветвлении не суммировать expected по общему корню.
-- legacy считает счета со старым округлением вдоль пути. Округление счёта не разбивается по строкам.
-- diff > 0 означает превышение фактического остатка над расчётом по цепочке.
WITH RECURSIVE chain AS (
    SELECT c.id root_id, c.id, c.cost + c.cash_rounding - c.paid actual,
           CAST(c.cost + c.cash_rounding - c.paid AS DECIMAL(32,2)) expected,
           0 deviations, IF(i.rounding_payment_id IS NULL AND i.rounding <> 0, 1, 0) legacy
    FROM claims c JOIN invoices i ON i.id = c.invoice_id
    WHERE c.original_claim_id IS NULL
    UNION ALL
    SELECT p.root_id, c.id, c.cost + c.cash_rounding - c.paid, p.expected + c.cash_rounding - c.paid,
           p.deviations + (c.cost <> p.actual), p.legacy + (i.rounding_payment_id IS NULL AND i.rounding <> 0)
    FROM chain p JOIN claims c ON c.original_claim_id = p.id JOIN invoices i ON i.id = c.invoice_id
)
SELECT i.account_id, t.root_id, t.id, i.id invoice_id, i.period_id, i.is_locked, c.is_locked claim_locked,
       t.deviations, t.legacy, t.actual, t.expected, t.actual - t.expected diff,
       IF(i.is_locked, 0, t.actual) open_amount, i.rounding invoice_rounding
FROM chain t JOIN claims c ON c.id = t.id JOIN invoices i ON i.id = c.invoice_id
WHERE t.deviations > 0 AND NOT EXISTS (SELECT 1 FROM claims n WHERE n.original_claim_id = t.id)
ORDER BY i.account_id, t.root_id;
