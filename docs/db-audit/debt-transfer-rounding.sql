-- ./vendor/bin/sail mysql < docs/db-audit/debt-transfer-rounding.sql
-- Сравниваем каждый перенос с остатком непосредственно перед ним.
-- Формула количества из ClosePeriodCommand до bd428755 при положительном тарифе.
WITH allocations AS (
    SELECT claim_id, SUM(amount) amount
    FROM billing_allocations
    WHERE reversed_at IS NULL
    GROUP BY claim_id
), transfers AS (
    SELECT i.period_id, p.paid, COALESCE(a.amount, 0) allocated,
           p.cost + p.cash_rounding - p.paid balance_before,
           p.tariff old_tariff, c.tariff, c.quantity, c.cost,
           IF(i.rounding_payment_id IS NULL, i.rounding, 0) legacy_rounding
    FROM claims p
    JOIN claims c ON c.original_claim_id = p.id
    JOIN invoices i ON i.id = p.invoice_id
    LEFT JOIN allocations a ON a.claim_id = p.id
), deviations AS (
    SELECT *, cost - balance_before diff,
           ROUND(balance_before / NULLIF(old_tariff, 0), 2) old_quantity
    FROM transfers WHERE cost <> balance_before
)
SELECT period_id, COUNT(*) deviations,
       SUM(paid = allocated) paid_matches,
       SUM(diff = legacy_rounding) invoice_rounding_matches,
       SUM(old_tariff > 0 AND tariff = old_tariff AND quantity = old_quantity
           AND cost = ROUND(old_quantity * old_tariff, 2)) quantity_rounding_matches,
       SUM(GREATEST(diff, 0)) excess, SUM(LEAST(diff, 0)) shortfall, SUM(ABS(diff)) absolute_total
FROM deviations GROUP BY period_id WITH ROLLUP;
