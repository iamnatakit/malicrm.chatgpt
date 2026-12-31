<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||$argc!==2||!in_array($argv[1],['--dry-run','--apply'],true))exit(2);
require __DIR__.'/../config/hosting.php';require __DIR__.'/../vendor/autoload.php';
$db=\App\Database\Connection::open();
foreach(['access_tokens'=>'expires_at < UTC_TIMESTAMP()','auth_rate_limits'=>'window_start < UTC_TIMESTAMP() - INTERVAL 7 DAY'] as $table=>$where){
    if($argv[1]==='--apply'){$n=$db->exec("DELETE FROM $table WHERE $where LIMIT 1000");}
    else{$n=$db->query("SELECT COUNT(*) FROM $table WHERE $where")->fetchColumn();}
    echo "$table: $n\n";
}
