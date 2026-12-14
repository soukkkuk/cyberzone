-- =====================================================================
-- CyberZone - File 6: SCM EXTENSION (purchase receipt "Ordered" status, 02/12/2026)
-- Run order: 01 -> 02 -> 03 -> 05 -> 06 -> 04
-- If you re-import 01 + 02 to reset the database, run 05 and this file again.
--
-- Decision Q12: a purchase receipt goes
--     Draft (being prepared) -> Ordered (sent to the supplier, waiting for goods)
--     -> Confirmed (goods received, stock increases) ; or Cancelled.
-- "Incoming stock" used by the Inventory Replenishment Planning page
-- = quantities on receipts in status Ordered.
-- Stock still changes ONLY when a receipt is Confirmed (through inventory_transactions).
--
-- Only ADDS things: no table or row is deleted. Safe to run twice.
-- =====================================================================
USE cyberzone;
SET NAMES utf8mb4;

-- 1) New status value (existing rows keep their status)
ALTER TABLE purchase_receipts
  MODIFY COLUMN status ENUM('Draft','Ordered','Confirmed','Cancelled') NOT NULL DEFAULT 'Draft';

-- 2) New columns, added only if missing (MySQL 8.0 has no ADD COLUMN IF NOT EXISTS)
DROP PROCEDURE IF EXISTS cz_add_scm_columns;
DELIMITER $$
CREATE PROCEDURE cz_add_scm_columns()
BEGIN
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = 'cyberzone' AND TABLE_NAME = 'purchase_receipts' AND COLUMN_NAME = 'ordered_at') THEN
    ALTER TABLE purchase_receipts
      ADD COLUMN ordered_by    INT UNSIGNED NULL AFTER created_by,
      ADD COLUMN ordered_at    DATETIME NULL AFTER created_at,
      ADD COLUMN expected_date DATE NULL AFTER ordered_at,
      ADD CONSTRAINT fk_prc_ord FOREIGN KEY (ordered_by) REFERENCES users (id),
      ADD CONSTRAINT ck_prc_ordered CHECK (status IN ('Draft','Cancelled') OR (ordered_by IS NOT NULL AND ordered_at IS NOT NULL));
  END IF;
END$$
DELIMITER ;
CALL cz_add_scm_columns();
DROP PROCEDURE IF EXISTS cz_add_scm_columns;

-- Check: should show the 4 status values and the 3 new columns
SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = 'cyberzone' AND TABLE_NAME = 'purchase_receipts'
  AND COLUMN_NAME IN ('status', 'ordered_by', 'ordered_at', 'expected_date');
