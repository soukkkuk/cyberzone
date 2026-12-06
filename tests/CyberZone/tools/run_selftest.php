<?php
// Runs 04_selftest.sql through Laravel's DB connection (the file itself rolls back all test data).
$sql = file_get_contents(rtrim(getenv('CZ_SQL_DIR') ?: 'C:/My work sk/WebZone', '/').'/04_selftest.sql');
preg_match('/CREATE PROCEDURE cz_selftest\(\).*?END\$\$/s', $sql, $m);
$body = substr($m[0], 0, -2);
DB::unprepared('DROP PROCEDURE IF EXISTS cz_selftest');
DB::unprepared($body);
$pdo = DB::connection()->getPdo();
$stmt = $pdo->query('CALL cz_selftest()');
$rows = [];
do { $r = $stmt->fetchAll(PDO::FETCH_ASSOC); if ($r) $rows = $r; } while ($stmt->nextRowset());
$stmt->closeCursor();
DB::unprepared('DROP PROCEDURE IF EXISTS cz_selftest');
foreach ($rows as $row) echo $row['test_no'].' | '.$row['test_name'].' | '.$row['result'].PHP_EOL;
