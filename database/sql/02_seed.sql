-- =====================================================================
-- CyberZone - File 2/4: SEED DATA (all names/phones are fictional demo data)
-- Run AFTER 01_schema.sql and BEFORE 03_triggers.sql.
-- Demo login: password for ALL demo accounts = Cyber@123 ; wallet PIN of demo customers = 123456
-- =====================================================================
USE cyberzone;
SET NAMES utf8mb4;

-- ---------- roles ----------
INSERT INTO roles (id, code, name, description) VALUES
(1,'ADMIN','Admin','System administration only: accounts, roles, settings'),
(2,'MANAGER','Manager','Runs the business: staff, machines, stock, finance, reports'),
(3,'STAFF','Staff','Front counter: sessions, orders, payments (extra rights granted by Manager)'),
(4,'CUSTOMER','Customer','Registered member using the Customer Website');

-- ---------- permissions ----------
INSERT INTO permissions (code, name, module, is_staff_grantable) VALUES
('account.view','View accounts','ACCOUNT',0),
('account.create','Create internal accounts','ACCOUNT',0),
('account.update','Update accounts / reset password','ACCOUNT',0),
('account.lock','Lock / unlock accounts','ACCOUNT',0),
('role.manage','Manage roles and role permissions','ACCOUNT',0),
('system.config','Edit system settings','ACCOUNT',0),
('audit.view','View audit log','ACCOUNT',0),
('staff.permission.assign','Grant extra permissions to Staff','ACCOUNT',0),
('employee.view','View employees','HRM',0),
('employee.manage','Manage employees','HRM',0),
('department.manage','Manage departments and positions','HRM',0),
('contract.manage','Manage labor contracts','HRM',0),
('shift.manage','Manage shifts and pay rates','HRM',0),
('schedule.manage','Assign work schedules','HRM',0),
('attendance.self','Check in / check out (own attendance)','HRM',0),
('attendance.manage','Review and adjust attendance','HRM',0),
('payroll.view','View payrolls','HRM',0),
('payroll.manage','Calculate and confirm payrolls','HRM',0),
('computer.view','View computers and status','GAMEROOM',0),
('computer.manage','Add / edit computers, change status','GAMEROOM',1),
('pricing.manage','Manage price plans and combos','GAMEROOM',0),
('maintenance.manage','Manage maintenance records','GAMEROOM',1),
('request.handle','Confirm / reject machine requests','GAMEROOM',0),
('session.view','View play sessions','GAMEROOM',0),
('session.open','Open play session','GAMEROOM',0),
('session.close','End play session','GAMEROOM',0),
('customer.view','Look up customers','CRM',0),
('customer.manage','Add / edit customers','CRM',1),
('tier.manage','Manage membership tiers','CRM',0),
('wallet.view','View wallet balance and history','CRM',1),
('wallet.topup_cash','Top up wallet with cash at the counter','CRM',0),
('wallet.adjust','Adjust wallet balance (reason required)','CRM',0),
('promotion.manage','Manage promotions','CRM',0),
('product.view','View products','SALES',0),
('order.create','Create orders','SALES',0),
('order.manage','Confirm / complete / cancel orders','SALES',0),
('invoice.view','View invoices and unpaid list','SALES',0),
('payment.cash','Receive cash payment','SALES',0),
('payment.wallet','Charge customer wallet at the counter (PIN)','SALES',0),
('product.manage','Manage products','SCM',1),
('category.manage','Manage categories','SCM',1),
('supplier.manage','Manage suppliers','SCM',1),
('purchase.create','Create purchase receipts (stock in)','SCM',1),
('purchase.confirm','Confirm purchase receipts','SCM',0),
('stock.view','View stock and history','SCM',1),
('stock.issue','Create stock issues','SCM',1),
('report.dashboard','Dashboard: machines and sessions overview','REPORT',0),
('report.revenue','Revenue and financial reports','REPORT',0),
('report.sessions','Play session / customer reports','REPORT',1),
('report.inventory','Inventory reports','REPORT',1),
('self.profile','Edit own profile','SELF',0),
('self.request_pc','Send machine request','SELF',0),
('self.topup','Top up own wallet (simulated)','SELF',0),
('self.order','Order food and drinks','SELF',0),
('self.pay_wallet','Pay own invoice with wallet','SELF',0),
('self.history','View own history','SELF',0);

