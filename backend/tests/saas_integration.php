<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
use App\Database\Connection;
use App\Controller\SaasController;
use App\Controller\CustomerController;
use App\Controller\AccountAdminController;
use App\Controller\AiMockController;
use App\Saas\Policy;
use App\Security\AuthService;
use Symfony\Component\HttpFoundation\Request;
function check(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
function req(string $method,string $token='',array $b=[]):Request{return Request::create('/',$method,[],[],[],['HTTP_AUTHORIZATION'=>$token,'CONTENT_TYPE'=>'application/json'],json_encode((object)$b));}
function result($r,int $status):array{check($r->getStatusCode()===$status,'Expected '.$status.' got '.$r->getStatusCode().' '.$r->getContent());return json_decode($r->getContent(),true,32,JSON_THROW_ON_ERROR);}
$db=Connection::open();
function sql(string $s,array $p=[]):PDOStatement{global $db;$q=$db->prepare($s);$q->execute($p);return $q;}
function tenant(string $n):string{global $db;sql('INSERT INTO tenants(name) VALUES (?)',[$n]);return $db->lastInsertId();}
function account(string $t,string $email,array $permissions):array{global $db;sql("INSERT INTO accounts(tenant_id,email,password_hash,role) VALUES (?,?,?,'staff')",[$t,$email,password_hash('test-only-password',PASSWORD_DEFAULT)]);$id=$db->lastInsertId();foreach($permissions as $p)sql('INSERT INTO account_permissions VALUES (?,?)',[$id,$p]);return [$id,token($id)];}
function token(string $id):string{$token=bin2hex(random_bytes(32));sql('INSERT INTO access_tokens VALUES (?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 1 HOUR))',[hash('sha256',$token),$id]);return 'Bearer '.$token;}
$platformTenant=tenant('Platform');[$operator,$admin]=account($platformTenant,'platform@example.invalid',[]);sql('INSERT INTO platform_admins(account_id) VALUES (?)',[$operator]);
[$local,$localToken]=account($platformTenant,'local@example.invalid',['users.manage','billing.read']);$c=new SaasController();
result($c->platform(req('GET'),'dashboard'),401);result($c->platform(req('GET',$localToken),'dashboard'),403);
result((new AccountAdminController())->account(req('PATCH',$localToken,['password'=>'new-test-password']),$operator),403);
$plan=['code'=>'sandbox-starter','name'=>'Starter test','monthly_price'=>'123.45','user_limit'=>2,'customer_limit'=>1,'email_limit'=>1,'ai_limit'=>1,'marketing'=>true,'inbox'=>false,'commerce'=>false,'ai'=>true];
$pid=result($c->platform(req('POST',$admin,$plan),'plans'),201)['id'];result($c->platform(req('POST',$admin,$plan),'plans'),409);
$new=result($c->platform(req('POST',$admin,['name'=>'Sandbox tenant','owner_email'=>'owner@example.invalid','owner_password'=>'test-only-password','plan_id'=>$pid]),'tenants'),201);$t=$new['id'];$owner=$new['owner_id'];$own=token($owner);
$auth=new AuthService($db);check(!$auth->permits($auth->actor($own),'ai.use'),'permission not granted automatically');
sql("INSERT INTO account_permissions VALUES (?,'ai.use'),(?,'inbox.manage')",[$owner,$owner]);
check(!$auth->permits($auth->actor($own),'inbox.manage'),'disabled feature granted');
result($c->platform(req('GET',$own),'tenants'),403);$overview=result($c->overview(req('GET',$own)),200);check($overview['subscription']['name']==='Starter test','subscription');
$customer=new CustomerController();$r=result($customer->customers(req('POST',$own,['email'=>'one@example.invalid','full_name'=>'One'])),201);
result($customer->customers(req('POST',$own,['email'=>'two@example.invalid','full_name'=>'Two'])),429);
$accounts=new AccountAdminController();
result($accounts->accounts(req('POST',$own,['email'=>'staff@example.invalid','role'=>'staff','password'=>'test-only-password','permissions'=>[]])),201);
result($accounts->accounts(req('POST',$own,['email'=>'staff2@example.invalid','role'=>'staff','password'=>'test-only-password','permissions'=>[]])),429);
$policy=new Policy($db);$db->beginTransaction();$policy->meter($t,'email');$db->commit();
$db->beginTransaction();try{$policy->meter($t,'email');throw new RuntimeException('quota bypass');}catch(\App\Repository\CrmFailure $e){check($e->status===429,'email quota');$db->rollBack();}
$ai=new AiMockController();result($ai->simulate(req('POST',$own,['message'=>'product price'])),201);result($ai->simulate(req('POST',$own,['message'=>'product price'])),429);
$inv=result($c->invoice(req('POST',$admin),$t),201)['id'];check(result($c->invoice(req('POST',$admin),$t),201)['existing'],'duplicate invoice');
result($c->invoice(req('POST',$own),$t),403);
result($c->payment(req('POST',$admin,['reference'=>'sim-1']),$platformTenant,$inv),404);
result($c->payment(req('POST',$own,['reference'=>'sim-1']),$t,$inv),403);
check(!result($c->payment(req('POST',$admin,['reference'=>'sim-1']),$t,$inv),200)['existing'],'payment initial');
check(result($c->payment(req('POST',$admin,['reference'=>'sim-1']),$t,$inv),200)['existing'],'payment idempotency');
result($c->payment(req('POST',$admin,['reference'=>'sim-2']),$t,$inv),409);
$o=result($c->overview(req('GET',$own)),200);check($o['invoices'][0]['status']==='paid_simulated'&&$o['invoices'][0]['amount']==='123.45'&&$o['usage']['ai']===1&&$o['usage']['email']===1,'invoice/usage');
check(count(result($c->overview(req('GET',$localToken)),200)['invoices'])===0,'invoice leak');
result($c->subscription(req('PATCH',$admin,['plan_id'=>$pid,'status'=>'suspended']),$t),200);
result($customer->customers(req('GET',$own)),403);result($c->overview(req('GET',$own)),200);
result($c->subscription(req('PATCH',$admin,['plan_id'=>$pid,'status'=>'active']),$t),200);result($customer->customers(req('GET',$own)),200);
$d=result($c->platform(req('GET',$admin),'dashboard'),200);check((float)$d['simulated_mrr']>=123.45&&$d['mode']==='sandbox','MRR');
check((int)sql('SELECT COUNT(*) FROM saas_audit WHERE tenant_id=?',[$t])->fetchColumn()>=4,'audit');
echo "SaaS integration: platform isolation, tenant provisioning, quota, entitlement, invoice idempotency and payment sandbox passed\n";
