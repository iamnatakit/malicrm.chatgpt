<?php
declare(strict_types=1);
require __DIR__.'/../config/hosting.php';
require __DIR__.'/../vendor/autoload.php';
if(PHP_SAPI!=='cli'||getenv('MAIL_DELIVERY_ENABLED')!=='1')exit;
$db=new PDO(getenv('DATABASE_DSN'),getenv('DATABASE_USER'),getenv('DATABASE_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$worker=new App\Mail\DeliveryWorker($db,new App\Mail\NativeTransport());
for($i=0;$i<20;$i++)if(!$worker->tick())break;
