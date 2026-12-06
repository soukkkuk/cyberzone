<?php
// Generates 09_demo_sessions.sql : seeded 28-day simulation of ended + paid play sessions.
// Usage: php gen_demo_sessions.php > "C:/My work sk/WebZone/09_demo_sessions.sql"
mt_srand(909);

$pcs = [];
for ($i = 1; $i <= 25; $i++) {
    $pcs[] = sprintf('PC%02d', $i);
}
$rate = fn (string $pc) => (int) substr($pc, 2) <= 20 ? 20000 : 27000;
$comboPrice = fn (string $pc, string $plan) => (int) substr($pc, 2) <= 20
    ? ($plan === 'MorningCombo' ? 40000 : 50000)
    : ($plan === 'MorningCombo' ? 60000 : 69000);
$members = ['CUS0001' => 0, 'CUS0002' => 0, 'CUS0003' => 0, 'CUS0004' => 5, 'CUS0005' => 0, 'CUS0006' => 3]; // tier % (seed)
$staff = [3, 4, 5, 6, 7];
$guests = ['Minh', 'Tuan', 'Huy', 'Long', 'Khoa', 'Phuc', 'Nam', 'Bao', 'Duc', 'Quang', 'Hieu', 'Thanh', 'Vinh', 'Son', 'Tai'];

function blocks(int $minutes): int
{
    return intdiv($minutes + 14, 15);
}

$sql = [];
$seq = 0;
$sessions = 0;