-- ---------- default role -> permission mapping ----------
INSERT INTO role_permissions (role_id, permission_id) SELECT 1, id FROM permissions WHERE code IN ('account.view','account.create','account.update','account.lock','role.manage','system.config','audit.view');
INSERT INTO role_permissions (role_id, permission_id) SELECT 2, id FROM permissions WHERE code IN ('staff.permission.assign','employee.view','employee.manage','department.manage','contract.manage','shift.manage','schedule.manage','attendance.self','attendance.manage','payroll.view','payroll.manage','computer.view','computer.manage','pricing.manage','maintenance.manage','request.handle','session.view','session.open','session.close','customer.view','customer.manage','tier.manage','wallet.view','wallet.topup_cash','wallet.adjust','promotion.manage','product.view','order.create','order.manage','invoice.view','payment.cash','payment.wallet','product.manage','category.manage','supplier.manage','purchase.create','purchase.confirm','stock.view','stock.issue','report.dashboard','report.revenue','report.sessions','report.inventory');
INSERT INTO role_permissions (role_id, permission_id) SELECT 3, id FROM permissions WHERE code IN ('attendance.self','computer.view','request.handle','session.view','session.open','session.close','customer.view','wallet.topup_cash','product.view','order.create','order.manage','invoice.view','payment.cash','payment.wallet','report.dashboard');
INSERT INTO role_permissions (role_id, permission_id) SELECT 4, id FROM permissions WHERE code IN ('self.profile','self.request_pc','self.topup','self.order','self.pay_wallet','self.history');

-- ---------- users: 1 admin, 1 manager, 5 staff, 6 customers ----------
INSERT INTO users (id, role_id, email, password) VALUES
(1,1,'admin@cyberzone.test','$2y$10$tYb/eFAd/AV/aV8ROREB4eReMy0cw6wLDm3GHONUJVFpv2SnKkpiW'),
(2,2,'manager@cyberzone.test','$2y$10$tYb/eFAd/AV/aV8ROREB4eReMy0cw6wLDm3GHONUJVFpv2SnKkpiW'),
(3,3,'staff1@cyberzone.test','$2y$10$tYb/eFAd/AV/aV8ROREB4eReMy0cw6wLDm3GHONUJVFpv2SnKkpiW'),
(4,3,'staff2@cyberzone.test','$2y$10$tYb/eFAd/AV/aV8ROREB4eReMy0cw6wLDm3GHONUJVFpv2SnKkpiW'),
(5,3,'staff3@cyberzone.test','$2y$10$tYb/eFAd/AV/aV8ROREB4eReMy0cw6wLDm3GHONUJVFpv2SnKkpiW'),
(6,3,'staff4@cyberzone.test','$2y$10$tYb/eFAd/AV/aV8ROREB4eReMy0cw6wLDm3GHONUJVFpv2SnKkpiW'),
(7,3,'staff5@cyberzone.test','$2y$10$tYb/eFAd/AV/aV8ROREB4eReMy0cw6wLDm3GHONUJVFpv2SnKkpiW'),
(8,4,'customer1@cyberzone.test','$2y$10$tYb/eFAd/AV/aV8ROREB4eReMy0cw6wLDm3GHONUJVFpv2SnKkpiW'),
(9,4,'customer2@cyberzone.test','$2y$10$tYb/eFAd/AV/aV8ROREB4eReMy0cw6wLDm3GHONUJVFpv2SnKkpiW'),
(10,4,'customer3@cyberzone.test','$2y$10$tYb/eFAd/AV/aV8ROREB4eReMy0cw6wLDm3GHONUJVFpv2SnKkpiW'),
(11,4,'customer4@cyberzone.test','$2y$10$tYb/eFAd/AV/aV8ROREB4eReMy0cw6wLDm3GHONUJVFpv2SnKkpiW'),
(12,4,'customer5@cyberzone.test','$2y$10$tYb/eFAd/AV/aV8ROREB4eReMy0cw6wLDm3GHONUJVFpv2SnKkpiW'),
(13,4,'customer6@cyberzone.test','$2y$10$tYb/eFAd/AV/aV8ROREB4eReMy0cw6wLDm3GHONUJVFpv2SnKkpiW');

