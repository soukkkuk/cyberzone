-- =====================================================================
-- CyberZone - File 5: COMBO 3 HOURS (price update, 02/12/2026)
-- Run AFTER 01, 02, 03 (04_selftest can be run before or after this file).
-- If you re-import 01 + 02 to reset the database, run this file again.
--
-- Decision (Q7, Q7b, Q7c):
--   * Every combo lasts 3 hours. Play time beyond 3 hours is charged at the hourly price.
--   * Morning combo window 06:00-18:00, evening combo window 18:00-06:00.
--   * The 3 hours must fit inside the window, so the morning combo can start
--     06:00-15:00 and the evening combo 18:00-03:00 (checked by the application).
--   * Prices: A&R 40,000 / 50,000 ; STREAM 60,000 / 69,000.
--
-- Nothing is deleted or updated: the old combo prices stay in pricing_plans as history.
-- The application always uses the newest version with effective_from <= today.
-- Safe to run twice (duplicates are ignored).
-- =====================================================================
USE cyberzone;
SET NAMES utf8mb4;

INSERT INTO pricing_plans (computer_type_id, plan_type, price, window_start, window_end, effective_from) VALUES
((SELECT id FROM computer_types WHERE code = 'AR'),     'MorningCombo', 40000, '06:00:00', '18:00:00', '2026-12-02'),
((SELECT id FROM computer_types WHERE code = 'AR'),     'NightCombo',   50000, '18:00:00', '06:00:00', '2026-12-02'),
((SELECT id FROM computer_types WHERE code = 'STREAM'), 'MorningCombo', 60000, '06:00:00', '18:00:00', '2026-12-02'),
((SELECT id FROM computer_types WHERE code = 'STREAM'), 'NightCombo',   69000, '18:00:00', '06:00:00', '2026-12-02')
ON DUPLICATE KEY UPDATE id = id;

INSERT INTO system_settings (setting_key, setting_value, description) VALUES
('COMBO_DURATION_MINUTES', '180', 'Every combo lasts this many minutes and must fit inside its time window')
ON DUPLICATE KEY UPDATE setting_key = setting_key;

-- Check: the price list in force today (expect 2 Hourly + 4 combos 40K/50K/60K/69K)
SELECT t.code AS zone, p.plan_type, p.price, p.window_start, p.window_end, p.effective_from
FROM pricing_plans p
JOIN computer_types t ON t.id = p.computer_type_id
WHERE p.is_active = 1
  AND p.effective_from = (SELECT MAX(p2.effective_from) FROM pricing_plans p2
                          WHERE p2.computer_type_id = p.computer_type_id AND p2.plan_type = p.plan_type
                            AND p2.is_active = 1 AND p2.effective_from <= CURDATE())
ORDER BY t.id, p.plan_type;