for ($k = 28; $k >= 1; $k--) {
    $day = "DATE_SUB(CURDATE(), INTERVAL $k DAY)";
    $busyMember = []; // member => minute until which they are playing (same day)
    $daySeq = 0;

    foreach ($pcs as $pc) {
        $t = mt_rand(8 * 60, 13 * 60); // first start between 08:00 and 13:00
        $count = mt_rand(0, 3);
        for ($n = 0; $n < $count; $n++) {
            $isCombo = mt_rand(1, 100) <= 30;
            if ($isCombo) {
                // morning combo can start until 15:00, evening combo from 18:00; must end the same day
                if ($t <= 15 * 60) {
                    $plan = 'MorningCombo';
                } elseif ($t >= 18 * 60 && $t <= 20 * 60 + 30) {
                    $plan = 'NightCombo';
                } else {
                    $isCombo = false;
                }
            }
            $dur = $isCombo ? 180 + (mt_rand(1, 100) <= 35 ? mt_rand(5, 50) : 0) : mt_rand(30, 210);
            if ($t + $dur > 23 * 60 + 50) {
                break;
            }

            // who plays: about 30% members (one machine at a time per member)
            $member = null;
            if (mt_rand(1, 100) <= 30) {
                $cands = array_keys(array_filter($members, fn ($x, $code) => ($busyMember[$code] ?? 0) <= $t, ARRAY_FILTER_USE_BOTH));
                if ($cands) {
                    $member = $cands[array_rand($cands)];
                    $busyMember[$member] = $t + $dur + 10;
                }
            }
            $pct = $member ? $members[$member] : 0;
            $r = $rate($pc);
            $by = $staff[mt_rand(0, 4)];
            $daySeq++;
            $sessions++;
            $start = sprintf('%02d:%02d:00', intdiv($t, 60), $t % 60);
            $codeExpr = "CONCAT('DS', DATE_FORMAT($day, '%y%m%d'), '-".str_pad((string) $daySeq, 3, '0', STR_PAD_LEFT)."')";
            $who = $member ? "(SELECT id FROM customers WHERE customer_code = '$member'), NULL" : "NULL, '".$guests[array_rand($guests)]."'";
            $cust = $member ? "(SELECT id FROM customers WHERE customer_code = '$member')" : 'NULL';

            $hourly = function () use ($dur, $r, $pct, $codeExpr, $who, $cust, $by, $pc, $member) {
                $b = blocks($dur);
                $charge = $b * intdiv($r, 4);
                $disc = intdiv($charge * $pct, 100);
                $total = $charge - $disc;
                $s = [
                    "    INSERT INTO play_sessions (session_code, computer_id, customer_id, guest_name, opened_by, plan_type, hourly_rate, discount_percent, started_at, status) VALUES ($codeExpr, @pc_$pc, $who, $by, 'Hourly', $r, $pct, @st, 'Active');",
                    '    SET @sid = LAST_INSERT_ID();',
                    "    INSERT INTO invoices (invoice_code, session_id, customer_id, status, created_at) VALUES (REPLACE($codeExpr, 'DS', 'DSI'), @sid, $cust, 'Open', @st);",
                    '    SET @iid = LAST_INSERT_ID();',
                    '    UPDATE play_sessions SET status = \'Ended\', ended_at = @en, billed_minutes = '.($b * 15).", closed_by = $by WHERE id = @sid;",
                    "    UPDATE invoices SET play_amount = $charge, discount_amount = $disc, total_amount = $total, status = 'Unpaid', finalized_at = @en WHERE id = @iid;",
                    "    INSERT INTO payments (payment_code, invoice_id, method, purpose, amount, received_by, paid_at, note) VALUES (REPLACE($codeExpr, 'DS', 'DSP'), @iid, 'Cash', 'InvoicePayment', $total, $by, @en, 'Demo session');",
                ];
                if ($member && intdiv($total, 10000) > 0) {
                    $pts = intdiv($total, 10000);
                    $s[] = "    INSERT INTO point_transactions (customer_id, points, reason, invoice_id, created_at) VALUES ($cust, $pts, CONCAT('Paid invoice ', REPLACE($codeExpr, 'DS', 'DSI')), @iid, @en);";
                    $s[] = "    UPDATE customers SET points = points + $pts WHERE customer_code = '$member';";
                }

                return implode("\n", $s);
            };

            $sql[] = "  SET @st = TIMESTAMP($day, '$start'); SET @en = @st + INTERVAL $dur MINUTE;";
            if (! $isCombo) {
                $sql[] = $hourly();
            } else {
                $cp = $comboPrice($pc, $plan);
                $otBlocks = blocks(max(0, $dur - 180));
                $ot = $otBlocks * intdiv($r, 4);
                $disc = intdiv($ot * $pct, 100);
                $total = $cp + $ot - $disc;
                $c = [
                    "    INSERT INTO play_sessions (session_code, computer_id, customer_id, guest_name, opened_by, plan_type, hourly_rate, combo_price, combo_end_at, discount_percent, started_at, status) VALUES ($codeExpr, @pc_$pc, $who, $by, '$plan', $r, $cp, @st + INTERVAL 180 MINUTE, $pct, @st, 'Active');",
                    '    SET @sid = LAST_INSERT_ID();',
                    "    INSERT INTO invoices (invoice_code, session_id, customer_id, play_amount, total_amount, status, created_at) VALUES (REPLACE($codeExpr, 'DS', 'DSI'), @sid, $cust, $cp, $cp, 'Open', @st);",
                    '    SET @iid = LAST_INSERT_ID();',
                    "    INSERT INTO payments (payment_code, invoice_id, method, purpose, amount, received_by, paid_at, note) VALUES (REPLACE($codeExpr, 'DS', 'DSC'), @iid, 'Cash', 'ComboPrepaid', $cp, $by, @st, 'Demo combo prepaid');",
                    '    UPDATE play_sessions SET status = \'Ended\', ended_at = @en, billed_minutes = '.(180 + $otBlocks * 15).", closed_by = $by WHERE id = @sid;",
                ];
                if ($total === $cp) {
                    $c[] = "    UPDATE invoices SET status = 'Paid', paid_at = @en, finalized_at = @en WHERE id = @iid;";
                } else {
                    $c[] = '    UPDATE invoices SET play_amount = '.($cp + $ot).", discount_amount = $disc, total_amount = $total, status = 'Unpaid', finalized_at = @en WHERE id = @iid;";
                    $c[] = "    INSERT INTO payments (payment_code, invoice_id, method, purpose, amount, received_by, paid_at, note) VALUES (REPLACE($codeExpr, 'DS', 'DSP'), @iid, 'Cash', 'InvoicePayment', ".($total - $cp).", $by, @en, 'Demo overtime');";
                }
                if ($member && intdiv($total, 10000) > 0) {
                    $pts = intdiv($total, 10000);
                    $c[] = "    INSERT INTO point_transactions (customer_id, points, reason, invoice_id, created_at) VALUES ($cust, $pts, CONCAT('Paid invoice ', REPLACE($codeExpr, 'DS', 'DSI')), @iid, @en);";
                    $c[] = "    UPDATE customers SET points = points + $pts WHERE customer_code = '$member';";
                }
                // 3-hour combos exist only from 2026-12-02 (file 05); before that the session is billed by the hour
                $sql[] = "  IF $day >= '2026-12-02' THEN\n".implode("\n", $c)."\n  ELSE\n".$hourly()."\n  END IF;";
            }
            $t += $dur + mt_rand(10, 120);
        }
    }
}

