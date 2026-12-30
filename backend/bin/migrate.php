<?php
declare(strict_types=1);
use App\Database\Connection;
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../config/hosting.php';
require __DIR__.'/../vendor/autoload.php';
$db=Connection::open();
$dir=getenv('MIGRATION_DIR') ?: __DIR__.'/../../database';
$files=glob($dir.'/[0-9][0-9][0-9]_*.sql'); sort($files,SORT_STRING);
if (!$files) throw new RuntimeException('No SQL migrations found');
$lock=$db->query("SELECT GET_LOCK(CONCAT('mali-migrate:',LEFT(SHA2(DATABASE(),256),40)),10)")->fetchColumn();
if ((int)$lock !== 1) throw new RuntimeException('Migration lock unavailable');
try {
    $db->exec("CREATE TABLE IF NOT EXISTS schema_migrations (version VARCHAR(100) PRIMARY KEY, checksum CHAR(64) NOT NULL, state ENUM('started','applied') NOT NULL, applied_at DATETIME NULL) ENGINE=InnoDB");
    $known=$db->query('SELECT version,checksum,state FROM schema_migrations')->fetchAll(PDO::FETCH_ASSOC);
    $records=array_column($known,null,'version');
    if (!$records) {
        $existing=(int)$db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name<>'schema_migrations'")->fetchColumn();
        if ($existing && !in_array('--confirm-legacy-011', $argv,true)) throw new RuntimeException('Existing schema: verify backup and migrations 001-011 first; explicit --confirm-legacy-011 required');
        if (in_array('--confirm-legacy-011',$argv,true)) {
            // Explicit operator attestation only; do not infer schema version from table names.
            $expected=[];
            foreach($files as $f) if(substr(basename($f),0,3)<='011') {
                preg_match_all('/CREATE TABLE\s+(\w+)/i',file_get_contents($f),$m);
                $expected=array_merge($expected,$m[1]);
            }
            $actual=$db->query('SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchAll(PDO::FETCH_COLUMN);
            if(array_diff($expected,$actual)) throw new RuntimeException('Legacy schema missing expected tables');
            $db->beginTransaction();
            try {
                $q=$db->prepare("INSERT INTO schema_migrations VALUES (?,?,'applied',UTC_TIMESTAMP())");
                foreach($files as $f) if(substr(basename($f),0,3)<='011') $q->execute([basename($f),hash_file('sha256',$f)]);
                $db->commit();
            } catch(Throwable $e){$db->rollBack();throw $e;}
            $records=array_column($db->query('SELECT version,checksum,state FROM schema_migrations')->fetchAll(PDO::FETCH_ASSOC),null,'version');
        }
    }
    foreach($files as $file) {
        $name=basename($file); $hash=hash_file('sha256',$file);
        if(isset($records[$name])) {
            if($records[$name]['state']!=='applied' || !hash_equals($records[$name]['checksum'],$hash)) throw new RuntimeException("Migration requires manual recovery: $name");
            continue;
        }
        // SQL files contain simple DDL statements only (no delimiter directives or semicolons in strings).
        // MySQL DDL implicitly commits; journal before execution and stop on partial failure.
        $sql=file_get_contents($file);
        $q=$db->prepare("INSERT INTO schema_migrations VALUES (?,?,'started',NULL)"); $q->execute([$name,$hash]);
        foreach(explode(';',$sql) as $statement) if(trim($statement)!=='') $db->exec(trim($statement));
        $q=$db->prepare("UPDATE schema_migrations SET state='applied',applied_at=UTC_TIMESTAMP() WHERE version=?");$q->execute([$name]);
        echo "Applied $name\n";
    }
    echo "Schema current\n";
} finally { $db->query("SELECT RELEASE_LOCK(CONCAT('mali-migrate:',LEFT(SHA2(DATABASE(),256),40)))"); }
