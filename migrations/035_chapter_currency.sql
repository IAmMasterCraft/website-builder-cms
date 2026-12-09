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

UPDATE payment_items i
   JOIN branches b ON b.id = CAST(i.applies_value AS UNSIGNED)
    SET i.chapter_id = b.id
 WHERE i.applies_to = 'chapter';

-- Every existing item was priced in the site currency.
UPDATE payment_items
   SET currency = COALESCE(
         (SELECT UPPER(JSON_UNQUOTE(JSON_EXTRACT(s.`value`, '$.currency'))) FROM settings s
           WHERE s.`key` = 'payments' AND JSON_VALID(s.`value`) AND JSON_UNQUOTE(JSON_EXTRACT(s.`value`, '$.currency')) REGEXP '^[A-Za-z]{3}$'),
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
