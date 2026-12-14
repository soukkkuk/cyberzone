-- =====================================================================
-- CyberZone - File 4: SELF-TEST  (run LAST: 01, 02, 03, 05, 06, 07, then 04)
-- Runs ~74 automatic checks of the database rules and shows PASS / FAIL for each.
-- Everything is done inside a transaction that is ROLLED BACK at the end,
-- so your demo data is NOT changed.
--
-- How to run: phpMyAdmin -> database cyberzone -> Import this file.
-- The last result table lists every test; the last row shows the totals.
-- Expected: every line PASS. If a line says FAIL, send me its number and name.
-- =====================================================================
USE cyberzone;
SET NAMES utf8mb4;

DROP PROCEDURE IF EXISTS cz_selftest;
DELIMITER $$
CREATE PROCEDURE cz_selftest()
BEGIN
  DECLARE v_err INT DEFAULT 0;
  DECLARE v_wtx BIGINT DEFAULT 0;
  DECLARE v_id INT DEFAULT 0;
  DECLARE v_pid INT DEFAULT 0;
  DECLARE v_stock0 INT DEFAULT 0;
  DECLARE v_bal0 BIGINT DEFAULT 0;
  DECLARE v_top0 BIGINT DEFAULT 0;
  DECLARE v_now DATETIME DEFAULT NOW();
  DECLARE v_pass INT DEFAULT 0;
  DECLARE v_fail INT DEFAULT 0;

  DROP TEMPORARY TABLE IF EXISTS test_results;
  CREATE TEMPORARY TABLE test_results (n INT, name VARCHAR(150), ok TINYINT) ENGINE=MEMORY;

  START TRANSACTION;
  -- 1
  INSERT INTO test_results VALUES (1, '38 triggers installed (37 from file 03 + 1 from file 07)', IFNULL((SELECT COUNT(*) = 38 FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = 'cyberzone'), 0));
  -- 2
  INSERT INTO test_results VALUES (2, '25 machines: 20 A&R + 5 STREAM', IFNULL((SELECT COUNT(*) = 25 AND SUM(computer_type_id = 1) = 20 AND SUM(computer_type_id = 2) = 5 FROM computers), 0));
  -- 3
  -- (05_combo_3h.sql adds newer price versions, so only the 6 original rows are counted)
  INSERT INTO test_results VALUES (3, '6 original pricing plans (2026-01-01) are kept', IFNULL((SELECT COUNT(*) = 6 FROM pricing_plans WHERE effective_from = '2026-01-01'), 0));
  -- 4
  INSERT INTO test_results VALUES (4, 'Permissions: Admin 7, Manager 43, Staff 15, Customer 6', IFNULL((SELECT SUM(r.code='ADMIN')=7 AND SUM(r.code='MANAGER')=43 AND SUM(r.code='STAFF')=15 AND SUM(r.code='CUSTOMER')=6
   FROM role_permissions rp JOIN roles r ON r.id = rp.role_id), 0));
  -- 5
  INSERT INTO test_results VALUES (5, 'Seed: wallet balances equal ledger sums', IFNULL((SELECT COUNT(*) = 0 FROM wallets w
   WHERE w.balance <> (SELECT IFNULL(SUM(amount),0) FROM wallet_transactions t WHERE t.customer_id = w.customer_id)), 0));
  -- 6
  INSERT INTO test_results VALUES (6, 'Seed: stock equals ledger sums', IFNULL((SELECT COUNT(*) = 0 FROM products p
   WHERE p.stock_qty <> (SELECT IFNULL(SUM(quantity_change),0) FROM inventory_transactions t WHERE t.product_id = p.id)), 0));
  -- 7
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    -- relative to the balance now (tests 7-13), so they also work after real use of the website
    SELECT balance INTO v_bal0 FROM wallets WHERE customer_id = 5;
    INSERT INTO wallet_transactions (customer_id, txn_type, amount, note, created_by) VALUES (5,'AdjustmentOut',-(v_bal0 + 30000),'test',2);
    INSERT INTO test_results VALUES (7, 'Wallet cannot go negative (customer 5: take balance + 30,000)', IF(v_err = 1, 1, 0));
  END;
  -- 8
  INSERT INTO test_results VALUES (8, '...and the balance is unchanged', IFNULL((SELECT balance = v_bal0 FROM wallets WHERE customer_id = 5), 0));
  SELECT w.balance, c.total_topup INTO v_bal0, v_top0 FROM wallets w JOIN customers c ON c.id = w.customer_id WHERE w.customer_id = 3;
  -- 9
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    INSERT INTO wallet_transactions (customer_id, txn_type, amount, note, created_by) VALUES (3,'TopUpCash',100000,'selftest',3);
    INSERT INTO test_results VALUES (9, 'Cash top-up for customer 3 (+100,000)', IF(v_err = 0, 1, 0));
  END;
  -- 10
  INSERT INTO test_results VALUES (10, 'Top-up raised balance and total_topup by 100,000', IFNULL((SELECT w.balance = v_bal0 + 100000 AND c.total_topup = v_top0 + 100000 FROM wallets w JOIN customers c ON c.id = w.customer_id WHERE w.customer_id = 3), 0));
  -- 11
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    INSERT INTO wallet_transactions (customer_id, txn_type, amount, note, created_by) VALUES (3,'AdjustmentIn',1000,NULL,2);
    INSERT INTO test_results VALUES (11, 'Manager adjustment without a reason is rejected', IF(v_err = 1, 1, 0));
  END;
  -- 12
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    INSERT INTO wallet_transactions (customer_id, txn_type, amount, note, created_by) VALUES (3,'AdjustmentIn',5000,'Testing: add money',2);
    INSERT INTO test_results VALUES (12, 'Manager adjustment with a reason (+5,000) works', IF(v_err = 0, 1, 0));
  END;
  -- 13
  INSERT INTO test_results VALUES (13, 'Balance went up by 105,000 in total, total_topup only by the top-up (adjustment is not a top-up)', IFNULL((SELECT w.balance = v_bal0 + 105000 AND c.total_topup = v_top0 + 100000 FROM wallets w JOIN customers c ON c.id = w.customer_id WHERE w.customer_id = 3), 0));
  -- 14
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    UPDATE wallets SET balance = 999999 WHERE customer_id = 1;
    INSERT INTO test_results VALUES (14, 'Direct UPDATE of wallet balance is blocked', IF(v_err = 1, 1, 0));
  END;
  -- 15
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    UPDATE wallet_transactions SET note = 'hack' WHERE customer_id = 1;
    INSERT INTO test_results VALUES (15, 'Wallet transaction cannot be updated', IF(v_err = 1, 1, 0));
  END;
  -- 16
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    DELETE FROM wallet_transactions WHERE customer_id = 1;
    INSERT INTO test_results VALUES (16, 'Wallet transaction cannot be deleted', IF(v_err = 1, 1, 0));
  END;
  -- 17
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    UPDATE products SET stock_qty = 999 WHERE sku = 'DR001';
    INSERT INTO test_results VALUES (17, 'Direct UPDATE of stock is blocked', IF(v_err = 1, 1, 0));
  END;
  -- 18
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    -- relative to the stock now, so the test also works after 08_demo_sales.sql
    SELECT id, stock_qty INTO v_pid, v_stock0 FROM products WHERE sku='DR001'; INSERT INTO inventory_transactions (product_id, txn_type, quantity_change, ref_type, created_by) VALUES (v_pid,'Export',-(v_stock0 + 1),'Manual',3);
    INSERT INTO test_results VALUES (18, 'Export more than in stock (stock + 1) is rejected', IF(v_err = 1, 1, 0));
  END;
  -- 19
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    SELECT id INTO v_pid FROM products WHERE sku='DR001'; INSERT INTO inventory_transactions (product_id, txn_type, quantity_change, ref_type, created_by) VALUES (v_pid,'Import',10,'Manual',3);
    SELECT id INTO v_pid FROM products WHERE sku='DR001'; INSERT INTO inventory_transactions (product_id, txn_type, quantity_change, ref_type, created_by) VALUES (v_pid,'Export',-5,'Manual',3);
    INSERT INTO test_results VALUES (19, 'Import +10 then export -5 of DR001', IF(v_err = 0, 1, 0));
  END;
  -- 20
  INSERT INTO test_results VALUES (20, 'DR001 stock went up by 5 (+10 - 5)', IFNULL((SELECT stock_qty = v_stock0 + 5 FROM products WHERE sku = 'DR001'), 0));
  -- 21
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    DELETE FROM inventory_transactions;
    INSERT INTO test_results VALUES (21, 'Inventory transaction cannot be deleted', IF(v_err = 1, 1, 0));
  END;
  -- 22
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    INSERT INTO play_sessions (session_code, computer_id, customer_id, opened_by, plan_type, hourly_rate, started_at) VALUES ('T-001',1,1,3,'Hourly',20000,DATE_SUB(v_now, INTERVAL 1 HOUR));
    INSERT INTO invoices (invoice_code, session_id, customer_id) SELECT 'T-INV-001', id, 1 FROM play_sessions WHERE session_code='T-001';
    INSERT INTO test_results VALUES (22, 'Open hourly session on PC01 + its invoice', IF(v_err = 0, 1, 0));
  END;
  -- 23
  INSERT INTO test_results VALUES (23, 'PC01 is InUse', IFNULL((SELECT status = 'InUse' FROM computers WHERE id = 1), 0));
  -- 24
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    INSERT INTO play_sessions (session_code, computer_id, guest_name, opened_by, hourly_rate) VALUES ('T-001B',1,'Guest',3,20000);
    INSERT INTO test_results VALUES (24, 'A second session on PC01 is rejected (BR01)', IF(v_err = 1, 1, 0));
  END;
  -- 25
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    UPDATE computers SET status = 'Maintenance' WHERE id = 2;
    INSERT INTO test_results VALUES (25, 'Put PC02 into Maintenance', IF(v_err = 0, 1, 0));
  END;
  -- 26
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    INSERT INTO play_sessions (session_code, computer_id, guest_name, opened_by, hourly_rate) VALUES ('T-002B',2,'Guest',3,20000);
    INSERT INTO test_results VALUES (26, 'Session on a Maintenance machine is rejected', IF(v_err = 1, 1, 0));
  END;
  -- 27
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    UPDATE computers SET status = 'Available' WHERE id = 2;
    INSERT INTO test_results VALUES (27, 'Put PC02 back to Available', IF(v_err = 0, 1, 0));
  END;
  -- 28
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    INSERT INTO play_sessions (session_code, computer_id, guest_name, opened_by, hourly_rate, started_at, ended_at, status) VALUES ('T-003B',3,'Guest',3,20000,v_now,v_now,'Ended');
    INSERT INTO test_results VALUES (28, 'Session with ended_at = started_at is rejected', IF(v_err = 1, 1, 0));
  END;
  -- 29
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    UPDATE computers SET status = 'Maintenance' WHERE id = 1;
    INSERT INTO test_results VALUES (29, 'Cannot set an InUse machine to Maintenance', IF(v_err = 1, 1, 0));
  END;
  -- 30
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    UPDATE play_sessions SET status='Ended', ended_at = v_now, billed_minutes = 60, closed_by = 3 WHERE session_code = 'T-001';
    UPDATE invoices SET play_amount = 20000, total_amount = 20000, status = 'Unpaid', finalized_at = v_now WHERE invoice_code = 'T-INV-001';
    INSERT INTO test_results VALUES (30, 'End session T-001 (1 hour) and finalize invoice at 20,000', IF(v_err = 0, 1, 0));
  END;
  -- 31
  INSERT INTO test_results VALUES (31, 'PC01 is Available again right after the session ended', IFNULL((SELECT status = 'Available' FROM computers WHERE id = 1), 0));
  -- 32
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    UPDATE play_sessions SET billed_minutes = 1 WHERE session_code = 'T-001';
    INSERT INTO test_results VALUES (32, 'Ended session cannot be modified', IF(v_err = 1, 1, 0));
  END;
  -- 33
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    SELECT id INTO v_id FROM invoices WHERE invoice_code='T-INV-001'; INSERT INTO payments (payment_code, invoice_id, method, purpose, amount, received_by) VALUES ('T-PAY-X', v_id, 'Cash','InvoicePayment',25000,3);
    INSERT INTO test_results VALUES (33, 'Overpayment (25,000 on a 20,000 invoice) is rejected (BR12)', IF(v_err = 1, 1, 0));
  END;
  -- 34
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    SELECT id INTO v_id FROM invoices WHERE invoice_code='T-INV-001'; INSERT INTO payments (payment_code, invoice_id, method, purpose, amount, received_by) VALUES ('T-PAY-1', v_id, 'Cash','InvoicePayment',20000,3);
    INSERT INTO test_results VALUES (34, 'Pay 20,000 cash', IF(v_err = 0, 1, 0));
  END;
  -- 35
  INSERT INTO test_results VALUES (35, 'Invoice became Paid with paid_at set', IFNULL((SELECT status = 'Paid' AND paid_amount = 20000 AND paid_at IS NOT NULL FROM invoices WHERE invoice_code = 'T-INV-001'), 0));
  -- 36
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    SELECT id INTO v_id FROM invoices WHERE invoice_code='T-INV-001'; INSERT INTO payments (payment_code, invoice_id, method, purpose, amount, received_by) VALUES ('T-PAY-2', v_id, 'Cash','InvoicePayment',1000,3);
    INSERT INTO test_results VALUES (36, 'A second payment on a Paid invoice is rejected', IF(v_err = 1, 1, 0));
  END;
  -- 37
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    UPDATE invoices SET discount_amount = 1 WHERE invoice_code = 'T-INV-001';
    INSERT INTO test_results VALUES (37, 'Paid invoice cannot be edited', IF(v_err = 1, 1, 0));
  END;
  -- 38
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    DELETE FROM invoices WHERE invoice_code = 'T-INV-001';
    INSERT INTO test_results VALUES (38, 'Invoice cannot be deleted', IF(v_err = 1, 1, 0));
  END;
  -- 39
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    UPDATE payments SET amount = 1 WHERE payment_code = 'T-PAY-1';
    INSERT INTO test_results VALUES (39, 'Payment cannot be updated', IF(v_err = 1, 1, 0));
  END;
  -- 40
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    DELETE FROM payments WHERE payment_code = 'T-PAY-1';
    INSERT INTO test_results VALUES (40, 'Payment cannot be deleted', IF(v_err = 1, 1, 0));
  END;
  -- 41
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    INSERT INTO play_requests (customer_id, computer_id, expires_at) VALUES (2,4,DATE_ADD(NOW(), INTERVAL 10 MINUTE));
    INSERT INTO test_results VALUES (41, 'Customer 2 requests PC04', IF(v_err = 0, 1, 0));
  END;
  -- 42
  INSERT INTO test_results VALUES (42, 'PC04 is Reserved', IFNULL((SELECT status = 'Reserved' FROM computers WHERE id = 4), 0));
  -- 43
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    INSERT INTO play_requests (customer_id, computer_id, expires_at) VALUES (3,4,DATE_ADD(NOW(), INTERVAL 10 MINUTE));
    INSERT INTO test_results VALUES (43, 'Another customer cannot request the reserved PC04', IF(v_err = 1, 1, 0));
  END;
  -- 44
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    INSERT INTO play_requests (customer_id, computer_id, expires_at) VALUES (2,5,DATE_ADD(NOW(), INTERVAL 10 MINUTE));
    INSERT INTO test_results VALUES (44, 'Customer 2 cannot have a second Pending request (PC05)', IF(v_err = 1, 1, 0));
  END;
  -- 45
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    UPDATE play_requests SET status = 'Cancelled', handled_at = NOW() WHERE customer_id = 2 AND status = 'Pending';
    INSERT INTO test_results VALUES (45, 'Customer 2 cancels the request', IF(v_err = 0, 1, 0));
  END;
  -- 46
  INSERT INTO test_results VALUES (46, 'PC04 is Available again', IFNULL((SELECT status = 'Available' FROM computers WHERE id = 4), 0));
  -- 47
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    UPDATE play_requests SET status = 'Approved' WHERE customer_id = 2;
    INSERT INTO test_results VALUES (47, 'A cancelled request cannot be changed again', IF(v_err = 1, 1, 0));
  END;
  -- 48
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    INSERT INTO play_sessions (session_code, computer_id, customer_id, opened_by, plan_type, hourly_rate, combo_price, combo_end_at, discount_percent, started_at) VALUES ('T-002',21,4,3,'MorningCombo',27000,50000,DATE_ADD(v_now, INTERVAL 5 HOUR),5,DATE_SUB(v_now, INTERVAL 2 HOUR));
    INSERT INTO invoices (invoice_code, session_id, customer_id, play_amount, total_amount) SELECT 'T-INV-002', id, 4, 50000, 50000 FROM play_sessions WHERE session_code='T-002';
    SELECT id INTO v_id FROM invoices WHERE invoice_code='T-INV-002'; INSERT INTO payments (payment_code, invoice_id, method, purpose, amount, received_by) VALUES ('T-PAY-3', v_id, 'Cash','ComboPrepaid',50000,3);
    INSERT INTO test_results VALUES (48, 'Open STREAM morning-combo session on PC21, invoice 50,000, prepay 50,000 cash', IF(v_err = 0, 1, 0));
  END;
  -- 49
  INSERT INTO test_results VALUES (49, 'Invoice stays Open with paid_amount 50,000', IFNULL((SELECT status = 'Open' AND paid_amount = 50000 FROM invoices WHERE invoice_code = 'T-INV-002'), 0));
  -- 50
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    UPDATE play_sessions SET status='Ended', ended_at = v_now, billed_minutes = 120, closed_by = 3 WHERE session_code = 'T-002';
    UPDATE invoices SET status = 'Unpaid', finalized_at = v_now WHERE invoice_code = 'T-INV-002';
    INSERT INTO test_results VALUES (50, 'End the combo session; finalize invoice (nothing more to pay)', IF(v_err = 0, 1, 0));
  END;
  -- 51
  INSERT INTO test_results VALUES (51, 'Invoice became Paid automatically', IFNULL((SELECT status = 'Paid' AND paid_at IS NOT NULL FROM invoices WHERE invoice_code = 'T-INV-002'), 0));
  -- 52
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    SELECT balance INTO v_bal0 FROM wallets WHERE customer_id = 4; -- relative, so it also works after real use of the website
    INSERT INTO play_sessions (session_code, computer_id, customer_id, opened_by, hourly_rate, started_at) VALUES ('T-003',22,4,3,27000,DATE_SUB(v_now, INTERVAL 15 MINUTE));
    INSERT INTO invoices (invoice_code, session_id, customer_id) SELECT 'T-INV-003', id, 4 FROM play_sessions WHERE session_code='T-003';
    UPDATE play_sessions SET status='Ended', ended_at = v_now, billed_minutes = 15, closed_by = 3 WHERE session_code = 'T-003';
    UPDATE invoices SET play_amount = 6750, total_amount = 6750, status = 'Unpaid', finalized_at = v_now WHERE invoice_code = 'T-INV-003';
    INSERT INTO wallet_transactions (customer_id, txn_type, amount, invoice_id, created_by) SELECT 4,'Payment',-6750,id,3 FROM invoices WHERE invoice_code='T-INV-003';
    SET v_wtx = LAST_INSERT_ID();
    SELECT id INTO v_id FROM invoices WHERE invoice_code='T-INV-003'; INSERT INTO payments (payment_code, invoice_id, method, purpose, amount, wallet_txn_id, wallet_pin_verified, received_by) VALUES ('T-PAY-4', v_id, 'Wallet','InvoicePayment',6750,v_wtx,1,3);
    INSERT INTO test_results VALUES (52, 'Session on PC22, 15 minutes = 6,750, paid from wallet', IF(v_err = 0, 1, 0));
  END;
  -- 53
  INSERT INTO test_results VALUES (53, 'Wallet of customer 4 went down by 6,750 and invoice Paid', IFNULL((SELECT w.balance = v_bal0 - 6750 AND i.status = 'Paid' FROM wallets w JOIN invoices i ON i.invoice_code = 'T-INV-003' WHERE w.customer_id = 4), 0));
  -- 54
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    INSERT INTO orders (order_code, customer_id, channel, created_by) VALUES ('T-ORD0',1,'Website',3);
    INSERT INTO test_results VALUES (54, 'Website order without a play session is rejected', IF(v_err = 1, 1, 0));
  END;
  -- 55
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    INSERT INTO orders (order_code, channel, created_by) VALUES ('T-ORD1','Counter',3);
    INSERT INTO order_details (order_id, product_id, quantity, unit_price, line_total) SELECT o.id, p.id, 2, 12000, 24000 FROM orders o, products p WHERE o.order_code='T-ORD1' AND p.sku='DR001';
    UPDATE orders SET total_amount = 24000, status = 'Completed', completed_by = 3, completed_at = v_now WHERE order_code = 'T-ORD1';
    INSERT INTO test_results VALUES (55, 'Counter order with 2 x DR001, then Completed', IF(v_err = 0, 1, 0));
  END;
  -- 56
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    UPDATE orders SET note = 'x' WHERE order_code = 'T-ORD1';
    INSERT INTO test_results VALUES (56, 'Completed order cannot be changed (BR08)', IF(v_err = 1, 1, 0));
  END;
  -- 57
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    INSERT INTO order_details (order_id, product_id, quantity, unit_price, line_total) SELECT o.id, p.id, 1, 13000, 13000 FROM orders o, products p WHERE o.order_code='T-ORD1' AND p.sku='DR003';
    INSERT INTO test_results VALUES (57, 'Items cannot be added to a completed order', IF(v_err = 1, 1, 0));
  END;
  -- 58
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    INSERT INTO pricing_plans (computer_type_id, plan_type, price, effective_from) VALUES (1,'Hourly',10001,'2027-01-01');
    INSERT INTO test_results VALUES (58, 'Hourly price 10,001 (not divisible by 4) is rejected', IF(v_err = 1, 1, 0));
  END;
  -- 59
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    INSERT INTO contracts (employee_id, contract_no, contract_type, start_date, monthly_allowance, status) VALUES (2,'T-CT','Fixed-term','2026-01-01',0,'Active');
    INSERT INTO test_results VALUES (59, 'Second Active contract for one employee is rejected', IF(v_err = 1, 1, 0));
  END;
  -- 60
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    INSERT INTO attendance (employee_id, shift_id, work_date, check_in, hourly_rate_applied) VALUES (2,1,CURDATE(),v_now,25000);
    INSERT INTO test_results VALUES (60, 'Open attendance for employee 2', IF(v_err = 0, 1, 0));
  END;
  -- 61
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    INSERT INTO attendance (employee_id, shift_id, work_date, check_in, hourly_rate_applied) VALUES (2,2,CURDATE(),v_now,25000);
    INSERT INTO test_results VALUES (61, 'Second Open attendance for employee 2 is rejected', IF(v_err = 1, 1, 0));
  END;
  -- 62
  INSERT INTO test_results VALUES (62, 'Manager paid monthly (12,000,000), all 5 staff paid hourly', IFNULL((SELECT SUM(e.id=1 AND c.pay_type='Monthly' AND c.monthly_salary=12000000)=1 AND SUM(e.id>1 AND c.pay_type='Hourly')=5 FROM contracts c JOIN employees e ON e.id=c.employee_id), 0));
  -- 63
  INSERT INTO test_results VALUES (63, 'Combo prices: A&R 60K/80K, STREAM 75K/90K', IFNULL((SELECT SUM(computer_type_id=1 AND plan_type='MorningCombo' AND price=60000)+SUM(computer_type_id=1 AND plan_type='NightCombo' AND price=80000)+SUM(computer_type_id=2 AND plan_type='MorningCombo' AND price=75000)+SUM(computer_type_id=2 AND plan_type='NightCombo' AND price=90000)=4 FROM pricing_plans), 0));
  -- 64
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    INSERT INTO contracts (employee_id, contract_no, contract_type, start_date, monthly_allowance, pay_type, monthly_salary, status) VALUES (3,'T-CT2','Fixed-term','2026-01-01',0,'Hourly',5000000,'Expired');
    INSERT INTO test_results VALUES (64, 'Hourly contract with a monthly salary is rejected', IF(v_err = 1, 1, 0));
  END;
  -- 65
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    INSERT INTO payrolls (employee_id, pay_year, pay_month, allowance, net_pay) VALUES (3,2030,1,200000,1);
    INSERT INTO test_results VALUES (65, 'Payroll with net_pay not matching the formula is rejected', IF(v_err = 1, 1, 0));
  END;
  -- 66
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    INSERT INTO payrolls (employee_id, pay_year, pay_month, allowance, net_pay) VALUES (2,2030,1,200000,200000);
    UPDATE payrolls SET status = 'Confirmed', confirmed_by = 2, confirmed_at = v_now WHERE employee_id = 2 AND pay_year = 2030;
    INSERT INTO test_results VALUES (66, 'Draft payroll then Confirm', IF(v_err = 0, 1, 0));
  END;
  -- 67
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    UPDATE payrolls SET bonus = 100000, net_pay = 300000 WHERE employee_id = 2 AND pay_year = 2030;
    INSERT INTO test_results VALUES (67, 'Confirmed payroll cannot be edited (BR10)', IF(v_err = 1, 1, 0));
  END;
  -- 68
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    DELETE FROM payrolls WHERE employee_id = 2 AND pay_year = 2030;
    INSERT INTO test_results VALUES (68, 'Confirmed payroll cannot be deleted', IF(v_err = 1, 1, 0));
  END;
  -- 69, 70: need 06_scm_extension.sql (purchase receipt status Ordered)
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    INSERT INTO purchase_receipts (receipt_code, supplier_id, created_by, status) VALUES ('T-PR1', 1, 2, 'Ordered');
    INSERT INTO test_results VALUES (69, 'Ordered receipt without ordered_by / ordered_at is rejected (needs file 06)', IF(v_err = 1, 1, 0));
  END;
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    INSERT INTO purchase_receipts (receipt_code, supplier_id, created_by, ordered_by, status, ordered_at, expected_date)
      VALUES ('T-PR2', 1, 2, 2, 'Ordered', v_now, DATE_ADD(CURDATE(), INTERVAL 2 DAY));
    INSERT INTO test_results VALUES (70, 'Purchase receipt can be Ordered with expected date (needs file 06)', IF(v_err = 0, 1, 0));
  END;
  -- 71-74: need 07_bom.sql (Combo ATO + BOM)
  INSERT INTO test_results VALUES (71, 'Gamer Combo CB001 has 3 components, price 35,000, no stock (needs file 07)', IFNULL((SELECT COUNT(*) = 3 AND MAX(cb.sale_price) = 35000 AND MAX(cb.stock_qty) = 0
     FROM product_components bc JOIN products cb ON cb.id = bc.combo_id WHERE cb.sku = 'CB001' AND cb.product_kind = 'Combo'), 0));
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    SELECT id INTO v_pid FROM products WHERE sku = 'CB001';
    INSERT INTO inventory_transactions (product_id, txn_type, quantity_change, ref_type, created_by) VALUES (v_pid, 'Import', 5, 'Manual', 2);
    INSERT INTO test_results VALUES (72, 'A combo cannot get stock in the ledger (needs file 07)', IF(v_err = 1, 1, 0));
  END;
  BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_err = 1;
    SET v_err = 0;
    SELECT id INTO v_pid FROM products WHERE sku = 'CB001';
    SELECT id INTO v_id FROM products WHERE sku = 'DR001';
    INSERT INTO product_components (combo_id, component_id, quantity) VALUES (v_id, v_pid, 1);
    INSERT INTO test_results VALUES (73, 'BOM must link a Combo to Stock items only (needs file 07)', IF(v_err = 1, 1, 0));
  END;
  INSERT INTO test_results VALUES (74, 'DR005 is named Dasani Water 500ml (needs file 07)', IFNULL((SELECT name = 'Dasani Water 500ml' FROM products WHERE sku = 'DR005'), 0));
  ROLLBACK;

  SELECT SUM(ok = 1), SUM(ok <> 1) INTO v_pass, v_fail FROM test_results;
  SELECT n AS test_no, name AS test_name, IF(ok = 1, 'PASS', 'FAIL') AS result FROM test_results
  UNION ALL
  SELECT 999, CONCAT('TOTAL: ', v_pass, ' passed, ', v_fail, ' failed'), IF(v_fail = 0, 'ALL OK', 'CHECK FAILS')
  ORDER BY 1;
  DROP TEMPORARY TABLE test_results;
END$$
DELIMITER ;

CALL cz_selftest();
DROP PROCEDURE IF EXISTS cz_selftest;