-- ---------- HRM ----------
INSERT INTO departments (id, name, description) VALUES (1,'Management','Owner side'),(2,'Counter Operations','Front desk and floor');
INSERT INTO positions (id, name, description) VALUES (1,'Manager','Game room manager'),(2,'Counter Staff','Counter and floor staff');
INSERT INTO employees (id, user_id, employee_code, full_name, gender, birth_date, phone, email, address, department_id, position_id, start_date) VALUES
(1,2,'EMP001','Nguyen Van An','Male','1990-03-12','0901000001','manager@cyberzone.test','Demo address 1',1,1,'2025-01-02'),
(2,3,'EMP002','Tran Thi Binh','Female','2002-07-21','0901000002','staff1@cyberzone.test','Demo address 2',2,2,'2025-02-01'),
(3,4,'EMP003','Le Van Cuong','Male','2001-11-05','0901000003','staff2@cyberzone.test','Demo address 3',2,2,'2025-02-01'),
(4,5,'EMP004','Pham Thi Dung','Female','2003-01-18','0901000004','staff3@cyberzone.test','Demo address 4',2,2,'2025-03-01'),
(5,6,'EMP005','Hoang Van Em','Male','2002-09-30','0901000005','staff4@cyberzone.test','Demo address 5',2,2,'2025-03-15'),
(6,7,'EMP006','Vu Thi Phuong','Female','2003-05-09','0901000006','staff5@cyberzone.test','Demo address 6',2,2,'2025-04-01');
INSERT INTO contracts (employee_id, contract_no, contract_type, start_date, end_date, monthly_allowance, pay_type, monthly_salary, status) VALUES
(1,'CT-2025-001','Indefinite','2025-01-02',NULL,500000,'Monthly',12000000,'Active'),
(2,'CT-2025-002','Fixed-term','2025-02-01','2026-12-31',200000,'Hourly',NULL,'Active'),
(3,'CT-2025-003','Fixed-term','2025-02-01','2026-12-31',200000,'Hourly',NULL,'Active'),
(4,'CT-2025-004','Fixed-term','2025-03-01','2026-12-31',200000,'Hourly',NULL,'Active'),
(5,'CT-2025-005','Fixed-term','2025-03-15','2026-12-31',200000,'Hourly',NULL,'Active'),
(6,'CT-2025-006','Fixed-term','2025-04-01','2026-12-31',200000,'Hourly',NULL,'Active');
-- Pay rate per shift (VND/hour): night shift 22:00-06:00 = 30,000 ; other shifts = 25,000
INSERT INTO shifts (id, code, name, start_time, end_time, crosses_midnight, hourly_rate) VALUES
(1,'MORNING','Morning shift','06:00:00','14:00:00',0,25000),
(2,'AFTERNOON','Afternoon shift','14:00:00','22:00:00',0,25000),
(3,'NIGHT','Night shift','22:00:00','06:00:00',1,30000);
INSERT INTO work_schedules (employee_id, shift_id, work_date, assigned_by) VALUES
(2,1,CURDATE(),2),(3,2,CURDATE(),2),(4,3,CURDATE(),2),(5,1,DATE_ADD(CURDATE(), INTERVAL 1 DAY),2),(6,2,DATE_ADD(CURDATE(), INTERVAL 1 DAY),2),(2,3,DATE_ADD(CURDATE(), INTERVAL 1 DAY),2);
-- Demo attendance for October 2026 (20 working days x 8h for each of the 5 staff) so payroll can be tested
-- Staff 2,3,5,6 : 160h x 25,000 = 4,000,000 ; Staff 4 (night) : 160h x 30,000 = 4,800,000
INSERT INTO attendance (employee_id, shift_id, work_date, check_in, check_out, worked_minutes, hourly_rate_applied, status)
SELECT m.employee_id, s.id, DATE_ADD('2026-10-01', INTERVAL d.n DAY),
       TIMESTAMP(DATE_ADD('2026-10-01', INTERVAL d.n DAY), s.start_time),
       TIMESTAMP(DATE_ADD('2026-10-01', INTERVAL d.n DAY), s.start_time) + INTERVAL 480 MINUTE,
       480, s.hourly_rate, 'Closed'
