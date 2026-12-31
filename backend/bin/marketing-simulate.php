<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../config/hosting.php';
require __DIR__.'/../vendor/autoload.php';
if(count($argv)!==3||!preg_match('/^[1-9][0-9]{0,19}$/D',$argv[1])||!preg_match('/^[1-9][0-9]{0,19}$/D',$argv[2])){
    fwrite(STDERR,"Usage: php backend/bin/marketing-simulate.php TENANT_ID CAMPAIGN_ID\n");exit(2);
}
try{
    $s=new \App\Marketing\Simulation(\App\Database\Connection::open());
    echo json_encode($s->tick($argv[1],null,$argv[2]),JSON_THROW_ON_ERROR).PHP_EOL;
}catch(\App\Repository\CrmFailure $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
