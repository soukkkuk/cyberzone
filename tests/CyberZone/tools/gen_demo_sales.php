<?php
// Generates 08_demo_sales.sql : a fixed (seeded) 28-day simulation of take-away sales and weekly restocking.
// Usage: php gen_demo_sales.php > "C:/My work sk/WebZone/08_demo_sales.sql"
mt_srand(2026);

// starting stock = seed data (02_seed.sql); supplier of each product; average units per day
$products = [
    // sku => [stock, supplier_id, mean/day, reorder]
    'DR001' => [50, 1, 4.0, 12], 'DR002' => [40, 1, 3.0, 12], 'DR003' => [30, 1, 2.5, 10], 'DR004' => [24, 1, 1.8, 8],
    'DR005' => [60, 2, 2.5, 15], 'DR006' => [36, 2, 2.0, 10], 'NO001' => [40, 3, 2.5, 10], 'NO002' => [30, 3, 2.0, 10],
    'NO003' => [30, 3, 1.5, 10], 'SN001' => [40, 3, 1.8, 10], 'SN002' => [20, 3, 0.9, 6], 'SN003' => [4, 3, 0.8, 6],
];
$combo = ['CB001' => ['NO001' => 1, 'DR005' => 1, 'SN001' => 1]];
$comboMean = 1.6;
$noRestockLastWeek = ['DR004', 'NO002', 'SN003', 'DR003']; // stay low so planning has something to suggest
$staff = [3, 4, 5, 6, 7];

$stock = array_map(fn ($p) => $p[0], $products);
$sql = [];
$v = fn (string $sku) => '@p_'.$sku;

function draw(float $mean): int
{
    // simple noisy demand around the mean (never negative)
    $x = $mean + (mt_rand(-100, 100) / 100) * max(1.0, $mean * 0.6);

    return max(0, (int) round($x));
}

