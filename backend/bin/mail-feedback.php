<?php
declare(strict_types=1);
require __DIR__.'/../config/hosting.php';
require __DIR__.'/../vendor/autoload.php';
if(PHP_SAPI!=='cli'||$argc!==5){fwrite(STDERR,"Usage: mail-feedback.php tenant job receipt kind\n");exit(2);}
$db=new PDO(getenv('DATABASE_DSN'),getenv('DATABASE_USER'),getenv('DATABASE_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
echo (new App\Mail\FeedbackService($db))->record($argv[1],$argv[2],$argv[3],$argv[4])?"recorded\n":"ignored\n";
