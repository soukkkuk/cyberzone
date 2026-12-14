-- =====================================================================
-- CyberZone - File 3/4: TRIGGERS (data integrity guards)
-- Run AFTER 01_schema.sql and 02_seed.sql.
-- In phpMyAdmin: Import tab -> choose this file -> Go (phpMyAdmin understands DELIMITER).
-- From a terminal:  C:\xampp\mysql\bin\mysql.exe -u root -p cyberzone < 03_triggers.sql
--
-- IDEA: balances (wallet, stock) are only changed by inserting a ledger row
--       (wallet_transactions / inventory_transactions). The trigger then updates the balance.
--       So a balance can never change without a history row, and can never go negative.
-- Business rules covered: BR01 BR02 BR04 BR06 BR08 BR09 BR10 BR12 BR13 BR14
-- =====================================================================
USE cyberzone;
SET NAMES utf8mb4;

DELIMITER $$

-- ---------------------------------------------------------------------
-- CRM: every new customer gets a wallet
-- ---------------------------------------------------------------------
DROP TRIGGER IF EXISTS trg_customers_ai$$
CREATE TRIGGER trg_customers_ai AFTER INSERT ON customers FOR EACH ROW
BEGIN
  INSERT INTO wallets (customer_id, balance) VALUES (NEW.id, 0);
END$$

-- ---------------------------------------------------------------------
-- CRM: wallet ledger (BR06, BR14)
-- ---------------------------------------------------------------------
DROP TRIGGER IF EXISTS trg_wtx_bi$$
CREATE TRIGGER trg_wtx_bi BEFORE INSERT ON wallet_transactions FOR EACH ROW
BEGIN
  DECLARE v_balance BIGINT;
  SELECT balance INTO v_balance FROM wallets WHERE customer_id = NEW.customer_id FOR UPDATE;
  IF v_balance IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Wallet not found for this customer';
  END IF;
  IF v_balance + NEW.amount < 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Insufficient wallet balance';
  END IF;
  SET NEW.balance_after = v_balance + NEW.amount;
END$$

DROP TRIGGER IF EXISTS trg_wtx_ai$$
CREATE TRIGGER trg_wtx_ai AFTER INSERT ON wallet_transactions FOR EACH ROW
BEGIN
  SET @cz_ledger_update = 1;
  UPDATE wallets SET balance = NEW.balance_after WHERE customer_id = NEW.customer_id;
  SET @cz_ledger_update = 0;
  IF NEW.txn_type IN ('TopUpOnline', 'TopUpCash') THEN
    UPDATE customers SET total_topup = total_topup + NEW.amount WHERE id = NEW.customer_id;
  END IF;
END$$

DROP TRIGGER IF EXISTS trg_wtx_bu$$
CREATE TRIGGER trg_wtx_bu BEFORE UPDATE ON wallet_transactions FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Wallet transactions cannot be changed';
END$$

DROP TRIGGER IF EXISTS trg_wtx_bd$$
CREATE TRIGGER trg_wtx_bd BEFORE DELETE ON wallet_transactions FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Wallet transactions cannot be deleted';
END$$

DROP TRIGGER IF EXISTS trg_wallets_bu$$
CREATE TRIGGER trg_wallets_bu BEFORE UPDATE ON wallets FOR EACH ROW
BEGIN
  IF NEW.balance <> OLD.balance AND IFNULL(@cz_ledger_update, 0) <> 1 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Wallet balance can only change through wallet_transactions';
  END IF;
END$$

-- ---------------------------------------------------------------------
-- SCM: stock ledger (BR09, BR14)
-- ---------------------------------------------------------------------
DROP TRIGGER IF EXISTS trg_invtx_bi$$
CREATE TRIGGER trg_invtx_bi BEFORE INSERT ON inventory_transactions FOR EACH ROW
BEGIN
  DECLARE v_stock INT;
  SELECT stock_qty INTO v_stock FROM products WHERE id = NEW.product_id FOR UPDATE;
  IF v_stock IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Product not found';
  END IF;
  IF v_stock + NEW.quantity_change < 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Insufficient stock';
  END IF;
  SET NEW.qty_after = v_stock + NEW.quantity_change;
END$$

