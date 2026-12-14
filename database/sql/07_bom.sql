-- =====================================================================
-- CyberZone - File 7: COMBO ATO + BOM (02/12/2026)
-- Run order: 01 -> 02 -> 03 -> 05 -> 06 -> 07 -> 04
-- If you re-import 01 + 02 to reset the database, run 05, 06 and this file again.
--
-- Decision Q14 (A, A, A):
--   * products.product_kind: 'Stock' (normal item, has stock) or 'Combo' (assembled to order).
--   * product_components = the BOM (Bill of Materials) of a combo.
--   * A combo has NO stock of its own: stock_qty stays 0 and it never appears in
--     inventory_transactions. When a combo is sold, the application exports each component.
--   * DR005 "Mineral Water 500ml" is renamed "Dasani Water 500ml" (same stock and price).
--   * Gamer Combo (CB001) = 1 NO001 + 1 DR005 + 1 SN001, sale price 35,000 (singles 41,000).
--
-- Only ADDS things (plus one product rename). Safe to run twice.
-- =====================================================================
USE cyberzone;
SET NAMES utf8mb4;

-- 1) Product kind column (added only if missing)
DROP PROCEDURE IF EXISTS cz_add_product_kind;
DELIMITER $$
CREATE PROCEDURE cz_add_product_kind()
BEGIN
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = 'cyberzone' AND TABLE_NAME = 'products' AND COLUMN_NAME = 'product_kind') THEN
    ALTER TABLE products
      ADD COLUMN product_kind ENUM('Stock','Combo') NOT NULL DEFAULT 'Stock' AFTER category_id,
      ADD CONSTRAINT ck_prod_combo_stock CHECK (product_kind = 'Stock' OR stock_qty = 0);
  END IF;
END$$
DELIMITER ;
CALL cz_add_product_kind();
DROP PROCEDURE IF EXISTS cz_add_product_kind;

-- 2) BOM table
CREATE TABLE IF NOT EXISTS product_components (
  combo_id     INT UNSIGNED NOT NULL,
  component_id INT UNSIGNED NOT NULL,
  quantity     INT NOT NULL,
  PRIMARY KEY (combo_id, component_id),
  CONSTRAINT fk_bom_combo FOREIGN KEY (combo_id) REFERENCES products (id),
  CONSTRAINT fk_bom_comp  FOREIGN KEY (component_id) REFERENCES products (id),
  CONSTRAINT ck_bom_qty   CHECK (quantity > 0),
  CONSTRAINT ck_bom_self  CHECK (combo_id <> component_id)
) ENGINE=InnoDB;

-- 3) Database guards (BR09, BR14 still apply):
--    a combo can never get a stock ledger row; only a Combo can have components, only Stock items can be components.
DELIMITER $$
DROP TRIGGER IF EXISTS trg_invtx_bi$$
CREATE TRIGGER trg_invtx_bi BEFORE INSERT ON inventory_transactions FOR EACH ROW
BEGIN
  DECLARE v_stock INT;
  DECLARE v_kind VARCHAR(10);
  SELECT stock_qty, product_kind INTO v_stock, v_kind FROM products WHERE id = NEW.product_id FOR UPDATE;
  IF v_stock IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Product not found';
  END IF;
  IF v_kind = 'Combo' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A combo has no stock: move its components instead';
  END IF;
  IF v_stock + NEW.quantity_change < 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Insufficient stock';
  END IF;
  SET NEW.qty_after = v_stock + NEW.quantity_change;
END$$

DROP TRIGGER IF EXISTS trg_bom_bi$$
CREATE TRIGGER trg_bom_bi BEFORE INSERT ON product_components FOR EACH ROW
BEGIN
  IF (SELECT product_kind FROM products WHERE id = NEW.combo_id) <> 'Combo'
     OR (SELECT product_kind FROM products WHERE id = NEW.component_id) <> 'Stock' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A BOM links a Combo to Stock items only';
  END IF;
END$$
DELIMITER ;

-- 4) Data: rename the water, add the Combos category and the Gamer Combo with its BOM
UPDATE products SET name = 'Dasani Water 500ml' WHERE sku = 'DR005' AND name = 'Mineral Water 500ml';

INSERT INTO categories (name) VALUES ('Combos') ON DUPLICATE KEY UPDATE name = name;

INSERT INTO products (sku, name, category_id, product_kind, unit, cost_price, sale_price, stock_qty, reorder_level, supplier_id)
SELECT 'CB001', 'Gamer Combo (noodles + Dasani + chips)', c.id, 'Combo', 'set', 0, 35000, 0, 0, NULL
FROM categories c WHERE c.name = 'Combos'
ON DUPLICATE KEY UPDATE sku = sku;

INSERT INTO product_components (combo_id, component_id, quantity)
SELECT cb.id, p.id, 1
FROM products cb JOIN products p ON p.sku IN ('NO001', 'DR005', 'SN001')
WHERE cb.sku = 'CB001'
ON DUPLICATE KEY UPDATE quantity = quantity;

-- Check: Gamer Combo and its 3 components (expect 3 rows)
SELECT cb.sku AS combo, cb.sale_price, p.sku AS component, p.name, bc.quantity, p.stock_qty
FROM product_components bc
JOIN products cb ON cb.id = bc.combo_id
JOIN products p ON p.id = bc.component_id
WHERE cb.sku = 'CB001';
