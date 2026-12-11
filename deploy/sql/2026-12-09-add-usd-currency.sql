-- Kirb Gebeya: add US Dollar as a second shopper currency (2026-12-09)
-- Prices stay stored in birr; shoppers can switch the header currency menu to USD.
--
-- Rates are written against the US dollar (USD = 1), which is how the code reads them:
-- it only ever uses the ratio of two rates. 162 = official NBE birr rate in early
-- December 2026. Update it over time in Admin > Setup & Configurations > Currency.
-- Safe to run more than once. After importing run: php artisan cache:clear
--
-- Rollback:
--   UPDATE currencies c JOIN currencies_backup_20261209 b ON b.id = c.id
--     SET c.exchange_rate = b.exchange_rate, c.status = b.status;

CREATE TABLE IF NOT EXISTS currencies_backup_20261209 AS SELECT * FROM currencies;

UPDATE currencies SET exchange_rate = 162, updated_at = NOW() WHERE code = 'ETB';

-- Turn on the existing USD row, or create it if this database has none
UPDATE currencies SET status = 1, exchange_rate = 1, updated_at = NOW() WHERE code = 'USD';
INSERT INTO currencies (name, symbol, exchange_rate, status, code, created_at, updated_at)
SELECT 'U.S. Dollar', '$', 1, 1, 'USD', NOW(), NOW() FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM currencies WHERE code = 'USD');