DROP TRIGGER IF EXISTS trg_invtx_ai$$
CREATE TRIGGER trg_invtx_ai AFTER INSERT ON inventory_transactions FOR EACH ROW
BEGIN
  SET @cz_ledger_update = 1;
  UPDATE products SET stock_qty = NEW.qty_after WHERE id = NEW.product_id;
  SET @cz_ledger_update = 0;
END$$

DROP TRIGGER IF EXISTS trg_invtx_bu$$
CREATE TRIGGER trg_invtx_bu BEFORE UPDATE ON inventory_transactions FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Inventory transactions cannot be changed';
END$$

DROP TRIGGER IF EXISTS trg_invtx_bd$$
CREATE TRIGGER trg_invtx_bd BEFORE DELETE ON inventory_transactions FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Inventory transactions cannot be deleted';
END$$

DROP TRIGGER IF EXISTS trg_products_bu$$
CREATE TRIGGER trg_products_bu BEFORE UPDATE ON products FOR EACH ROW
BEGIN
  IF NEW.stock_qty <> OLD.stock_qty AND IFNULL(@cz_ledger_update, 0) <> 1 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Stock can only change through inventory_transactions';
  END IF;
END$$

-- ---------------------------------------------------------------------
-- Payments and invoices (BR12, BR14)
-- ---------------------------------------------------------------------
DROP TRIGGER IF EXISTS trg_payments_bi$$
CREATE TRIGGER trg_payments_bi BEFORE INSERT ON payments FOR EACH ROW
BEGIN
  DECLARE v_status VARCHAR(20);
  DECLARE v_total BIGINT;
  DECLARE v_paid BIGINT;
  SELECT status, total_amount, paid_amount INTO v_status, v_total, v_paid
    FROM invoices WHERE id = NEW.invoice_id FOR UPDATE;
  IF v_status IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invoice not found';
  END IF;
  IF v_status IN ('Paid', 'Cancelled') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invoice is already paid or cancelled';
  END IF;
  IF NEW.purpose = 'ComboPrepaid' AND v_status <> 'Open' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Combo prepayment is only allowed while the session is open';
  END IF;
  IF NEW.purpose = 'InvoicePayment' AND v_status = 'Open' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Session still running: end the session before paying the invoice';
  END IF;
  IF v_paid + NEW.amount > v_total THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Payment exceeds the invoice total';
  END IF;
END$$

-- NOTE: MySQL runs SET assignments from left to right, so paid_at and status are
-- computed first (with the OLD paid_amount) and paid_amount is increased last.
DROP TRIGGER IF EXISTS trg_payments_ai$$
CREATE TRIGGER trg_payments_ai AFTER INSERT ON payments FOR EACH ROW
BEGIN
  UPDATE invoices
     SET paid_at = IF(status = 'Unpaid' AND paid_amount + NEW.amount = total_amount, NEW.paid_at, paid_at),
         status = IF(status = 'Unpaid' AND paid_amount + NEW.amount = total_amount, 'Paid', status),
         paid_amount = paid_amount + NEW.amount
   WHERE id = NEW.invoice_id;
END$$

DROP TRIGGER IF EXISTS trg_payments_bu$$
CREATE TRIGGER trg_payments_bu BEFORE UPDATE ON payments FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Payments cannot be changed';
END$$

DROP TRIGGER IF EXISTS trg_payments_bd$$
CREATE TRIGGER trg_payments_bd BEFORE DELETE ON payments FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Payments cannot be deleted';
END$$

DROP TRIGGER IF EXISTS trg_invoices_bu$$
CREATE TRIGGER trg_invoices_bu BEFORE UPDATE ON invoices FOR EACH ROW
BEGIN
  IF OLD.status IN ('Paid', 'Cancelled') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Paid or cancelled invoices cannot be modified';
  END IF;
  IF NEW.status = 'Cancelled' AND OLD.paid_amount > 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'An invoice with payments cannot be cancelled';
  END IF;
  -- session ended and the prepaid combo already covers everything: close the invoice right away
  IF OLD.status = 'Open' AND NEW.status = 'Unpaid' AND NEW.paid_amount = NEW.total_amount THEN
    SET NEW.status = 'Paid';
    SET NEW.paid_at = NOW();
  END IF;
END$$

DROP TRIGGER IF EXISTS trg_invoices_bd$$
CREATE TRIGGER trg_invoices_bd BEFORE DELETE ON invoices FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invoices cannot be deleted';
END$$

