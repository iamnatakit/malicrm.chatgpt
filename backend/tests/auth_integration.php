<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
use App\Database\Connection;
use App\Security\AuthService;
use App\Controller\CustomerController;
use Symfony\Component\HttpFoundation\Request;
$db=Connection::open(); $auth=new AuthService($db);
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$suffix=bin2hex(random_bytes(6));$tenant=[];$ids=[];
foreach(['A','B'] as $label){
    $q=$db->prepare('INSERT INTO tenants(name) VALUES (?)');$q->execute(['Auth test '.$label]);$tenant[]=$db->lastInsertId();
    $q=$db->prepare("INSERT INTO accounts(tenant_id,email,password_hash,role) VALUES (?,?,?,'staff')");
    $q->execute([end($tenant),$suffix.'@example.invalid',password_hash('test-only-password',PASSWORD_DEFAULT)]);$ids[]=$db->lastInsertId();
}
$email=$suffix.'@example.invalid';$a=$auth->login($tenant[0],$email,'test-only-password','test-'.$suffix);
check($a['status']===200,'login failure');
$header='Bearer '.$a['token'];$actor=$auth->actor($header);
check((string)$actor['tenant_id']===$tenant[0],'tenant claim incorrect');
check(!$auth->permits($actor,'crm.read'),'permission should default deny');
$q=$db->prepare("INSERT INTO account_permissions VALUES (?,'crm.read'),(?,'crm.write')");$q->execute([$ids[0],$ids[0]]);
check($auth->permits($actor,'crm.read'),'explicit grant failed');
$c=new CustomerController();
function req(string $method,string $header,array $body=[]):Request{return Request::create('/api/customers',$method,[],[],[],['HTTP_AUTHORIZATION'=>$header,'CONTENT_TYPE'=>'application/json'],json_encode($body));}
$r=$c->customers(req('POST',$header,['email'=>$email,'full_name'=>'Test Customer']));
check($r->getStatusCode()===201,'create customer failure');$customer=json_decode($r->getContent(),true)['id'];
$b=$auth->login($tenant[1],$email,'test-only-password','test-b-'.$suffix);
$q=$db->prepare("INSERT INTO account_permissions VALUES (?,'crm.read'),(?,'crm.write')");$q->execute([$ids[1],$ids[1]]);
check($c->customer(req('GET','Bearer '.$b['token']),$customer)->getStatusCode()===404,'cross-tenant read');
check($c->customer(req('PATCH','Bearer '.$b['token'],['full_name'=>'Wrong']),$customer)->getStatusCode()===404,'cross-tenant write');
check(json_decode($c->customer(req('GET',$header),$customer)->getContent(),true)['full_name']==='Test Customer','customer changed');
$auth->logout($header);check($auth->actor($header)===null,'token revocation failed');
for($i=0;$i<9;$i++)check($auth->login($tenant[0],$email,'wrong','test-'.$suffix)['status']===401,'unexpected credentials result');
check($auth->login($tenant[0],$email,'test-only-password','test-'.$suffix)['status']===429,'rate limit failed');
echo "Auth and customer isolation integration passed\n";
