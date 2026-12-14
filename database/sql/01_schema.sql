-- =====================================================================
-- CyberZone - Cyber Gaming Center Management System
-- File 1/4: SCHEMA (MySQL 8.0, InnoDB, utf8mb4)
-- Import first. Then 02_seed.sql, 03_triggers.sql, 04_selftest.sql
-- Money is stored as BIGINT in VND (no decimals). Times are local time (UTC+7).
-- No ON DELETE / ON UPDATE actions are used on purpose (default RESTRICT):
-- important data must never be deleted by cascade (BR14), and MySQL does not
-- allow CASCADE on columns used by stored generated columns.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS cyberzone CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE cyberzone;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS system_settings, point_transactions, payments, wallet_transactions, invoices,
  order_details, orders, promotions, inventory_transactions, stock_issue_details, stock_issues,
  purchase_details, purchase_receipts, products, suppliers, categories, play_sessions, reservations,
  play_requests, maintenance_logs, computers, pricing_plans, computer_types, wallets, customers,
  membership_tiers, payroll_adjustments, payrolls, attendance, work_schedules, shifts, contracts,
  employees, positions, departments, audit_logs, user_permissions, users, role_permissions,
  permissions, roles;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- 1. ACCOUNTS AND PERMISSIONS
-- ---------------------------------------------------------------------
CREATE TABLE roles (
  id          TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code        VARCHAR(20)  NOT NULL,
  name        VARCHAR(50)  NOT NULL,
  description VARCHAR(255) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_roles_code (code)
) ENGINE=InnoDB;

CREATE TABLE permissions (
  id                 SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code               VARCHAR(50)  NOT NULL,
  name               VARCHAR(120) NOT NULL,
  module             VARCHAR(20)  NOT NULL,
  is_staff_grantable TINYINT(1)   NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_permissions_code (code)
) ENGINE=InnoDB;

CREATE TABLE role_permissions (
  role_id       TINYINT UNSIGNED  NOT NULL,
  permission_id SMALLINT UNSIGNED NOT NULL,
  PRIMARY KEY (role_id, permission_id),
  CONSTRAINT fk_rp_role FOREIGN KEY (role_id) REFERENCES roles (id),
  CONSTRAINT fk_rp_perm FOREIGN KEY (permission_id) REFERENCES permissions (id)
) ENGINE=InnoDB;

CREATE TABLE users (
  id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  role_id              TINYINT UNSIGNED NOT NULL,
  email                VARCHAR(120) NOT NULL,
  password             VARCHAR(255) NOT NULL,
  status               ENUM('Active','Locked') NOT NULL DEFAULT 'Active',
  last_login_at        DATETIME NULL,
  remember_token       VARCHAR(100) NULL,
  created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),
  CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles (id)
) ENGINE=InnoDB;

-- Extra permissions that a Manager grants to one Staff member
CREATE TABLE user_permissions (
  user_id       INT UNSIGNED      NOT NULL,
  permission_id SMALLINT UNSIGNED NOT NULL,
  granted_by    INT UNSIGNED      NOT NULL,
  granted_at    DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, permission_id),
  CONSTRAINT fk_up_user  FOREIGN KEY (user_id) REFERENCES users (id),
  CONSTRAINT fk_up_perm  FOREIGN KEY (permission_id) REFERENCES permissions (id),
  CONSTRAINT fk_up_grant FOREIGN KEY (granted_by) REFERENCES users (id)
) ENGINE=InnoDB;

