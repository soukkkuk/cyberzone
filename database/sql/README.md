# CyberZone – SQL scripts (MySQL 8)

The website does **not** use Laravel migrations. The database `cyberzone` is built from these scripts.

## Import order

| # | File | Content |
|---|------|---------|
| 1 | `01_schema.sql` | Creates the database and all tables |
| 2 | `02_seed.sql` | Master data: roles, permissions, demo accounts, machines, products, prices |
| 3 | `03_triggers.sql` | Triggers (wallet / stock ledgers, no negative balance or stock) |
| 4 | `05_combo_3h.sql` | 3-hour combo price versions + `COMBO_DURATION_MINUTES` |
| 5 | `06_scm_extension.sql` | Purchase receipt status `Ordered` |
| 6 | `07_bom.sql` | Combo products (BOM) + trigger `trg_bom_bi` |
| 7 | `08_demo_sales.sql` | *(optional)* demo take-away orders and restocks |
| 8 | `09_demo_sessions.sql` | *(optional)* demo play sessions |
| 9 | `04_selftest.sql` | Self-test of business rules (run last; should report 74/74 passed) |

Order: **01 → 02 → 03 → 05 → 06 → 07 → (08) → (09) → 04**

Demo accounts use the password `Cyber@123` (stored as bcrypt hashes). Change them before any real use.

Run with phpMyAdmin (Import tab) or the MySQL command line, for example:

```
mysql -u root -p < 01_schema.sql
```
