<?php
declare(strict_types=1);
// Read-only staging diagnostic; never a public endpoint. No credentials or DB names printed.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
if ($argc !== 3 || !in_array($argv[1], ['--before','--after'], true) || !preg_match('/^[A-Za-z0-9_]{1,64}$/D', $argv[2])) {
    fwrite(STDERR, "Usage: php staging-preflight.php --before|--after EXPECTED_STAGING_DB\n");
    exit(2);
}
$failures=0;
function gate(string $label, bool $ok): bool {
    global $failures;
    echo ($ok?'PASS':'FAIL')." | ".$label.PHP_EOL;
    if (!$ok) $failures++;
    return $ok;
}
gate('PHP 8.4 CLI (reference runtime)', PHP_MAJOR_VERSION === 8 && PHP_MINOR_VERSION === 4);
foreach (['pdo_mysql','openssl','intl','session','json','ctype','iconv'] as $ext) gate("Extension: $ext", extension_loaded($ext));
gate('Composer vendor exists', is_file(__DIR__.'/../vendor/autoload.php'));
gate('Public index and Apache rewrite present', is_file(__DIR__.'/../public/index.php') && is_file(__DIR__.'/../public/.htaccess'));
try { require __DIR__.'/../config/hosting.php'; }
catch (Throwable) { gate('Private configuration loads',false); exit(1); }
$secret=(string)getenv('APP_SECRET');
gate('APP_SECRET supplied (length and placeholder check only)', strlen($secret)>=32 && !str_starts_with($secret,'REPLACE_'));
unset($secret);
gate('APP_ENV prod or default', getenv('APP_ENV')===false || getenv('APP_ENV')==='prod');
foreach (['MAIL_DELIVERY_ENABLED','MAIL_OPEN_TRACKING_ENABLED','MALI_SANDBOX_WEBHOOK_ENABLED'] as $flag) gate("$flag explicitly OFF", getenv($flag)==='0');
gate('PHP mock driver explicitly selected', getenv('AI_MOCK_DRIVER')==='php');
foreach (['AI_MOCK_URL','AI_MOCK_INTERNAL_KEY','MALI_SANDBOX_WEBHOOK_KEYS'] as $key) gate("$key absent", getenv($key)===false || getenv($key)==='');
gate('Privileged MFA policy ON', getenv('MALI_REQUIRE_PRIVILEGED_MFA')==='1');
gate('Default packaged migration directory', getenv('MIGRATION_DIR')===false || getenv('MIGRATION_DIR')==='');
gate('MySQL credentials supplied (not displayed)', str_starts_with((string)getenv('DATABASE_DSN'),'mysql:') && (string)getenv('DATABASE_USER')!=='' && (string)getenv('DATABASE_PASSWORD')!=='');
if ($failures) { echo "STOP: correct prerequisites before DB connection.\n"; exit(1); }
try {
    require __DIR__.'/../vendor/autoload.php';
    $db=\App\Database\Connection::open();
    if (!gate('Connected to operator-specified isolated database',hash_equals($argv[2],(string)$db->query('SELECT DATABASE()')->fetchColumn()))) exit(1);
    $v=(string)$db->query('SELECT VERSION()')->fetchColumn();
    if (!gate('MySQL 8.4 reference version (not MariaDB)', preg_match('/^8\.4\./',$v)===1 && stripos($v,'mariadb')===false)) exit(1);
    $files=glob(__DIR__.'/../../database/[0-9][0-9][0-9]_*.sql');sort($files,SORT_STRING);
    $expected=[];
    foreach ($files as $f) $expected[basename($f)]=hash_file('sha256',$f);
    if (!gate('Packaged migrations 001–019 present',count($expected)===19 && array_key_last($expected)==='019_enterprise_readiness.sql' && array_map(fn($n)=>substr($n,0,3),array_keys($expected))===array_map(fn($n)=>sprintf('%03d',$n),range(1,19)))) exit(1);
    $tables=$db->query('SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchAll(PDO::FETCH_COLUMN);
    $records=[];
    if (in_array('schema_migrations',$tables,true)) {
        $records=$db->query('SELECT version,checksum,state FROM schema_migrations ORDER BY version')->fetchAll(PDO::FETCH_ASSOC);
    }
    $prefix=array_slice(array_keys($expected),0,count($records));
    $valid=array_column($records,'version')===$prefix;
    foreach ($records as $row) $valid=$valid && $row['state']==='applied' && isset($expected[$row['version']]) && hash_equals($expected[$row['version']],$row['checksum']);
    if (!gate('Migration journal is an intact applied prefix', $valid)) exit(1);
    if ($argv[1]==='--before') gate('Empty DB or previously journaled schema', count($records)>0 || count(array_diff($tables,['schema_migrations']))===0);
    else gate('All 19 migrations applied',count($records)===19);
} catch (Throwable) {
    gate('DB/config/schema readable (details suppressed)',false);
}
echo $failures ? "STOP: prerequisite failure. No changes made.\n" : "PASS: CLI checks only. Web handler, isolation, backup and UAT still require human verification.\n";
exit($failures?1:0);
