-- Addendum G stage 3: currency per national chapter (G9, decision DG8).
--
-- A national chapter may set its own currency (ISO 4217 code; NULL = the
-- site's). State and local chapters use their national chapter's currency.
ALTER TABLE branches
  ADD COLUMN currency CHAR(3) NULL AFTER level;

-- Payment items belong to a chapter (optional; none = the whole site, priced
-- in the site currency) and keep the currency they were priced in. Charges
-- are in their item's currency. Items that applied to "members of a chapter"
-- belong to that chapter.
ALTER TABLE payment_items
  ADD COLUMN chapter_id INT UNSIGNED NULL AFTER applies_value,
  ADD COLUMN currency CHAR(3) NOT NULL DEFAULT '' AFTER amount_minor,
  ADD KEY ix_payment_items_chapter (chapter_id),
  ADD CONSTRAINT fk_payment_items_chapter FOREIGN KEY (chapter_id) REFERENCES branches(id) ON DELETE SET NULL;

-- (Security review 2026-12-10: applies_value also holds membership types and
-- location filters; only digits of a 'chapter' item are ever cast, inside the
-- join, so strict MySQL 8 cannot fail on them. Same result.)
UPDATE payment_items i
   JOIN branches b ON b.id = CAST(IF(i.applies_to = 'chapter' AND i.applies_value REGEXP '^[0-9]+$', i.applies_value, NULL) AS UNSIGNED)
    SET i.chapter_id = b.id;

-- Every existing item was priced in the site currency: site_currency(), i.e.
-- the payments setting when it is three capital letters, else its built-in
-- default NGN (payment_settings()). 037 re-checks the codes in PHP.
UPDATE payment_items
   SET currency = COALESCE(
         (SELECT JSON_UNQUOTE(JSON_EXTRACT(s.`value`, '$.currency')) FROM settings s
           WHERE s.`key` = 'payments' AND JSON_VALID(s.`value`) AND JSON_UNQUOTE(JSON_EXTRACT(s.`value`, '$.currency')) REGEXP '^[A-Za-z]{3}$'
             AND CAST(JSON_UNQUOTE(JSON_EXTRACT(s.`value`, '$.currency')) AS BINARY) = CAST(UPPER(JSON_UNQUOTE(JSON_EXTRACT(s.`value`, '$.currency'))) AS BINARY)),
         'NGN')
 WHERE currency = '';

-- The chapter a payment record was priced for: its item's chapter, or for
-- "Other" payments the member's chapter when it was reported. Used for the
-- chapter currency lock and for chapter admins' scope.
ALTER TABLE payments
  ADD COLUMN chapter_id INT UNSIGNED NULL AFTER currency,
  ADD KEY ix_payments_chapter (chapter_id),
  ADD CONSTRAINT fk_payments_chapter FOREIGN KEY (chapter_id) REFERENCES branches(id) ON DELETE SET NULL;

UPDATE payments p JOIN payment_items i ON i.id = p.item_id
   SET p.chapter_id = i.chapter_id
 WHERE i.chapter_id IS NOT NULL;