$orderSeq = 0;
for ($k = 28; $k >= 1; $k--) {
    $day = "DATE_SUB(CURDATE(), INTERVAL $k DAY)";
    $weekend = in_array((int) date('N', strtotime("-$k day")), [6, 7], true) ? 1.3 : 1.0; // only shapes the demo

    // ---- weekly restock (k = 28, 21, 14, 7) ----
    if ($k % 7 === 0) {
        $bySupplier = [];
        foreach ($products as $sku => [$s0, $sup, $mean, $reorder]) {
            if ($k === 7 && in_array($sku, $noRestockLastWeek, true)) {
                continue;
            }
            $target = (int) ceil($mean * 7 * 2 + $reorder + ($sku === 'NO001' || $sku === 'DR005' || $sku === 'SN001' ? $comboMean * 14 : 0));
            if ($stock[$sku] < $target) {
                $qty = (int) (ceil(($target - $stock[$sku]) / 6) * 6);
                $bySupplier[$sup][$sku] = $qty;
            }
        }
        foreach ($bySupplier as $sup => $lines) {
            $sql[] = "  SET @ts = TIMESTAMP($day, '07:30:00');";
            $sql[] = "  INSERT INTO purchase_receipts (receipt_code, supplier_id, created_by, ordered_by, confirmed_by, status, total_cost, note, created_at, ordered_at, expected_date, confirmed_at)"
                ." VALUES (CONCAT('DPR', DATE_FORMAT($day, '%y%m%d'), '-$sup'), $sup, 2, 2, 2, 'Confirmed', 0, 'Demo weekly restock', @ts - INTERVAL 2 DAY, @ts - INTERVAL 2 DAY, $day, @ts);";
            $sql[] = '  SET @rid = LAST_INSERT_ID();';
            foreach ($lines as $sku => $qty) {
                $sql[] = "  INSERT INTO purchase_details (receipt_id, product_id, quantity, unit_cost) VALUES (@rid, {$v($sku)}, $qty, (SELECT cost_price FROM products WHERE id = {$v($sku)}));";
                $sql[] = "  INSERT INTO inventory_transactions (product_id, txn_type, quantity_change, ref_type, ref_id, note, created_by, created_at) VALUES ({$v($sku)}, 'Import', $qty, 'PurchaseReceipt', @rid, 'Demo weekly restock', 2, @ts);";
                $stock[$sku] += $qty;
            }
            $sql[] = '  UPDATE purchase_receipts SET total_cost = (SELECT SUM(quantity * unit_cost) FROM purchase_details WHERE receipt_id = @rid) WHERE id = @rid;';
        }
    }

    // ---- demand of the day, limited by stock ----
    $units = [];
    foreach ($products as $sku => [$s0, $sup, $mean]) {
        $q = min(draw($mean * $weekend), $stock[$sku]);
        if ($q > 0) {
            $units[$sku] = $q;
            $stock[$sku] -= $q;
        }
    }
    $cq = draw($comboMean * $weekend);
    foreach ($combo['CB001'] as $c => $n) {
        $cq = min($cq, intdiv($stock[$c], $n));
    }
    if ($cq > 0) {
        $units['CB001'] = $cq;
        foreach ($combo['CB001'] as $c => $n) {
            $stock[$c] -= $cq * $n;
        }
    }

    // ---- split the day's units into small take-away orders ----
    $hour = 8;
    $daySeq = 0;
    while ($units) {
        $daySeq++;
        $orderSeq++;
        $hour = min(23, $hour + mt_rand(0, 2));
        $time = sprintf('%02d:%02d:00', $hour, mt_rand(0, 59));
        $by = $staff[$orderSeq % count($staff)];
        $code = "CONCAT('DORD', DATE_FORMAT($day, '%y%m%d'), '-".str_pad((string) $daySeq, 3, '0', STR_PAD_LEFT)."')";
        $sql[] = "  SET @ts = TIMESTAMP($day, '$time');";
        $sql[] = "  INSERT INTO orders (order_code, channel, status, note, created_by, created_at) VALUES ($code, 'Counter', 'Pending', 'Demo sale', $by, @ts);";
        $sql[] = '  SET @oid = LAST_INSERT_ID();';

        $types = array_keys($units);
        shuffle($types);
        foreach (array_slice($types, 0, mt_rand(1, 2)) as $sku) {
            $q = min($units[$sku], mt_rand(1, 3));
            $units[$sku] -= $q;
            if ($units[$sku] === 0) {
                unset($units[$sku]);
            }
            $price = "(SELECT sale_price FROM products WHERE id = {$v($sku)})";
            $sql[] = "  INSERT INTO order_details (order_id, product_id, quantity, unit_price, line_total) VALUES (@oid, {$v($sku)}, $q, $price, $q * $price);";
            $moves = $sku === 'CB001' ? array_map(fn ($n) => $n * $q, $combo['CB001']) : [$sku => $q];
            foreach ($moves as $msku => $mq) {
                $note = $sku === 'CB001' ? "CONCAT('Gamer Combo x$q in ', $code)" : "CONCAT('Sold in order ', $code)";
                $sql[] = "  INSERT INTO inventory_transactions (product_id, txn_type, quantity_change, ref_type, ref_id, note, created_by, created_at) VALUES ({$v($msku)}, 'Export', -$mq, 'Order', @oid, $note, $by, @ts);";
            }
        }
        $sql[] = '  SET @tot = (SELECT SUM(line_total) FROM order_details WHERE order_id = @oid);';
        $sql[] = "  UPDATE orders SET total_amount = @tot, status = 'Completed', confirmed_by = $by, confirmed_at = @ts, completed_by = $by, completed_at = @ts WHERE id = @oid;";
        $sql[] = "  INSERT INTO invoices (invoice_code, order_id, product_amount, total_amount, status, created_at, finalized_at) VALUES (REPLACE($code, 'DORD', 'DINV'), @oid, @tot, @tot, 'Unpaid', @ts, @ts);";
        $sql[] = "  INSERT INTO payments (payment_code, invoice_id, method, purpose, amount, received_by, paid_at, note) VALUES (REPLACE($code, 'DORD', 'DPAY'), LAST_INSERT_ID(), 'Cash', 'InvoicePayment', @tot, $by, @ts, 'Demo sale');";
    }
}

