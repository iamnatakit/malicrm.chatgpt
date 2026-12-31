<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
use App\Database\Connection;
use App\Security\AuthService;
use App\Controller\AccountAdminController;
use App\Controller\PortalController;
use App\Controller\CrmCoreController;
use Symfony\Component\HttpFoundation\Request;
function check(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
function req(string $method,string $token='',array $payload=[],string $uri='/'):Request{return Request::create($uri,$method,[],[],[],['HTTP_AUTHORIZATION'=>$token,'CONTENT_TYPE'=>'application/json'],json_encode((object)$payload));}
function result($response,int $expected):array {
    check($response->getStatusCode()===$expected,'Expected '.$expected.' got '.$response->getStatusCode().' '.$response->getContent());
    return json_decode($response->getContent(),true,512,JSON_THROW_ON_ERROR);
}
$db=Connection::open();$auth=new AuthService($db);$suffix=bin2hex(random_bytes(6));$tenant=[];$admins=[];$tokens=[];
function login(AuthService $auth,string $tenant,string $email,string $password,string $key):string {
    $a=$auth->login($tenant,$email,$password,$key);check($a['status']===200,'login failed');return 'Bearer '.$a['token'];
}
function customer(PDO $db,string $tenant,string $email,string $name):string {
    $q=$db->prepare('INSERT INTO customers(tenant_id,email) VALUES (?,?)');$q->execute([$tenant,$email]);$id=$db->lastInsertId();$q=$db->prepare('INSERT INTO customer_profiles VALUES (?,?,?)');$q->execute([$tenant,$id,$name]);return $id;
}
foreach(['a','b'] as $label){
    $q=$db->prepare('INSERT INTO tenants(name) VALUES (?)');$q->execute(['Portal '.$label]);$tenant[$label]=$db->lastInsertId();
    $email=$label.$suffix.'@example.invalid';$q=$db->prepare("INSERT INTO accounts(tenant_id,email,password_hash,role) VALUES (?,?,?,'staff')");$q->execute([$tenant[$label],$email,password_hash('test-only-password',PASSWORD_DEFAULT)]);$admins[$label]=$db->lastInsertId();
    foreach(['users.manage','crm.read','crm.write'] as $p){$q=$db->prepare('INSERT INTO account_permissions VALUES (?,?)');$q->execute([$admins[$label],$p]);}
    $tokens[$label]=login($auth,$tenant[$label],$email,'test-only-password',$label.$suffix);
}
$admin=new AccountAdminController();$portal=new PortalController();$crm=new CrmCoreController();
result($admin->accounts(req('GET')),401);result($portal->overview(req('GET',$tokens['a'])),403);
$staffEmail='staff'.$suffix.'@example.invalid';
$staff=result($admin->accounts(req('POST',$tokens['a'],['email'=>$staffEmail,'role'=>'staff','password'=>'test-only-password','permissions'=>['crm.read'] ])),201)['id'];
$staffToken=login($auth,$tenant['a'],$staffEmail,'test-only-password','staff'.$suffix);
result($admin->accounts(req('GET',$staffToken)),403);
result($admin->account(req('PATCH',$tokens['a'],['permissions'=>['users.manage']]),$staff),400);
result($admin->account(req('PATCH',$tokens['a'],['enabled'=>false]),$admins['a']),403);
result($admin->account(req('PATCH',$tokens['a'],['enabled'=>false]),$admins['b']),404);
result($admin->account(req('PATCH',$tokens['b'],['password'=>'new-test-password']),$staff),404);
result($admin->account(req('PATCH',$tokens['a'],['permissions'=>['crm.read','crm.write']]),$staff),200);
check($auth->actor($staffToken)===null,'old sessions survived grant update');
$staffToken=login($auth,$tenant['a'],$staffEmail,'test-only-password','staff'.$suffix);
result($admin->account(req('PATCH',$tokens['a'],['enabled'=>false]),$staff),200);
check($auth->actor($staffToken)===null,'disabled session survived');
check($auth->login($tenant['a'],$staffEmail,'test-only-password','staff'.$suffix)['status']===401,'disabled login');
result($admin->account(req('PATCH',$tokens['a'],['enabled'=>true]),$staff),200);
$staffToken=login($auth,$tenant['a'],$staffEmail,'test-only-password','staff'.$suffix);
result($admin->account(req('PATCH',$tokens['a'],['password'=>'new-test-password']),$staff),200);
check($auth->actor($staffToken)===null,'reset session survived');
login($auth,$tenant['a'],$staffEmail,'new-test-password','staff'.$suffix);
$customers=[];$customerTokens=[];
foreach(['one','two','foreign'] as $label){
    $t=$tenant[$label==='foreign'?'b':'a'];$email=$label.$suffix.'@example.invalid';
    $customers[$label]=customer($db,$t,$email,$label);
    $data=['email'=>$email,'role'=>'customer','password'=>'test-only-password','customer_id'=>$customers[$label]];
    if($label==='foreign')result($admin->accounts(req('POST',$tokens['a'],$data)),404);
    result($admin->accounts(req('POST',$tokens[$label==='foreign'?'b':'a'],$data)),201);
    $customerTokens[$label]=login($auth,$t,$email,'test-only-password',$label.$suffix);
}
result($admin->accounts(req('GET',$customerTokens['one'])),403);
result($crm->dashboard(req('GET',$customerTokens['one'])),403);
$users=result($admin->accounts(req('GET',$tokens['a'])),200);
check(count($users['items'])===4&&!in_array('users.manage',$users['assignable_permissions'],true),'account listing scope');
foreach($users['items'] as $u)check(!array_key_exists('password_hash',$u),'password hash leaked');
check(count(result($admin->audit(req('GET',$tokens['a'])),200)['items'])===7,'admin audit action count mismatch');
$one=$customerTokens['one'];$two=$customerTokens['two'];$foreign=$customerTokens['foreign'];
$payloads=['deals'=>['customer_id'=>$customers['one'],'title'=>'Hidden deal','amount'=>'15.50'],'tasks'=>['customer_id'=>$customers['one'],'title'=>'Hidden task'],'tickets'=>['customer_id'=>$customers['one'],'subject'=>'Hidden ticket']];
foreach($payloads as $kind=>$payload){
    $r=result($crm->collection(req('POST',$tokens['a'],$payload),$kind),201);
    check(count(result($portal->collection(req('GET',$one),$kind),200)['items'])===0,'default visibility leaked');
    result($crm->resource(req('PATCH',$tokens['a'],['portal_visible'=>true]),$kind,$r['id']),200);
    check(count(result($portal->collection(req('GET',$one),$kind),200)['items'])===1,'published record missing');
    check(count(result($portal->collection(req('GET',$two),$kind),200)['items'])===0,'same-tenant customer leak');
    check(count(result($portal->collection(req('GET',$foreign),$kind),200)['items'])===0,'cross-tenant customer leak');
}
$ticket=result($portal->createTicket(req('POST',$one,['subject'=>'Customer ticket','body'=>'Question'])),201)['id'];
result($portal->createTicket(req('POST',$one,['subject'=>'Wrong','body'=>'x','customer_id'=>$customers['two']])),400);
result($portal->replies(req('GET',$two),$ticket),404);
result($portal->replies(req('POST',$foreign,['body'=>'Wrong']),$ticket),404);
$result=result($portal->staffReplies(req('POST',$tokens['a'],['body'=>'Staff response']),$ticket),201);
result($portal->staffReplies(req('GET',$tokens['b']),$ticket),404);
result($portal->replies(req('POST',$one,['body'=>'Thanks']),$ticket),201);
$q=$db->prepare('INSERT INTO ticket_replies(tenant_id,ticket_id,body) VALUES (?,?,?)');$q->execute([$tenant['a'],$ticket,'Legacy internal']);
$replies=result($portal->replies(req('GET',$one),$ticket),200)['items'];check(count($replies)===3&&$replies[1]['author_role']==='staff','reply isolation or legacy leak');
result($crm->resource(req('PATCH',$tokens['a'],['status'=>'closed']),'tickets',$ticket),200);
result($portal->replies(req('POST',$one,['body'=>'Closed']),$ticket),409);
result($crm->resource(req('PATCH',$tokens['a'],['portal_visible'=>false]),'tickets',$ticket),200);
result($portal->replies(req('GET',$one),$ticket),404);
$overview=result($portal->overview(req('GET',$one)),200);check($overview['profile']['id']===$customers['one'],'profile scope');check($overview['counts']['tickets']===1,'overview visibility');
echo "Portal/admin integration: account lifecycle, delegated permissions, revocation, audit, publication, customer and tenant isolation passed\n";