-- ---------------------------------------------------------------------
-- Orders (BR08)
-- ---------------------------------------------------------------------
DROP TRIGGER IF EXISTS trg_orders_bu$$
CREATE TRIGGER trg_orders_bu BEFORE UPDATE ON orders FOR EACH ROW
BEGIN
  IF OLD.status IN ('Completed', 'Cancelled') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Completed or cancelled orders cannot be modified';
  END IF;
END$$

DROP TRIGGER IF EXISTS trg_orders_bd$$
CREATE TRIGGER trg_orders_bd BEFORE DELETE ON orders FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Orders cannot be deleted';
END$$

DROP TRIGGER IF EXISTS trg_od_bi$$
CREATE TRIGGER trg_od_bi BEFORE INSERT ON order_details FOR EACH ROW
BEGIN
  DECLARE v_status VARCHAR(20);
  SELECT status INTO v_status FROM orders WHERE id = NEW.order_id;
  IF v_status IN ('Completed', 'Cancelled') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cannot add items to a completed or cancelled order';
  END IF;
END$$

DROP TRIGGER IF EXISTS trg_od_bu$$
CREATE TRIGGER trg_od_bu BEFORE UPDATE ON order_details FOR EACH ROW
BEGIN
  DECLARE v_status VARCHAR(20);
  SELECT status INTO v_status FROM orders WHERE id = OLD.order_id;
  IF v_status IN ('Completed', 'Cancelled') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cannot change items of a completed or cancelled order';
  END IF;
END$$

DROP TRIGGER IF EXISTS trg_od_bd$$
CREATE TRIGGER trg_od_bd BEFORE DELETE ON order_details FOR EACH ROW
BEGIN
  DECLARE v_status VARCHAR(20);
  SELECT status INTO v_status FROM orders WHERE id = OLD.order_id;
  IF v_status IN ('Completed', 'Cancelled') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cannot remove items of a completed or cancelled order';
  END IF;
END$$

-- ---------------------------------------------------------------------
-- HRM: confirmed payroll is locked (BR10, BR14)
-- ---------------------------------------------------------------------
DROP TRIGGER IF EXISTS trg_payrolls_bu$$
CREATE TRIGGER trg_payrolls_bu BEFORE UPDATE ON payrolls FOR EACH ROW
BEGIN
  IF OLD.status = 'Confirmed' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Confirmed payroll cannot be modified';
  END IF;
END$$

DROP TRIGGER IF EXISTS trg_payrolls_bd$$
CREATE TRIGGER trg_payrolls_bd BEFORE DELETE ON payrolls FOR EACH ROW
BEGIN
  IF OLD.status = 'Confirmed' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Confirmed payroll cannot be deleted';
  END IF;
END$$

DROP TRIGGER IF EXISTS trg_payadj_bi$$
CREATE TRIGGER trg_payadj_bi BEFORE INSERT ON payroll_adjustments FOR EACH ROW
BEGIN
  DECLARE v_status VARCHAR(20);
  SELECT status INTO v_status FROM payrolls WHERE id = NEW.payroll_id;
  IF v_status = 'Confirmed' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Confirmed payroll cannot be modified';
  END IF;
END$$

DROP TRIGGER IF EXISTS trg_payadj_bu$$
CREATE TRIGGER trg_payadj_bu BEFORE UPDATE ON payroll_adjustments FOR EACH ROW
BEGIN
  DECLARE v_status VARCHAR(20);
  SELECT status INTO v_status FROM payrolls WHERE id = OLD.payroll_id;
  IF v_status = 'Confirmed' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Confirmed payroll cannot be modified';
  END IF;
END$$

DROP TRIGGER IF EXISTS trg_payadj_bd$$
CREATE TRIGGER trg_payadj_bd BEFORE DELETE ON payroll_adjustments FOR EACH ROW
BEGIN
  DECLARE v_status VARCHAR(20);
  SELECT status INTO v_status FROM payrolls WHERE id = OLD.payroll_id;
  IF v_status = 'Confirmed' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Confirmed payroll cannot be modified';
  END IF;
END$$