FROM (SELECT a.n + b.n * 10 AS n FROM (SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) a CROSS JOIN (SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2) b) d
JOIN (SELECT 2 AS employee_id, 1 AS shift_id UNION ALL SELECT 3, 2 UNION ALL SELECT 4, 3 UNION ALL SELECT 5, 1 UNION ALL SELECT 6, 2) m
JOIN shifts s ON s.id = m.shift_id
WHERE d.n < 20;

-- ---------- CRM ----------
-- Tier thresholds are PROPOSED values (total money topped up). Change here if the group prefers other numbers.
INSERT INTO membership_tiers (id, code, name, min_total_topup, discount_percent) VALUES
(1,'BRONZE','Bronze',0,0),(2,'SILVER','Silver',500000,3),(3,'GOLD','Gold',2000000,5);
INSERT INTO customers (id, user_id, customer_code, full_name, phone, tier_id, total_topup) VALUES
(1,8,'CUS0001','Customer One','0911000001',1,200000),
(2,9,'CUS0002','Customer Two','0911000002',1,50000),
(3,10,'CUS0003','Customer Three','0911000003',1,0),
(4,11,'CUS0004','Customer Four','0911000004',3,2000000),
(5,12,'CUS0005','Customer Five','0911000005',1,20000),
(6,13,'CUS0006','Customer Six','0911000006',2,500000);
INSERT INTO wallets (customer_id, balance, pin_hash) VALUES
(1,200000,'$2y$10$6H5PfNSOkVClMvFYEINAwO3CUWGx49twcih2qr4GVN6r/S7o7S0Na'),
(2,50000,'$2y$10$6H5PfNSOkVClMvFYEINAwO3CUWGx49twcih2qr4GVN6r/S7o7S0Na'),
(3,0,'$2y$10$6H5PfNSOkVClMvFYEINAwO3CUWGx49twcih2qr4GVN6r/S7o7S0Na'),
(4,2000000,'$2y$10$6H5PfNSOkVClMvFYEINAwO3CUWGx49twcih2qr4GVN6r/S7o7S0Na'),
(5,20000,'$2y$10$6H5PfNSOkVClMvFYEINAwO3CUWGx49twcih2qr4GVN6r/S7o7S0Na'),
(6,500000,'$2y$10$6H5PfNSOkVClMvFYEINAwO3CUWGx49twcih2qr4GVN6r/S7o7S0Na');
INSERT INTO wallet_transactions (customer_id, txn_type, amount, balance_after, note, created_by) VALUES
(1,'TopUpCash',200000,200000,'Opening balance (demo data)',3),
(2,'TopUpCash',50000,50000,'Opening balance (demo data)',3),
(4,'TopUpCash',2000000,2000000,'Opening balance (demo data)',3),
(5,'TopUpCash',20000,20000,'Opening balance (demo data)',3),
(6,'TopUpCash',500000,500000,'Opening balance (demo data)',3);

-- ---------- GAME ROOM ----------
INSERT INTO computer_types (id, code, name, description) VALUES
(1,'AR','A&R','Standard zone: i5 9400F / 16GB / GTX 1660 Super / 27 inch IPS 144Hz'),
(2,'STREAM','STREAM','Streaming zone: i7 9700K / 32GB / RTX 2080 / 24 inch 240Hz + 27 inch 144Hz');
-- Hourly prices per user: A&R 20,000 ; STREAM 27,000. Billed in 15-minute blocks (5,000 / 6,750 per block).
-- Combo prices scaled with the new hourly prices: A&R x2 (10K->20K), STREAM x1.5 (18K->27K).
INSERT INTO pricing_plans (computer_type_id, plan_type, price, window_start, window_end, effective_from) VALUES
(1,'Hourly',20000,NULL,NULL,'2026-01-01'),
(1,'MorningCombo',60000,'07:00:00','12:00:00','2026-01-01'),
(1,'NightCombo',80000,'22:00:00','07:00:00','2026-01-01'),
(2,'Hourly',27000,NULL,NULL,'2026-01-01'),
(2,'MorningCombo',75000,'07:00:00','12:00:00','2026-01-01'),
(2,'NightCombo',90000,'22:00:00','07:00:00','2026-01-01');
-- 25 computers: PC01-PC20 = A&R, PC21-PC25 = STREAM
INSERT INTO computers (code, name, computer_type_id, cpu, ram_gb, vga, monitor)
SELECT CONCAT('PC', LPAD(x.i, 2, '0')), CONCAT('PC', LPAD(x.i, 2, '0')),
       IF(x.i <= 20, 1, 2),
       IF(x.i <= 20, 'Intel Core i5-9400F', 'Intel Core i7-9700K'),
       IF(x.i <= 20, 16, 32),
       IF(x.i <= 20, 'GTX 1660 Super', 'RTX 2080'),
       IF(x.i <= 20, '27 inch IPS 144Hz', '24 inch 240Hz + 27 inch 144Hz')