// one receipt sent to the supplier but not received yet -> "incoming stock" on the planning page
$sql[] = "  SET @ts = TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY), '18:00:00');";
$sql[] = "  INSERT INTO purchase_receipts (receipt_code, supplier_id, created_by, ordered_by, status, total_cost, note, created_at, ordered_at, expected_date)"
    ." VALUES (CONCAT('DPR', DATE_FORMAT(CURDATE(), '%y%m%d'), '-ORD'), 3, 2, 2, 'Ordered', 0, 'Demo: ordered, waiting for delivery', @ts, @ts, DATE_ADD(CURDATE(), INTERVAL 1 DAY));";
$sql[] = '  SET @rid = LAST_INSERT_ID();';
$sql[] = '  INSERT INTO purchase_details (receipt_id, product_id, quantity, unit_cost) VALUES (@rid, @p_NO002, 12, (SELECT cost_price FROM products WHERE id = @p_NO002));';
$sql[] = '  UPDATE purchase_receipts SET total_cost = (SELECT SUM(quantity * unit_cost) FROM purchase_details WHERE receipt_id = @rid) WHERE id = @rid;';

$ids = implode("\n", array_map(fn ($sku) => "  SELECT id INTO @p_$sku FROM products WHERE sku = '$sku';", array_merge(array_keys($products), ['CB001'])));
$body = implode("\n", $sql);
$final = implode(', ', array_map(fn ($s, $q) => "$s $q", array_keys($stock), $stock));
$generated = date('Y-m-d');

echo <<<SQL
-- =====================================================================
-- CyberZone - File 8: DEMO SALES HISTORY (for the Inventory Replenishment Planning page)
-- Run order: 01 -> 02 -> 03 -> 05 -> 06 -> 07 -> 08 -> 04
-- OPTIONAL: demo data only. Skip this file if you want an empty sales history.
--
-- Decision Q15c: about 4 weeks of take-away sales (Completed orders, incl. Gamer Combo),
-- each with its Paid invoice and cash payment, plus weekly restock receipts and one
-- receipt still "Ordered" (incoming stock). Dates are relative to the day you run it
-- (the 28 days before today), so the planning page always has data.
-- Stock moves ONLY through inventory_transactions (Import / Export), exactly like the website.
-- Expected stock after loading a fresh database: $final
--
-- Everything runs in ONE transaction: if anything fails, nothing is saved.
-- Running it a second time does nothing (it only prints "already loaded").
-- Generated by a fixed (seeded) simulation on $generated.
-- =====================================================================
USE cyberzone;
SET NAMES utf8mb4;

DROP PROCEDURE IF EXISTS cz_load_demo_sales;
DELIMITER \$\$
CREATE PROCEDURE cz_load_demo_sales()
BEGIN
  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  IF EXISTS (SELECT 1 FROM orders WHERE note = 'Demo sale') THEN
    SELECT 'Demo sales are already loaded - nothing was changed' AS info;
  ELSE
$ids

  START TRANSACTION;
$body
  COMMIT;
  END IF;
END\$\$
DELIMITER ;

CALL cz_load_demo_sales();
DROP PROCEDURE IF EXISTS cz_load_demo_sales;

-- Check: demo orders, units sold per product in the last 28 days, and stock now
SELECT COUNT(*) AS demo_orders, SUM(total_amount) AS demo_revenue FROM orders WHERE note = 'Demo sale';
SELECT p.sku, p.name, p.stock_qty, p.reorder_level,
       -COALESCE(SUM(CASE WHEN t.ref_type = 'Order' AND t.created_at >= CURDATE() - INTERVAL 28 DAY THEN t.quantity_change END), 0) AS used_28_days
FROM products p LEFT JOIN inventory_transactions t ON t.product_id = p.id
WHERE p.product_kind = 'Stock'
GROUP BY p.id, p.sku, p.name, p.stock_qty, p.reorder_level
ORDER BY p.sku;

SQL;