-- ---------------------------------------------------------------------
-- GAME ROOM: machine requests and play sessions (BR01, BR02, BR04, BR13)
-- Machine status rules:
--   Pending request  -> machine Reserved (held 10 min by the application job)
--   Request Rejected/Cancelled/Expired -> machine Available again
--   Session opened   -> machine InUse
--   Session ended    -> machine Available at once (unpaid invoice stays in the Unpaid list)
-- ---------------------------------------------------------------------
DROP TRIGGER IF EXISTS trg_computers_bu$$
CREATE TRIGGER trg_computers_bu BEFORE UPDATE ON computers FOR EACH ROW
BEGIN
  IF NEW.status = 'Maintenance' AND OLD.status IN ('InUse', 'Reserved') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Machine is busy: end the session or request first';
  END IF;
END$$

DROP TRIGGER IF EXISTS trg_requests_bi$$
CREATE TRIGGER trg_requests_bi BEFORE INSERT ON play_requests FOR EACH ROW
BEGIN
  DECLARE v_status VARCHAR(20);
  SELECT status INTO v_status FROM computers WHERE id = NEW.computer_id FOR UPDATE;
  IF NEW.status = 'Pending' AND (v_status IS NULL OR v_status <> 'Available') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Machine is not available';
  END IF;
END$$

DROP TRIGGER IF EXISTS trg_requests_ai$$
CREATE TRIGGER trg_requests_ai AFTER INSERT ON play_requests FOR EACH ROW
BEGIN
  IF NEW.status = 'Pending' THEN
    UPDATE computers SET status = 'Reserved' WHERE id = NEW.computer_id AND status = 'Available';
  END IF;
END$$

DROP TRIGGER IF EXISTS trg_requests_bu$$
CREATE TRIGGER trg_requests_bu BEFORE UPDATE ON play_requests FOR EACH ROW
BEGIN
  IF OLD.status <> 'Pending' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This request has already been handled';
  END IF;
END$$

DROP TRIGGER IF EXISTS trg_requests_au$$
CREATE TRIGGER trg_requests_au AFTER UPDATE ON play_requests FOR EACH ROW
BEGIN
  IF OLD.status = 'Pending' AND NEW.status IN ('Rejected', 'Cancelled', 'Expired') THEN
    UPDATE computers SET status = 'Available' WHERE id = NEW.computer_id AND status = 'Reserved';
  END IF;
END$$

DROP TRIGGER IF EXISTS trg_sessions_bi$$
CREATE TRIGGER trg_sessions_bi BEFORE INSERT ON play_sessions FOR EACH ROW
BEGIN
  DECLARE v_status VARCHAR(20);
  SELECT status INTO v_status FROM computers WHERE id = NEW.computer_id FOR UPDATE;
  IF v_status IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Machine not found';
  END IF;
  IF v_status = 'Maintenance' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Machine is under maintenance';
  END IF;
  IF v_status = 'InUse' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Machine is already in use';
  END IF;
  IF v_status = 'Reserved' AND NEW.request_id IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Machine is reserved for a pending request';
  END IF;
END$$

DROP TRIGGER IF EXISTS trg_sessions_ai$$
CREATE TRIGGER trg_sessions_ai AFTER INSERT ON play_sessions FOR EACH ROW
BEGIN
  UPDATE computers SET status = 'InUse' WHERE id = NEW.computer_id;
END$$

DROP TRIGGER IF EXISTS trg_sessions_bu$$
CREATE TRIGGER trg_sessions_bu BEFORE UPDATE ON play_sessions FOR EACH ROW
BEGIN
  IF OLD.status = 'Ended' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'An ended session cannot be modified';
  END IF;
END$$

DROP TRIGGER IF EXISTS trg_sessions_au$$
CREATE TRIGGER trg_sessions_au AFTER UPDATE ON play_sessions FOR EACH ROW
BEGIN
  IF OLD.status = 'Active' AND NEW.status = 'Ended' THEN
    UPDATE computers SET status = 'Available' WHERE id = NEW.computer_id AND status = 'InUse';
  END IF;
END$$

DROP TRIGGER IF EXISTS trg_sessions_bd$$
CREATE TRIGGER trg_sessions_bd BEFORE DELETE ON play_sessions FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Play sessions cannot be deleted';
END$$

DELIMITER ;

-- Check: should list 37 triggers
SELECT COUNT(*) AS trigger_count FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = 'cyberzone';