FROM (SELECT n + 1 AS i FROM (SELECT a.n + b.n * 10 AS n FROM (SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) a CROSS JOIN (SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2) b) t WHERE n < 25) x;

-- ---------- SCM / products ----------
INSERT INTO categories (id, name) VALUES (1,'Drinks'),(2,'Instant Noodles'),(3,'Snacks');
INSERT INTO suppliers (id, name, contact_person, phone, email, address) VALUES
(1,'Delta Beverage Distribution','Mr. Delta','0281000001','sales@delta.test','Demo address S1'),
(2,'Fresh Water Co.','Ms. Fresh','0281000002','order@freshwater.test','Demo address S2'),
(3,'SnackLand Wholesale','Mr. Snack','0281000003','hello@snackland.test','Demo address S3');
INSERT INTO products (sku, name, category_id, unit, cost_price, sale_price, stock_qty, reorder_level, supplier_id) VALUES
('DR001','Coca-Cola 330ml can',1,'can',8000,12000,50,12,1),
('DR002','Pepsi 330ml can',1,'can',7500,12000,40,12,1),
('DR003','Sting Energy 330ml',1,'bottle',8500,13000,30,10,1),
('DR004','Red Bull 250ml can',1,'can',12000,20000,24,8,1),
('DR005','Mineral Water 500ml',1,'bottle',3500,8000,60,15,2),
('DR006','Iced Tea 455ml',1,'bottle',6000,12000,36,10,2),
('NO001','Instant Noodles Cup - Chicken',2,'cup',9000,18000,40,10,3),
('NO002','Instant Noodles Bowl - Spicy Beef',2,'bowl',10000,20000,30,10,3),
('NO003','Instant Noodles Cup - Seafood',2,'cup',9500,19000,30,10,3),
('SN001','Potato Chips 54g',3,'pack',8000,15000,40,10,3),
('SN002','Dried Squid Snack',3,'pack',12000,22000,20,6,3),
('SN003','Chocolate Wafer',3,'pack',5000,10000,4,6,3);
-- opening stock ledger (SN003 is intentionally below its reorder level to demo the low-stock alert)
INSERT INTO inventory_transactions (product_id, txn_type, quantity_change, qty_after, ref_type, note, created_by)
SELECT id, 'Adjustment', stock_qty, stock_qty, 'Manual', 'Opening stock (demo data)', 2 FROM products WHERE stock_qty > 0;

-- ---------- promotions (priority 3) and settings ----------
INSERT INTO promotions (code, name, discount_type, discount_value, applies_to, min_amount, start_date, end_date) VALUES
('NEWYEAR5','New Year 5% off play time','Percent',5,'Play',0,'2026-12-25','2027-01-05');
INSERT INTO system_settings (setting_key, setting_value, description) VALUES
('REQUEST_HOLD_MINUTES','10','Minutes a Pending machine request holds the machine'),
('BILLING_BLOCK_MINUTES','15','Hourly play is billed in blocks of this many minutes (rounded up)'),
('WALLET_PIN_MAX_FAILS','5','Wrong PIN attempts before the wallet PIN is locked'),
('TIMEZONE','Asia/Ho_Chi_Minh','Business time zone'),
('CURRENCY','VND','Currency code');
