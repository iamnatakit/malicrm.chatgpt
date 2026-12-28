<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
if (PHP_SAPI!=='cli') exit(1);
$db=new PDO(getenv('DATABASE_DSN'),getenv('DATABASE_USER'),getenv('DATABASE_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$scheduler=new App\Marketing\WorkflowScheduler($db);
for ($i=0;$i<10;$i++) if (!$scheduler->tick()) break;