$pcIds = implode("\n", array_map(fn ($pc) => "  SELECT id INTO @pc_$pc FROM computers WHERE code = '$pc';", $pcs));
$body = implode("\n", $sql);
$generated = date('Y-m-d');

echo <<<SQL
-- =====================================================================
-- CyberZone - File 9: DEMO PLAY SESSIONS (for the reports and dashboard)
-- Run order: 01 -> 02 -> 03 -> 05 -> 06 -> 07 -> 08 -> 09 -> 04
-- OPTIONAL: demo data only. Run it when NO play session is active (all machines Available).
--
-- Decision Q19a: about 4 weeks of ended and fully paid play sessions on the 25 machines
-- ($sessions sessions; hourly and 3-hour combos, walk-in guests and members with their tier
-- discount, cash payments, loyalty points for members). Dates are the 28 days before today.
-- Every row goes through the normal rules: sessions are opened as Active and then Ended
-- (triggers set the machine InUse and back to Available), invoices are Open -> Unpaid -> Paid
-- through payments. Before 2026-12-02 (when 3-hour combos started, file 05) combo slots are
-- billed by the hour, like the price list of that time.
--
-- Everything runs in ONE transaction: if anything fails, nothing is saved.
-- Running it a second time does nothing (it only prints "already loaded").
-- Generated by a fixed (seeded) simulation on $generated.
-- =====================================================================
USE cyberzone;
SET NAMES utf8mb4;

DROP PROCEDURE IF EXISTS cz_load_demo_sessions;
DELIMITER \$\$
CREATE PROCEDURE cz_load_demo_sessions()
BEGIN
  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  IF EXISTS (SELECT 1 FROM play_sessions WHERE session_code LIKE 'DS%') THEN
    SELECT 'Demo sessions are already loaded - nothing was changed' AS info;
  ELSEIF EXISTS (SELECT 1 FROM play_sessions WHERE status = 'Active') THEN
    SELECT 'Some sessions are still active - end them first, nothing was changed' AS info;
  ELSE
$pcIds

  START TRANSACTION;
$body
  COMMIT;
  END IF;
END\$\$
DELIMITER ;

CALL cz_load_demo_sessions();
DROP PROCEDURE IF EXISTS cz_load_demo_sessions;

-- Check: demo sessions, paid play revenue, points given
SELECT COUNT(*) AS demo_sessions, SUM(plan_type <> 'Hourly') AS combo_sessions FROM play_sessions WHERE session_code LIKE 'DS%';
SELECT COUNT(*) AS paid_invoices, SUM(total_amount) AS play_revenue FROM invoices WHERE invoice_code LIKE 'DSI%' AND status = 'Paid';
SELECT customer_code, points FROM customers ORDER BY id;

SQL;
