<?php
declare(strict_types=1);
use App\Security\Totp;
if(PHP_SAPI!=='cli'||$argc!==3||!in_array($argv[1],['enroll','reset'],true)||!preg_match('/^[1-9][0-9]{0,19}$/D',$argv[2])){fwrite(STDERR,"Usage: mfa.php enroll|reset ACCOUNT_ID (trusted interactive operator only)\n");exit(2);}
require __DIR__.'/../config/hosting.php';require __DIR__.'/../vendor/autoload.php';
$db=\App\Database\Connection::open();$id=$argv[2];
if($argv[1]==='enroll'){
    if(!stream_isatty(STDIN)||!stream_isatty(STDOUT))throw new RuntimeException('Use a private interactive terminal, never a scheduled task or logged shell');
    $secret=random_bytes(20);echo "Enter this secret in a TOTP authenticator (SHA1, 6 digits, 30 seconds): ".Totp::base32($secret)."\nConfirm current code: ";
    $otp=trim((string)fgets(STDIN));$step=Totp::match($secret,$otp);if($step===null)throw new RuntimeException('Confirmation failed');
    $box=Totp::seal($secret);unset($secret,$otp);
}
$db->beginTransaction();
try{
    $q=$db->prepare('SELECT id FROM accounts WHERE id=? AND enabled=1 FOR UPDATE');$q->execute([$id]);if(!$q->fetchColumn())throw new RuntimeException('Enabled account required');
    if($argv[1]==='enroll'){$q=$db->prepare('INSERT INTO account_mfa(account_id,secret_box,last_step) VALUES (?,?,?)');$q->execute([$id,$box,$step]);}
    else{$q=$db->prepare('DELETE FROM account_mfa WHERE account_id=?');$q->execute([$id]);}
    $q=$db->prepare('DELETE FROM access_tokens WHERE account_id=?');$q->execute([$id]);$db->commit();echo "MFA changed; all sessions revoked. Privileged policy may require re-enrollment.\n";
}catch(Throwable $e){$db->rollBack();throw $e;}
