<?php
declare(strict_types=1);
use App\Database\Connection;
use App\Security\AuthService;
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../config/hosting.php';
require __DIR__.'/../vendor/autoload.php';
$db=Connection::open();
$action=$argv[1]??'';
if($action==='create' && $argc===6) {
    [$script,$action,$tenant,$email,$role,$customer]=$argv;
    if(!ctype_digit($tenant)||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>255||!in_array($role,['staff','customer'],true)||($role==='customer'&&!ctype_digit($customer))||($role==='staff'&&$customer!=='-')) exit(2);
    $password=rtrim((string)fgets(STDIN),"\r\n");
    if(strlen($password)<12||strlen($password)>72) throw new InvalidArgumentException('Password must contain 12–72 bytes');
    $db->beginTransaction();try{(new \App\Saas\Policy($db))->capacity($tenant,'user');
    $q=$db->prepare('INSERT INTO accounts(tenant_id,email,role,customer_id,password_hash) VALUES (?,?,?,?,?)');
    $q->execute([$tenant,$email,$role,$role==='customer'?$customer:null,password_hash($password,PASSWORD_DEFAULT)]);
    $id=$db->lastInsertId();$db->commit();echo $id.PHP_EOL;}catch(Throwable $e){$db->rollBack();throw $e;}
} elseif($action==='reset' && $argc===4 && ctype_digit($argv[2]) && ctype_digit($argv[3])) {
    $password=rtrim((string)fgets(STDIN),"\r\n");
    if(strlen($password)<12||strlen($password)>72)throw new InvalidArgumentException('Password must contain 12–72 bytes');
    $db->beginTransaction();
    try {
        $q=$db->prepare('UPDATE accounts SET password_hash=? WHERE tenant_id=? AND id=?');$q->execute([password_hash($password,PASSWORD_DEFAULT),$argv[2],$argv[3]]);
        if($q->rowCount()!==1)throw new RuntimeException('Account not found');
        $q=$db->prepare('DELETE t FROM access_tokens t JOIN accounts a ON a.id=t.account_id WHERE a.tenant_id=? AND a.id=?');$q->execute([$argv[2],$argv[3]]);
        $db->commit();echo "Password reset; tokens revoked\n";
    }catch(Throwable $e){$db->rollBack();throw $e;}
} elseif(in_array($action,['grant','revoke'],true)&&$argc===5&&ctype_digit($argv[2])&&ctype_digit($argv[3])&&in_array($argv[4],AuthService::PERMISSIONS,true)) {
    if($action==='grant') {
        $q=$db->prepare("INSERT INTO account_permissions(account_id,permission) SELECT id,? FROM accounts WHERE tenant_id=? AND id=? AND role='staff' ON DUPLICATE KEY UPDATE permission=account_permissions.permission");$q->execute([$argv[4],$argv[2],$argv[3]]);
    } else {
        $q=$db->prepare('DELETE p FROM account_permissions p JOIN accounts a ON a.id=p.account_id WHERE p.permission=? AND a.tenant_id=? AND a.id=?');$q->execute([$argv[4],$argv[2],$argv[3]]);
    }
    echo "Permission command completed\n";
} else {
    fwrite(STDERR,"Trusted CLI: create TENANT EMAIL staff|customer CUSTOMER_ID|- (password via stdin); reset TENANT ACCOUNT (password via stdin); grant|revoke TENANT ACCOUNT PERMISSION\n");exit(2);
}
