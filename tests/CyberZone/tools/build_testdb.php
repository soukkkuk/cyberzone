<?php
// Builds a SEPARATE database `cyberzone_test` from the official SQL files (01,02,03,05,06,07 - no demo sales).
// The real database `cyberzone` is never touched: every database name is rewritten and checked before running.
// Run:  DB_DATABASE=cyberzone_test php artisan tinker --execute="require '.../build_testdb.php';"
$target = 'cyberzone_test';
if (config('database.connections.mysql.database') !== $target) {
    throw new RuntimeException('Refusing to run: the connection must point to '.$target);
}

$cfg = config('database.connections.mysql');
$pdo = new PDO("mysql:host={$cfg['host']};port={$cfg['port']}", $cfg['username'], $cfg['password']);
$pdo->exec("CREATE DATABASE IF NOT EXISTS `$target` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
DB::purge('mysql');

$dir = rtrim(getenv('CZ_SQL_DIR') ?: 'C:/My work sk/WebZone', '/').'/'; // folder of the official .sql files
foreach (['01_schema.sql', '02_seed.sql', '03_triggers.sql', '05_combo_3h.sql', '06_scm_extension.sql', '07_bom.sql'] as $file) {
    $text = file_get_contents($dir.$file);
    $text = str_replace(
        ['CREATE DATABASE IF NOT EXISTS cyberzone ', 'USE cyberzone;', "SCHEMA = 'cyberzone'", "TABLE_SCHEMA='cyberzone'"],
        ["CREATE DATABASE IF NOT EXISTS $target ", "USE $target;", "SCHEMA = '$target'", "TABLE_SCHEMA='$target'"],
        $text
    );
    // safety: no line outside comments may still name the real database (emails like x@cyberzone.test are fine)
    foreach (explode("\n", $text) as $line) {
        if (! preg_match('/^\s*--/', $line) && preg_match('/(?<![@\w])cyberzone(?![\w.])/', $line)) {
            throw new RuntimeException("Unsafe line in $file: $line");
        }
    }
    $tmp = sys_get_temp_dir().'/cz_test_'.$file;
    file_put_contents($tmp, $text);
    $sqlFile = $tmp;
    ob_start();
    require __DIR__.'/run_sql.php';
    $out = ob_get_clean();
    echo $file.': '.trim(substr($out, strrpos($out, 'ran'))).PHP_EOL;
}
echo 'test db = '.DB::selectOne('select database() d')->d.', triggers = '.count(DB::select("SELECT 1 FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA='$target'")).PHP_EOL;
