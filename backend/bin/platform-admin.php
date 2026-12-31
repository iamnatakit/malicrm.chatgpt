<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../config/hosting.php';
require __DIR__.'/../vendor/autoload.php';
if($argc!==3||!in_array($argv[1],['grant','revoke'],true)||!preg_match('/^[1-9][0-9]{0,19}$/D',$argv[2])){fwrite(STDERR,"Usage: platform-admin.php grant|revoke ACCOUNT_ID (trusted operator only)\n");exit(2);}
$db=\App\Database\Connection::open();$db->beginTransaction();
try{
    $q=$db->prepare("SELECT id FROM accounts WHERE id=? AND role='staff' AND enabled=1 FOR UPDATE");$q->execute([$argv[2]]);
    if(!$q->fetchColumn())throw new RuntimeException('Enabled staff account required');
    $sql=$argv[1]==='grant'?'INSERT INTO platform_admins(account_id) VALUES (?) ON DUPLICATE KEY UPDATE account_id=platform_admins.account_id':'DELETE FROM platform_admins WHERE account_id=?';
    $q=$db->prepare($sql);$q->execute([$argv[2]]);$q=$db->prepare('DELETE FROM access_tokens WHERE account_id=?');$q->execute([$argv[2]]);$db->commit();echo "Platform membership changed; sessions revoked\n";
}catch(Throwable $e){$db->rollBack();throw $e;}
