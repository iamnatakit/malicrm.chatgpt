<?php
declare(strict_types=1);
require __DIR__.'/../config/hosting.php';
require __DIR__.'/../vendor/autoload.php';
if(PHP_SAPI!=='cli')exit(1);
$db=new PDO(getenv('DATABASE_DSN'),getenv('DATABASE_USER'),getenv('DATABASE_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
foreach ([new App\Marketing\RecurringScheduler($db),new App\Marketing\ReliableWorker($db)] as $worker) for($i=0;$i<10;$i++)if(!$worker->tick())break;
