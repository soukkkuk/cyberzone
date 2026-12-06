<?php
// Usage (inside artisan tinker): $sqlFile = '...'; require 'run_sql.php';
// Splits a .sql file like the mysql client does (understands DELIMITER) and runs each statement.
$text = str_replace("\r\n", "\n", file_get_contents($sqlFile));
$delimiter = ';';
$buffer = '';
$statements = [];
foreach (explode("\n", $text) as $line) {
    if (preg_match('/^\s*DELIMITER\s+(\S+)\s*$/i', $line, $m)) {
        if (trim($buffer) !== '') { $statements[] = $buffer; $buffer = ''; }
        $delimiter = $m[1];
        continue;
    }
    if (preg_match('/^\s*--/', $line)) {
        continue;
    }
    $buffer .= $line."\n";
    while (($pos = strpos($buffer, $delimiter)) !== false) {
        $statements[] = substr($buffer, 0, $pos);
        $buffer = substr($buffer, $pos + strlen($delimiter));
    }
}
if (trim($buffer) !== '') { $statements[] = $buffer; }
$n = 0;
foreach ($statements as $sql) {
    $sql = trim($sql);
    if ($sql === '') continue;
    if (stripos($sql, 'SELECT') === 0) { $rows = DB::select($sql); echo json_encode($rows).PHP_EOL; $n++; continue; }
    if (stripos($sql, "CALL") === 0) { $st = DB::connection()->getPdo()->query($sql); do { $r = $st->fetchAll(PDO::FETCH_ASSOC); if ($r) echo json_encode($r).PHP_EOL; } while ($st->nextRowset()); $st->closeCursor(); $n++; continue; }
    DB::unprepared($sql);
    $n++;
}
echo "ran $n statements".PHP_EOL;
