<?php
declare(strict_types=1);
// Development provisioning only. Run from a trusted local shell, never expose via HTTP.
if (PHP_SAPI!=='cli' || $argc!==2 || !ctype_digit($argv[1])) exit(1);
require __DIR__.'/../config/hosting.php';
if(getenv('MALI_REQUIRE_PRIVILEGED_MFA')==='1')exit(1);
$db=new PDO(getenv('DATABASE_DSN'),getenv('DATABASE_USER'),getenv('DATABASE_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$token=bin2hex(random_bytes(32));
$q=$db->prepare('INSERT INTO access_tokens(token_hash,account_id,expires_at) SELECT ?,id,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 1 HOUR) FROM accounts WHERE id=? AND enabled=1');
$q->execute([hash('sha256',$token),$argv[1]]);
if ($q->rowCount()!==1) exit(1);
echo $token.PHP_EOL;