CREATE TABLE audit_logs (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED NULL,
  action      VARCHAR(60)  NOT NULL,
  entity_type VARCHAR(40)  NULL,
  entity_id   BIGINT UNSIGNED NULL,
  detail      TEXT NULL,
  ip_address  VARCHAR(45)  NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_audit_user (user_id),
  KEY idx_audit_entity (entity_type, entity_id),
  CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 2. HRM
-- ---------------------------------------------------------------------
CREATE TABLE departments (
  id          SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name        VARCHAR(80) NOT NULL,
  description VARCHAR(255) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_departments_name (name)
) ENGINE=InnoDB;

CREATE TABLE positions (
  id          SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name        VARCHAR(80) NOT NULL,
  description VARCHAR(255) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_positions_name (name)
) ENGINE=InnoDB;

CREATE TABLE employees (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id       INT UNSIGNED NULL,
  employee_code VARCHAR(10)  NOT NULL,
  full_name     VARCHAR(100) NOT NULL,
  gender        ENUM('Male','Female','Other') NOT NULL,
  birth_date    DATE NOT NULL,
  phone         VARCHAR(20)  NOT NULL,
  email         VARCHAR(120) NULL,
  address       VARCHAR(255) NULL,
  department_id SMALLINT UNSIGNED NOT NULL,
  position_id   SMALLINT UNSIGNED NOT NULL,
  start_date    DATE NOT NULL,
  status        ENUM('Working','OnLeave','Resigned') NOT NULL DEFAULT 'Working',
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_employees_code (employee_code),
  UNIQUE KEY uq_employees_user (user_id),
  CONSTRAINT fk_emp_user FOREIGN KEY (user_id) REFERENCES users (id),
  CONSTRAINT fk_emp_dept FOREIGN KEY (department_id) REFERENCES departments (id),
  CONSTRAINT fk_emp_pos  FOREIGN KEY (position_id) REFERENCES positions (id)
) ENGINE=InnoDB;

CREATE TABLE contracts (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  employee_id       INT UNSIGNED NOT NULL,
  contract_no       VARCHAR(30) NOT NULL,
  contract_type     ENUM('Probation','Fixed-term','Indefinite') NOT NULL,
  start_date        DATE NOT NULL,
  end_date          DATE NULL,
  monthly_allowance BIGINT NOT NULL DEFAULT 0,
  pay_type          ENUM('Hourly','Monthly') NOT NULL DEFAULT 'Hourly',
  monthly_salary    BIGINT NULL,
  status            ENUM('Active','Expired','Terminated') NOT NULL DEFAULT 'Active',
  note              VARCHAR(255) NULL,
  active_employee_id INT UNSIGNED GENERATED ALWAYS AS (IF(status = 'Active', employee_id, NULL)) STORED,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_contracts_no (contract_no),
  UNIQUE KEY uq_contracts_one_active (active_employee_id),
  CONSTRAINT fk_contract_emp FOREIGN KEY (employee_id) REFERENCES employees (id),
  CONSTRAINT ck_contract_dates CHECK (end_date IS NULL OR end_date >= start_date),
  CONSTRAINT ck_contract_allow CHECK (monthly_allowance >= 0),
  -- Staff are paid by worked hours (rate comes from the shift); Manager is paid a fixed monthly salary
  CONSTRAINT ck_contract_pay CHECK ((pay_type = 'Hourly' AND monthly_salary IS NULL)
                                 OR (pay_type = 'Monthly' AND monthly_salary > 0))
) ENGINE=InnoDB;

-- Pay rate is attached to the shift (night shift pays more). No overtime / night coefficient.
CREATE TABLE shifts (
  id               TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code             VARCHAR(20) NOT NULL,
  name             VARCHAR(50) NOT NULL,
  start_time       TIME NOT NULL,
  end_time         TIME NOT NULL,
  crosses_midnight TINYINT(1) NOT NULL DEFAULT 0,
  hourly_rate      BIGINT NOT NULL,
  is_active        TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_shifts_code (code),
  CONSTRAINT ck_shift_rate CHECK (hourly_rate > 0)
) ENGINE=InnoDB;

CREATE TABLE work_schedules (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  employee_id INT UNSIGNED NOT NULL,
  shift_id    TINYINT UNSIGNED NOT NULL,
  work_date   DATE NOT NULL,
  assigned_by INT UNSIGNED NOT NULL,
  status      ENUM('Scheduled','Cancelled') NOT NULL DEFAULT 'Scheduled',
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_schedule (employee_id, work_date, shift_id),
  CONSTRAINT fk_ws_emp   FOREIGN KEY (employee_id) REFERENCES employees (id),
  CONSTRAINT fk_ws_shift FOREIGN KEY (shift_id) REFERENCES shifts (id),
  CONSTRAINT fk_ws_by    FOREIGN KEY (assigned_by) REFERENCES users (id)
) ENGINE=InnoDB;

CREATE TABLE attendance (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  schedule_id         INT UNSIGNED NULL,
  employee_id         INT UNSIGNED NOT NULL,
  shift_id            TINYINT UNSIGNED NOT NULL,
  work_date           DATE NOT NULL,
  check_in            DATETIME NOT NULL,
  check_out           DATETIME NULL,
  worked_minutes      INT NULL,
  hourly_rate_applied BIGINT NOT NULL,
  status              ENUM('Open','Closed','Adjusted') NOT NULL DEFAULT 'Open',
  adjusted_by         INT UNSIGNED NULL,
  adjust_reason       VARCHAR(255) NULL,
  open_employee_id    INT UNSIGNED GENERATED ALWAYS AS (IF(status = 'Open', employee_id, NULL)) STORED,
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_att_one_open (open_employee_id),
  KEY idx_att_emp_date (employee_id, work_date),
  CONSTRAINT fk_att_sched FOREIGN KEY (schedule_id) REFERENCES work_schedules (id),
  CONSTRAINT fk_att_emp   FOREIGN KEY (employee_id) REFERENCES employees (id),
  CONSTRAINT fk_att_shift FOREIGN KEY (shift_id) REFERENCES shifts (id),
  CONSTRAINT fk_att_adj   FOREIGN KEY (adjusted_by) REFERENCES users (id),
  CONSTRAINT ck_att_time   CHECK (check_out IS NULL OR check_out > check_in),
  CONSTRAINT ck_att_min    CHECK (worked_minutes IS NULL OR worked_minutes >= 0),
  CONSTRAINT ck_att_rate   CHECK (hourly_rate_applied > 0),
  CONSTRAINT ck_att_reason CHECK (status <> 'Adjusted' OR adjust_reason IS NOT NULL),
  CONSTRAINT ck_att_closed CHECK (status = 'Open' OR check_out IS NOT NULL)
) ENGINE=InnoDB;

CREATE TABLE payrolls (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  employee_id   INT UNSIGNED NOT NULL,
  pay_year      SMALLINT UNSIGNED NOT NULL,
  pay_month     TINYINT UNSIGNED NOT NULL,
  pay_type      ENUM('Hourly','Monthly') NOT NULL DEFAULT 'Hourly',
  total_minutes INT NOT NULL DEFAULT 0,
  work_pay      BIGINT NOT NULL DEFAULT 0,
  allowance     BIGINT NOT NULL DEFAULT 0,
  bonus         BIGINT NOT NULL DEFAULT 0,
  deduction     BIGINT NOT NULL DEFAULT 0,
  net_pay       BIGINT NOT NULL DEFAULT 0,
  status        ENUM('Draft','Confirmed') NOT NULL DEFAULT 'Draft',
  confirmed_by  INT UNSIGNED NULL,
  confirmed_at  DATETIME NULL,
  note          VARCHAR(255) NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_payroll_period (employee_id, pay_year, pay_month),
  CONSTRAINT fk_pr_emp FOREIGN KEY (employee_id) REFERENCES employees (id),
  CONSTRAINT fk_pr_by  FOREIGN KEY (confirmed_by) REFERENCES users (id),
  CONSTRAINT ck_pr_month  CHECK (pay_month BETWEEN 1 AND 12),
  CONSTRAINT ck_pr_nonneg CHECK (total_minutes >= 0 AND work_pay >= 0 AND allowance >= 0 AND bonus >= 0 AND deduction >= 0),
  CONSTRAINT ck_pr_net    CHECK (net_pay = work_pay + allowance + bonus - deduction AND net_pay >= 0),
  CONSTRAINT ck_pr_conf   CHECK (status = 'Draft' OR (confirmed_by IS NOT NULL AND confirmed_at IS NOT NULL))
) ENGINE=InnoDB;

CREATE TABLE payroll_adjustments (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  payroll_id INT UNSIGNED NOT NULL,
  adj_type   ENUM('Bonus','Deduction') NOT NULL,
  amount     BIGINT NOT NULL,
  reason     VARCHAR(255) NOT NULL,
  created_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_pa_payroll FOREIGN KEY (payroll_id) REFERENCES payrolls (id),
  CONSTRAINT fk_pa_by      FOREIGN KEY (created_by) REFERENCES users (id),
  CONSTRAINT ck_pa_amount  CHECK (amount > 0)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 3. CRM
-- ---------------------------------------------------------------------
CREATE TABLE membership_tiers (
  id               TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code             VARCHAR(20) NOT NULL,
  name             VARCHAR(50) NOT NULL,
  min_total_topup  BIGINT NOT NULL DEFAULT 0,
  discount_percent TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tiers_code (code),
  CONSTRAINT ck_tier_min CHECK (min_total_topup >= 0),
  CONSTRAINT ck_tier_pct CHECK (discount_percent <= 100)
) ENGINE=InnoDB;

-- Only registered members are stored here. Walk-in guests have no row (see play_sessions.guest_name).
CREATE TABLE customers (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id       INT UNSIGNED NOT NULL,
  customer_code VARCHAR(12)  NOT NULL,
  full_name     VARCHAR(100) NOT NULL,
  phone         VARCHAR(20)  NOT NULL,
  tier_id       TINYINT UNSIGNED NOT NULL,
  total_topup   BIGINT NOT NULL DEFAULT 0,
  points        INT NOT NULL DEFAULT 0,
  registered_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  note          VARCHAR(255) NULL,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_customers_user (user_id),
  UNIQUE KEY uq_customers_code (customer_code),
  UNIQUE KEY uq_customers_phone (phone),
  CONSTRAINT fk_cus_user FOREIGN KEY (user_id) REFERENCES users (id),
  CONSTRAINT fk_cus_tier FOREIGN KEY (tier_id) REFERENCES membership_tiers (id),
  CONSTRAINT ck_cus_topup  CHECK (total_topup >= 0),
  CONSTRAINT ck_cus_points CHECK (points >= 0)
) ENGINE=InnoDB;

-- Balance can only change through wallet_transactions (enforced by triggers). BR06: never negative.
CREATE TABLE wallets (
  customer_id       INT UNSIGNED NOT NULL,
  balance           BIGINT NOT NULL DEFAULT 0,
  pin_hash          VARCHAR(255) NULL,
  pin_failed_count  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  pin_locked_until  DATETIME NULL,
  updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (customer_id),
  CONSTRAINT fk_wallet_cus FOREIGN KEY (customer_id) REFERENCES customers (id),
  CONSTRAINT ck_wallet_balance CHECK (balance >= 0)
) ENGINE=InnoDB;

CREATE TABLE promotions (
  id             SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code           VARCHAR(30)  NOT NULL,
  name           VARCHAR(100) NOT NULL,
  discount_type  ENUM('Percent','Fixed') NOT NULL,
  discount_value BIGINT NOT NULL,
  applies_to     ENUM('Play','Product','All') NOT NULL DEFAULT 'All',
  min_amount     BIGINT NOT NULL DEFAULT 0,
  start_date     DATE NOT NULL,
  end_date       DATE NOT NULL,
  is_active      TINYINT(1) NOT NULL DEFAULT 1,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_promotions_code (code),
  CONSTRAINT ck_promo_value CHECK (discount_value > 0 AND (discount_type <> 'Percent' OR discount_value <= 100)),
  CONSTRAINT ck_promo_dates CHECK (end_date >= start_date),
  CONSTRAINT ck_promo_min   CHECK (min_amount >= 0)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 4. GAME ROOM OPERATIONS
-- ---------------------------------------------------------------------
CREATE TABLE computer_types (
  id          TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code        VARCHAR(20) NOT NULL,
  name        VARCHAR(50) NOT NULL,
  description VARCHAR(255) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_ctypes_code (code)
) ENGINE=InnoDB;

-- Hourly price is billed in 15-minute blocks, so it must be divisible by 4 (integer VND per block).
CREATE TABLE pricing_plans (
  id               SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  computer_type_id TINYINT UNSIGNED NOT NULL,
  plan_type        ENUM('Hourly','MorningCombo','NightCombo') NOT NULL,
  price            BIGINT NOT NULL,
  window_start     TIME NULL,
  window_end       TIME NULL,
  effective_from   DATE NOT NULL,
  effective_to     DATE NULL,
  is_active        TINYINT(1) NOT NULL DEFAULT 1,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_plan_version (computer_type_id, plan_type, effective_from),
  CONSTRAINT fk_plan_type FOREIGN KEY (computer_type_id) REFERENCES computer_types (id),
  CONSTRAINT ck_plan_price CHECK (price > 0),
  CONSTRAINT ck_plan_block CHECK (plan_type <> 'Hourly' OR MOD(price, 4) = 0),
  CONSTRAINT ck_plan_window CHECK (
    (plan_type = 'Hourly' AND window_start IS NULL AND window_end IS NULL)
    OR (plan_type <> 'Hourly' AND window_start IS NOT NULL AND window_end IS NOT NULL)),
  CONSTRAINT ck_plan_dates CHECK (effective_to IS NULL OR effective_to >= effective_from)
) ENGINE=InnoDB;

CREATE TABLE computers (
  id                    SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code                  VARCHAR(10) NOT NULL,
  name                  VARCHAR(50) NOT NULL,
  computer_type_id      TINYINT UNSIGNED NOT NULL,
  cpu                   VARCHAR(60)  NOT NULL,
  ram_gb                TINYINT UNSIGNED NOT NULL,
  vga                   VARCHAR(60)  NOT NULL,
  monitor               VARCHAR(100) NOT NULL,
  status                ENUM('Available','Reserved','InUse','Maintenance') NOT NULL DEFAULT 'Available',
  last_maintenance_date DATE NULL,
  is_active             TINYINT(1) NOT NULL DEFAULT 1,
  created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_computers_code (code),
  CONSTRAINT fk_pc_type FOREIGN KEY (computer_type_id) REFERENCES computer_types (id)
) ENGINE=InnoDB;

CREATE TABLE maintenance_logs (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  computer_id      SMALLINT UNSIGNED NOT NULL,
  reported_by      INT UNSIGNED NOT NULL,
  issue            VARCHAR(255) NOT NULL,
  started_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  finished_at      DATETIME NULL,
  resolved_by      INT UNSIGNED NULL,
  status           ENUM('Open','Done') NOT NULL DEFAULT 'Open',
  note             VARCHAR(255) NULL,
  open_computer_id SMALLINT UNSIGNED GENERATED ALWAYS AS (IF(status = 'Open', computer_id, NULL)) STORED,
  PRIMARY KEY (id),
  UNIQUE KEY uq_maint_one_open (open_computer_id),
  CONSTRAINT fk_ml_pc  FOREIGN KEY (computer_id) REFERENCES computers (id),
  CONSTRAINT fk_ml_rep FOREIGN KEY (reported_by) REFERENCES users (id),
  CONSTRAINT fk_ml_res FOREIGN KEY (resolved_by) REFERENCES users (id),
  CONSTRAINT ck_ml_time CHECK (finished_at IS NULL OR finished_at >= started_at),
  CONSTRAINT ck_ml_done CHECK (status = 'Open' OR finished_at IS NOT NULL)
) ENGINE=InnoDB;

-- Customer asks for a machine from the website; machine is held (Reserved) while Pending.
CREATE TABLE play_requests (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  customer_id         INT UNSIGNED NOT NULL,
  computer_id         SMALLINT UNSIGNED NOT NULL,
  plan_type           ENUM('Hourly','MorningCombo','NightCombo') NOT NULL DEFAULT 'Hourly',
  status              ENUM('Pending','Approved','Rejected','Cancelled','Expired') NOT NULL DEFAULT 'Pending',
  requested_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at          DATETIME NOT NULL,
  handled_by          INT UNSIGNED NULL,
  handled_at          DATETIME NULL,
  reject_reason       VARCHAR(255) NULL,
  pending_computer_id SMALLINT UNSIGNED GENERATED ALWAYS AS (IF(status = 'Pending', computer_id, NULL)) STORED,
  pending_customer_id INT UNSIGNED GENERATED ALWAYS AS (IF(status = 'Pending', customer_id, NULL)) STORED,
  PRIMARY KEY (id),
  UNIQUE KEY uq_req_one_pending_pc  (pending_computer_id),
  UNIQUE KEY uq_req_one_pending_cus (pending_customer_id),
  KEY idx_req_status (status, expires_at),
  CONSTRAINT fk_req_cus FOREIGN KEY (customer_id) REFERENCES customers (id),
  CONSTRAINT fk_req_pc  FOREIGN KEY (computer_id) REFERENCES computers (id),
  CONSTRAINT fk_req_by  FOREIGN KEY (handled_by) REFERENCES users (id),
  CONSTRAINT ck_req_exp CHECK (expires_at > requested_at)
) ENGINE=InnoDB;

-- Priority 3 (optional feature): advance booking of a machine
CREATE TABLE reservations (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  customer_id   INT UNSIGNED NOT NULL,
  computer_id   SMALLINT UNSIGNED NOT NULL,
  reserved_from DATETIME NOT NULL,
  reserved_to   DATETIME NOT NULL,
  status        ENUM('Booked','Cancelled','Used','NoShow') NOT NULL DEFAULT 'Booked',
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_res_cus FOREIGN KEY (customer_id) REFERENCES customers (id),
  CONSTRAINT fk_res_pc  FOREIGN KEY (computer_id) REFERENCES computers (id),
  CONSTRAINT ck_res_time CHECK (reserved_to > reserved_from)
) ENGINE=InnoDB;

-- A session snapshots the price it was opened with, so later price changes never alter old bills.
CREATE TABLE play_sessions (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  session_code       VARCHAR(20) NOT NULL,
  computer_id        SMALLINT UNSIGNED NOT NULL,
  customer_id        INT UNSIGNED NULL,
  guest_name         VARCHAR(100) NULL,
  request_id         INT UNSIGNED NULL,
  opened_by          INT UNSIGNED NOT NULL,
  closed_by          INT UNSIGNED NULL,
  plan_type          ENUM('Hourly','MorningCombo','NightCombo') NOT NULL DEFAULT 'Hourly',
  hourly_rate        BIGINT NOT NULL,
  combo_price        BIGINT NULL,
  combo_end_at       DATETIME NULL,
  discount_percent   TINYINT UNSIGNED NOT NULL DEFAULT 0,
  started_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ended_at           DATETIME NULL,
  billed_minutes     INT NULL,
  status             ENUM('Active','Ended') NOT NULL DEFAULT 'Active',
  active_computer_id SMALLINT UNSIGNED GENERATED ALWAYS AS (IF(status = 'Active', computer_id, NULL)) STORED,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sessions_code (session_code),
  UNIQUE KEY uq_sessions_request (request_id),
  UNIQUE KEY uq_sessions_one_active_per_pc (active_computer_id),
  KEY idx_sessions_customer (customer_id, started_at),
  KEY idx_sessions_started (started_at),
  CONSTRAINT fk_ses_pc  FOREIGN KEY (computer_id) REFERENCES computers (id),
  CONSTRAINT fk_ses_cus FOREIGN KEY (customer_id) REFERENCES customers (id),
  CONSTRAINT fk_ses_req FOREIGN KEY (request_id) REFERENCES play_requests (id),
  CONSTRAINT fk_ses_open  FOREIGN KEY (opened_by) REFERENCES users (id),
  CONSTRAINT fk_ses_close FOREIGN KEY (closed_by) REFERENCES users (id),
  CONSTRAINT ck_ses_rate  CHECK (hourly_rate > 0),
  CONSTRAINT ck_ses_who   CHECK (customer_id IS NOT NULL OR guest_name IS NOT NULL),
  CONSTRAINT ck_ses_pct   CHECK (discount_percent <= 100),
  CONSTRAINT ck_ses_time  CHECK (ended_at IS NULL OR ended_at > started_at),
  CONSTRAINT ck_ses_state CHECK ((status = 'Active' AND ended_at IS NULL) OR (status = 'Ended' AND ended_at IS NOT NULL)),
  CONSTRAINT ck_ses_combo CHECK (
    (plan_type = 'Hourly' AND combo_price IS NULL AND combo_end_at IS NULL)
    OR (plan_type <> 'Hourly' AND combo_price IS NOT NULL AND combo_end_at IS NOT NULL))
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 5. SCM (products, suppliers, stock)
-- ---------------------------------------------------------------------
CREATE TABLE categories (
  id   SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(80) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_categories_name (name)
) ENGINE=InnoDB;

CREATE TABLE suppliers (
  id             SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name           VARCHAR(120) NOT NULL,
  contact_person VARCHAR(100) NULL,
  phone          VARCHAR(20)  NULL,
  email          VARCHAR(120) NULL,
  address        VARCHAR(255) NULL,
  status         ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_suppliers_name (name)
) ENGINE=InnoDB;

-- stock_qty changes ONLY through inventory_transactions (enforced by triggers). BR09: never negative.
CREATE TABLE products (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  sku           VARCHAR(20)  NOT NULL,
  name          VARCHAR(100) NOT NULL,
  category_id   SMALLINT UNSIGNED NOT NULL,
  unit          VARCHAR(20)  NOT NULL,
  cost_price    BIGINT NOT NULL DEFAULT 0,
  sale_price    BIGINT NOT NULL,
  stock_qty     INT NOT NULL DEFAULT 0,
  reorder_level INT NOT NULL DEFAULT 5,
  supplier_id   SMALLINT UNSIGNED NULL,
  status        ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_products_sku (sku),
  CONSTRAINT fk_prod_cat FOREIGN KEY (category_id) REFERENCES categories (id),
  CONSTRAINT fk_prod_sup FOREIGN KEY (supplier_id) REFERENCES suppliers (id),
  CONSTRAINT ck_prod_prices CHECK (cost_price >= 0 AND sale_price >= 0),
  CONSTRAINT ck_prod_stock  CHECK (stock_qty >= 0),
  CONSTRAINT ck_prod_reorder CHECK (reorder_level >= 0)
) ENGINE=InnoDB;

CREATE TABLE purchase_receipts (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  receipt_code VARCHAR(20) NOT NULL,
  supplier_id  SMALLINT UNSIGNED NOT NULL,
  created_by   INT UNSIGNED NOT NULL,
  confirmed_by INT UNSIGNED NULL,
  status       ENUM('Draft','Confirmed','Cancelled') NOT NULL DEFAULT 'Draft',
  total_cost   BIGINT NOT NULL DEFAULT 0,
  note         VARCHAR(255) NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  confirmed_at DATETIME NULL,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_receipts_code (receipt_code),
  CONSTRAINT fk_prc_sup FOREIGN KEY (supplier_id) REFERENCES suppliers (id),
  CONSTRAINT fk_prc_cre FOREIGN KEY (created_by) REFERENCES users (id),
  CONSTRAINT fk_prc_con FOREIGN KEY (confirmed_by) REFERENCES users (id),
  CONSTRAINT ck_prc_total CHECK (total_cost >= 0),
  CONSTRAINT ck_prc_conf  CHECK (status <> 'Confirmed' OR (confirmed_by IS NOT NULL AND confirmed_at IS NOT NULL))
) ENGINE=InnoDB;

CREATE TABLE purchase_details (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  receipt_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  quantity   INT NOT NULL,
  unit_cost  BIGINT NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pd_line (receipt_id, product_id),
  CONSTRAINT fk_pd_rec  FOREIGN KEY (receipt_id) REFERENCES purchase_receipts (id),
  CONSTRAINT fk_pd_prod FOREIGN KEY (product_id) REFERENCES products (id),
  CONSTRAINT ck_pd_qty  CHECK (quantity > 0),
  CONSTRAINT ck_pd_cost CHECK (unit_cost >= 0)
) ENGINE=InnoDB;

-- Manual stock-out (damaged, expired, internal use). Sales stock-out is done through orders.
CREATE TABLE stock_issues (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  issue_code   VARCHAR(20) NOT NULL,
  reason       ENUM('Damaged','Expired','Internal','Other') NOT NULL,
  created_by   INT UNSIGNED NOT NULL,
  confirmed_by INT UNSIGNED NULL,
  status       ENUM('Draft','Confirmed','Cancelled') NOT NULL DEFAULT 'Draft',
  note         VARCHAR(255) NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  confirmed_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_issues_code (issue_code),
  CONSTRAINT fk_si_cre FOREIGN KEY (created_by) REFERENCES users (id),
  CONSTRAINT fk_si_con FOREIGN KEY (confirmed_by) REFERENCES users (id),
  CONSTRAINT ck_si_conf CHECK (status <> 'Confirmed' OR (confirmed_by IS NOT NULL AND confirmed_at IS NOT NULL))
) ENGINE=InnoDB;

CREATE TABLE stock_issue_details (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  issue_id   INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  quantity   INT NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sid_line (issue_id, product_id),
  CONSTRAINT fk_sid_issue FOREIGN KEY (issue_id) REFERENCES stock_issues (id),
  CONSTRAINT fk_sid_prod  FOREIGN KEY (product_id) REFERENCES products (id),
  CONSTRAINT ck_sid_qty   CHECK (quantity > 0)
) ENGINE=InnoDB;

-- Stock ledger: closing = opening + import - export. Never updated or deleted (BR14).
CREATE TABLE inventory_transactions (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id      INT UNSIGNED NOT NULL,
  txn_type        ENUM('Import','Export','Adjustment') NOT NULL,
  quantity_change INT NOT NULL,
  qty_after       INT NOT NULL DEFAULT 0,
  ref_type        ENUM('PurchaseReceipt','StockIssue','Order','Manual') NOT NULL,
  ref_id          INT UNSIGNED NULL,
  note            VARCHAR(255) NULL,
  created_by      INT UNSIGNED NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_invtx_product (product_id, created_at),
  KEY idx_invtx_ref (ref_type, ref_id),
  CONSTRAINT fk_invtx_prod FOREIGN KEY (product_id) REFERENCES products (id),
  CONSTRAINT fk_invtx_by   FOREIGN KEY (created_by) REFERENCES users (id),
  CONSTRAINT ck_invtx_qty  CHECK (quantity_change <> 0),
  CONSTRAINT ck_invtx_after CHECK (qty_after >= 0),
  CONSTRAINT ck_invtx_sign CHECK (
    (txn_type = 'Import' AND quantity_change > 0)
    OR (txn_type = 'Export' AND quantity_change < 0)
    OR txn_type = 'Adjustment')
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 6. ORDERS, INVOICES, PAYMENTS
-- ---------------------------------------------------------------------
-- Website orders must belong to an active play session (delivered to that machine).
-- Counter orders may be take-away (session_id NULL) and are paid immediately.
CREATE TABLE orders (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_code   VARCHAR(20) NOT NULL,
  customer_id  INT UNSIGNED NULL,
  session_id   INT UNSIGNED NULL,
  channel      ENUM('Website','Counter') NOT NULL,
  status       ENUM('Pending','Confirmed','Completed','Cancelled') NOT NULL DEFAULT 'Pending',
  total_amount BIGINT NOT NULL DEFAULT 0,
  note         VARCHAR(255) NULL,
  cancel_reason VARCHAR(255) NULL,
  created_by   INT UNSIGNED NOT NULL,
  confirmed_by INT UNSIGNED NULL,
  completed_by INT UNSIGNED NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  confirmed_at DATETIME NULL,
  completed_at DATETIME NULL,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_orders_code (order_code),
  KEY idx_orders_session (session_id),
  KEY idx_orders_customer (customer_id, created_at),
  CONSTRAINT fk_ord_cus  FOREIGN KEY (customer_id) REFERENCES customers (id),
  CONSTRAINT fk_ord_ses  FOREIGN KEY (session_id) REFERENCES play_sessions (id),
  CONSTRAINT fk_ord_cre  FOREIGN KEY (created_by) REFERENCES users (id),
  CONSTRAINT fk_ord_con  FOREIGN KEY (confirmed_by) REFERENCES users (id),
  CONSTRAINT fk_ord_com  FOREIGN KEY (completed_by) REFERENCES users (id),
  CONSTRAINT ck_ord_total  CHECK (total_amount >= 0),
  CONSTRAINT ck_ord_web    CHECK (channel = 'Counter' OR session_id IS NOT NULL),
  CONSTRAINT ck_ord_cancel CHECK (status <> 'Cancelled' OR cancel_reason IS NOT NULL)
) ENGINE=InnoDB;

CREATE TABLE order_details (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id   INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  quantity   INT NOT NULL,
  unit_price BIGINT NOT NULL,
  line_total BIGINT NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_od_line (order_id, product_id),
  CONSTRAINT fk_od_ord  FOREIGN KEY (order_id) REFERENCES orders (id),
  CONSTRAINT fk_od_prod FOREIGN KEY (product_id) REFERENCES products (id),
  CONSTRAINT ck_od_qty   CHECK (quantity > 0),
  CONSTRAINT ck_od_price CHECK (unit_price >= 0),
  CONSTRAINT ck_od_line  CHECK (line_total = quantity * unit_price)
) ENGINE=InnoDB;

-- One invoice per play session (created when the session opens) or per stand-alone counter order.
-- Open   = session still running; Unpaid = session ended, not fully paid; Paid; Cancelled.
-- paid_amount and the Unpaid->Paid change are maintained by the payments trigger.
CREATE TABLE invoices (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  invoice_code    VARCHAR(20) NOT NULL,
  session_id      INT UNSIGNED NULL,
  order_id        INT UNSIGNED NULL,
  customer_id     INT UNSIGNED NULL,
  promotion_id    SMALLINT UNSIGNED NULL,
  play_amount     BIGINT NOT NULL DEFAULT 0,
  product_amount  BIGINT NOT NULL DEFAULT 0,
  discount_amount BIGINT NOT NULL DEFAULT 0,
  total_amount    BIGINT NOT NULL DEFAULT 0,
  paid_amount     BIGINT NOT NULL DEFAULT 0,
  status          ENUM('Open','Unpaid','Paid','Cancelled') NOT NULL DEFAULT 'Open',
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  finalized_at    DATETIME NULL,
  paid_at         DATETIME NULL,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_invoices_code (invoice_code),
  UNIQUE KEY uq_invoices_session (session_id),
  UNIQUE KEY uq_invoices_order (order_id),
  KEY idx_invoices_status (status),
  KEY idx_invoices_paid_at (paid_at),
  CONSTRAINT fk_inv_ses FOREIGN KEY (session_id) REFERENCES play_sessions (id),
  CONSTRAINT fk_inv_ord FOREIGN KEY (order_id) REFERENCES orders (id),
  CONSTRAINT fk_inv_cus FOREIGN KEY (customer_id) REFERENCES customers (id),
  CONSTRAINT fk_inv_pro FOREIGN KEY (promotion_id) REFERENCES promotions (id),
  CONSTRAINT ck_inv_source CHECK (session_id IS NOT NULL OR order_id IS NOT NULL),
  CONSTRAINT ck_inv_amounts CHECK (play_amount >= 0 AND product_amount >= 0 AND discount_amount >= 0
                                   AND discount_amount <= play_amount + product_amount),
  CONSTRAINT ck_inv_total CHECK (total_amount = play_amount + product_amount - discount_amount),
  CONSTRAINT ck_inv_paid  CHECK (paid_amount >= 0 AND paid_amount <= total_amount),
  CONSTRAINT ck_inv_paidstate CHECK (status <> 'Paid' OR (paid_amount = total_amount AND paid_at IS NOT NULL))
) ENGINE=InnoDB;

-- Ledger of wallet movements. Never updated or deleted. amount > 0 = money in, < 0 = money out.
CREATE TABLE wallet_transactions (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  customer_id   INT UNSIGNED NOT NULL,
  txn_type      ENUM('TopUpOnline','TopUpCash','Payment','Refund','AdjustmentIn','AdjustmentOut') NOT NULL,
  amount        BIGINT NOT NULL,
  balance_after BIGINT NOT NULL DEFAULT 0,
  invoice_id    INT UNSIGNED NULL,
  note          VARCHAR(255) NULL,
  created_by    INT UNSIGNED NOT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_wtx_customer (customer_id, created_at),
  CONSTRAINT fk_wtx_cus FOREIGN KEY (customer_id) REFERENCES customers (id),
  CONSTRAINT fk_wtx_inv FOREIGN KEY (invoice_id) REFERENCES invoices (id),
  CONSTRAINT fk_wtx_by  FOREIGN KEY (created_by) REFERENCES users (id),
  CONSTRAINT ck_wtx_amount CHECK (amount <> 0),
  CONSTRAINT ck_wtx_sign CHECK (
    (txn_type IN ('TopUpOnline','TopUpCash','Refund','AdjustmentIn') AND amount > 0)
    OR (txn_type IN ('Payment','AdjustmentOut') AND amount < 0)),
  CONSTRAINT ck_wtx_after CHECK (balance_after >= 0),
  CONSTRAINT ck_wtx_pay  CHECK (txn_type <> 'Payment' OR invoice_id IS NOT NULL),
  CONSTRAINT ck_wtx_adj  CHECK (txn_type NOT IN ('AdjustmentIn','AdjustmentOut') OR (note IS NOT NULL AND CHAR_LENGTH(note) > 0))
) ENGINE=InnoDB;

-- Payments are immutable. ComboPrepaid = combo paid when the session opens.
CREATE TABLE payments (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  payment_code        VARCHAR(20) NOT NULL,
  invoice_id          INT UNSIGNED NOT NULL,
  method              ENUM('Cash','Wallet') NOT NULL,
  purpose             ENUM('ComboPrepaid','InvoicePayment') NOT NULL DEFAULT 'InvoicePayment',
  amount              BIGINT NOT NULL,
  wallet_txn_id       BIGINT UNSIGNED NULL,
  wallet_pin_verified TINYINT(1) NOT NULL DEFAULT 0,
  received_by         INT UNSIGNED NOT NULL,
  idempotency_key     VARCHAR(64) NULL,
  paid_at             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  note                VARCHAR(255) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_payments_code (payment_code),
  UNIQUE KEY uq_payments_wtx (wallet_txn_id),
  UNIQUE KEY uq_payments_idem (idempotency_key),
  KEY idx_payments_invoice (invoice_id),
  KEY idx_payments_paid_at (paid_at),
  CONSTRAINT fk_pay_inv FOREIGN KEY (invoice_id) REFERENCES invoices (id),
  CONSTRAINT fk_pay_wtx FOREIGN KEY (wallet_txn_id) REFERENCES wallet_transactions (id),
  CONSTRAINT fk_pay_by  FOREIGN KEY (received_by) REFERENCES users (id),
  CONSTRAINT ck_pay_amount CHECK (amount > 0),
  CONSTRAINT ck_pay_wallet CHECK (method <> 'Wallet' OR wallet_txn_id IS NOT NULL)
) ENGINE=InnoDB;

-- Priority 3 (optional feature): loyalty points
CREATE TABLE point_transactions (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  customer_id INT UNSIGNED NOT NULL,
  points      INT NOT NULL,
  reason      VARCHAR(100) NOT NULL,
  invoice_id  INT UNSIGNED NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_pt_cus FOREIGN KEY (customer_id) REFERENCES customers (id),
  CONSTRAINT fk_pt_inv FOREIGN KEY (invoice_id) REFERENCES invoices (id),
  CONSTRAINT ck_pt_points CHECK (points <> 0)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 7. SYSTEM SETTINGS (edited by Admin)
-- ---------------------------------------------------------------------
CREATE TABLE system_settings (
  setting_key   VARCHAR(50)  NOT NULL,
  setting_value VARCHAR(255) NOT NULL,
  description   VARCHAR(255) NULL,
  updated_by    INT UNSIGNED NULL,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (setting_key),
  CONSTRAINT fk_set_by FOREIGN KEY (updated_by) REFERENCES users (id)
) ENGINE=InnoDB;
