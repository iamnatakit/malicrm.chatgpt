<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
use App\Database\Connection;
use App\Security\AuthService;
use App\Security\Totp;
use App\Controller\EnterpriseController;
use Symfony\Component\HttpFoundation\Request;
function check(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
$db=Connection::open();$auth=new AuthService($db);$c=new EnterpriseController();
$secret='12345678901234567890';check(Totp::code($secret,1)==='287082','RFC test vector');check(Totp::open(Totp::seal($secret))===$secret,'encrypted roundtrip');
check(Totp::base32($secret)==='GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ','base32');check(Totp::match($secret,'287082',1,59)===null,'replay accepted');
$fixtures=[];$suffix=bin2hex(random_bytes(6));
foreach(['A','B'] as $name){
    $q=$db->prepare('INSERT INTO tenants(name) VALUES (?)');$q->execute(['Enterprise '.$name]);$t=$db->lastInsertId();
    $email=$suffix.$name.'@example.invalid';$q=$db->prepare('INSERT INTO customers(tenant_id,email) VALUES (?,?)');$q->execute([$t,$email]);$customer=$db->lastInsertId();
    $q=$db->prepare("INSERT INTO accounts(tenant_id,email,password_hash,role,customer_id) VALUES (?,?,?,?,?)");$q->execute([$t,$email,password_hash('test-only-password',PASSWORD_DEFAULT),'customer',$customer]);$cid=$db->lastInsertId();
    $staff='staff'.$email;$q->execute([$t,$staff,password_hash('test-only-password',PASSWORD_DEFAULT),'staff',null]);$sid=$db->lastInsertId();
    $q=$db->prepare("INSERT INTO account_permissions VALUES (?,'privacy.manage'),(?,'ops.read'),(?,'users.manage')");$q->execute([$sid,$sid,$sid]);
    $fixtures[]=[$t,$email,$customer,$cid,$staff,$sid];
}
[$t,$email,$customer,$cid,$staff,$sid]=$fixtures[0];$other=$fixtures[1][2];$pw='test-only-password';$ip='enterprise-'.$suffix;
$old=$auth->login($t,$staff,$pw,$ip);check($old['status']===200,'initial login');
putenv('MALI_REQUIRE_PRIVILEGED_MFA=1');check($auth->actor('Bearer '.$old['token'])===null,'old token bypassed policy');check($auth->login($t,$staff,$pw,$ip)['status']===401,'privileged no MFA');
$q=$db->prepare('INSERT INTO account_mfa(account_id,secret_box) VALUES (?,?)');$q->execute([$sid,Totp::seal($secret)]);
$code=Totp::code($secret,intdiv(time(),30));$login=$auth->login($t,$staff,$pw,$ip,$code);check($login['status']===200,'MFA login');check($auth->login($t,$staff,$pw,$ip,$code)['status']===401,'MFA replay');check($auth->actor('Bearer '.$login['token'])!==null,'MFA session');
$customerLogin=$auth->login($t,$email,$pw,$ip);check($customerLogin['status']===200,'customer login');
function req(string $method,string $token,array $body=[]):Request{return Request::create('/',$method,[],[],[],['HTTP_AUTHORIZATION'=>'Bearer '.$token],json_encode($body));}
$ct=$customerLogin['token'];$st=$login['token'];
check($c->consent(req('GET',$ct),$other)->getStatusCode()===404,'cross tenant privacy');
check($c->consent(req('POST',$st,['granted'=>true]),$customer)->getStatusCode()===403,'staff fabricated consent');
check(json_decode($c->consent(req('POST',$ct,['granted'=>true]),$customer)->getContent(),true)['marketing_allowed']===true,'grant');
check(json_decode($c->consent(req('POST',$ct,['granted'=>false]),$customer)->getContent(),true)['marketing_allowed']===false,'withdraw');
check(json_decode($c->consent(req('POST',$ct,['granted'=>true]),$customer)->getContent(),true)['marketing_allowed']===false,'suppression bypass');
$r=$c->requests(req('POST',$ct,['kind'=>'erasure']),$customer);check($r->getStatusCode()===200,'request');$rid=(string)json_decode($r->getContent(),true)['items'][0]['id'];
check($c->resolve(req('PATCH',$ct,['status'=>'reviewing']),$rid)->getStatusCode()===403,'customer resolved');
check($c->resolve(req('PATCH',$st,['status'=>'reviewing']),$rid)->getStatusCode()===200,'review');
check($c->resolve(req('PATCH',$st,['status'=>'closed']),$rid)->getStatusCode()===200,'close');
check($c->ops(req('GET',$ct))->getStatusCode()===403,'customer ops');
check($c->ops(req('GET',$st))->getStatusCode()===200,'staff ops');
$auth->logout('Bearer '.$st);check($auth->actor('Bearer '.$st)===null,'logout');putenv('MALI_REQUIRE_PRIVILEGED_MFA');
echo "Enterprise MFA, privacy isolation and monitoring integration passed\n";
