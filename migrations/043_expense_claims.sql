-- Addendum H stage 4: expense claims (H6).

-- A claim from an Officer, an admin or (when the owner allows it) a group
-- account. The total is the sum of the line items, computed on the server
-- in minor units of the claim's currency (the chapter's, G9; the site's
-- for no chapter), kept with the row. Bank details are sealed (libsodium,
-- secret_seal()) in one column, shown only to the claimant and the admins
-- who handle the claim, and set to NULL (bank_blanked_at) once the claim
-- is declined or withdrawn, or a set number of days after it is paid.
-- user_id: the claimant; paid claims outlive the claimant's account
-- (user_id NULL, claimant_name kept as the organisation's record); every
-- other claim is deleted with the account (expenses_account_purge()).
CREATE TABLE expense_claims (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  claimant_name VARCHAR(160) NOT NULL DEFAULT '',
  claimant_kind ENUM('officer','staff','group') NOT NULL,
  chapter_id INT UNSIGNED NULL,
  title VARCHAR(200) NOT NULL,
  details TEXT NOT NULL,
  currency CHAR(3) NOT NULL,
  total_minor BIGINT NOT NULL DEFAULT 0,
  bank_sealed TEXT NULL,
  bank_blanked_at DATETIME NULL,
  status ENUM('submitted','queried','approved','paid','declined','withdrawn') NOT NULL DEFAULT 'submitted',
  admin_note VARCHAR(1000) NOT NULL DEFAULT '',
  approved_by INT UNSIGNED NULL,
  approved_at DATETIME NULL,
  paid_on DATE NULL,
  payment_reference VARCHAR(120) NOT NULL DEFAULT '',
  paid_by INT UNSIGNED NULL,
  paid_at DATETIME NULL,
  decided_by INT UNSIGNED NULL,
  decided_at DATETIME NULL,
  submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY ix_expense_claims_user (user_id, created_at),
  KEY ix_expense_claims_status (status, created_at),
  KEY ix_expense_claims_chapter (chapter_id, status),
  KEY ix_expense_claims_paid (status, paid_on),
  CONSTRAINT fk_expense_claims_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_expense_claims_chapter FOREIGN KEY (chapter_id) REFERENCES branches(id) ON DELETE SET NULL,
  CONSTRAINT fk_expense_claims_approver FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_expense_claims_payer FOREIGN KEY (paid_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_expense_claims_decider FOREIGN KEY (decided_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The claim's lines: unit cost in minor units, a quantity with up to two
-- decimals, and the line total computed on the server.
CREATE TABLE expense_claim_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  claim_id INT UNSIGNED NOT NULL,
  description VARCHAR(300) NOT NULL,
  unit_minor BIGINT NOT NULL,
  quantity DECIMAL(10,2) NOT NULL,
  total_minor BIGINT NOT NULL,
  sort INT NOT NULL DEFAULT 0,
  KEY ix_expense_claim_items_claim (claim_id, sort),
  CONSTRAINT fk_expense_claim_items_claim FOREIGN KEY (claim_id) REFERENCES expense_claims(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
