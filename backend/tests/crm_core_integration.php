<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
use App\Database\Connection;
use App\Security\AuthService;
use App\Controller\CrmCoreController;
use Symfony\Component\HttpFoundation\Request;
function check(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
function request(string $method,string $token='',array $payload=[],string $uri='/'):Request {
    return Request::create($uri,$method,[],[],[],['HTTP_AUTHORIZATION'=>$token,'CONTENT_TYPE'=>'application/json'],json_encode((object)$payload));
}
function result($response,int $expected):array {
    check($response->getStatusCode()===$expected,'Expected '.$expected.' got '.$response->getStatusCode().' '.$response->getContent());
    return json_decode($response->getContent(),true,512,JSON_THROW_ON_ERROR);
}
$db=Connection::open();$auth=new AuthService($db);$tokens=[];$tenants=[];$actors=[];$suffix=bin2hex(random_bytes(6));
foreach(['a','b','reader','none'] as $label){
    if(in_array($label,['a','b'],true)){
        $q=$db->prepare('INSERT INTO tenants(name) VALUES (?)');$q->execute(['Core '.$label]);$tenants[$label]=$db->lastInsertId();
    }
    $tenant=$tenants[$label==='b'?'b':'a'];
    $email=$label.$suffix.'@example.invalid';
    $q=$db->prepare("INSERT INTO accounts(tenant_id,email,password_hash,role) VALUES (?,?,?,'staff')");$q->execute([$tenant,$email,password_hash('test-only-password',PASSWORD_DEFAULT)]);$actor=$db->lastInsertId();$actors[$label]=$actor;
    $perms=match($label){'none'=>[],'reader'=>['crm.read'],default=>['crm.read','crm.write']};
    foreach($perms as $permission){$q=$db->prepare('INSERT INTO account_permissions VALUES (?,?)');$q->execute([$actor,$permission]);}
    $login=$auth->login($tenant,$email,'test-only-password',$label.$suffix);check($login['status']===200,'Login failed');$tokens[$label]='Bearer '.$login['token'];
}
$c=new CrmCoreController();
result($c->dashboard(request('GET')),401);
result($c->dashboard(request('GET',$tokens['none'])),403);
result($c->collection(request('POST',$tokens['reader'],['name'=>'no']),'leads'),403);
$lead=result($c->collection(request('POST',$tokens['a'],['name'=>'Alice','email'=>'alice@'.$suffix.'.example.invalid']),'leads'),201);
$id=$lead['id'];
result($c->convert(request('POST',$tokens['a']),$id),409);
result($c->resource(request('PATCH',$tokens['b'],['status'=>'qualified']),'leads',$id),404);
result($c->resource(request('PATCH',$tokens['a'],['status'=>'converted']),'leads',$id),400);
result($c->resource(request('PATCH',$tokens['a'],['status'=>'qualified']),'leads',$id),200);
$converted=result($c->convert(request('POST',$tokens['a']),$id),200);$customer=$converted['customer_id'];
$repeat=result($c->convert(request('POST',$tokens['a']),$id),200);check($repeat['already_converted']&&$repeat['customer_id']===$customer,'conversion idempotency');
result($c->resource(request('PATCH',$tokens['a'],['name'=>'Changed']),'leads',$id),409);
result($c->convert(request('POST',$tokens['b']),$id),404);
$second=result($c->collection(request('POST',$tokens['a'],['name'=>'Other','email'=>$lead['email']]),'leads'),201);
result($c->resource(request('PATCH',$tokens['a'],['status'=>'qualified']),'leads',$second['id']),200);
check(result($c->convert(request('POST',$tokens['a']),$second['id']),200)['customer_id']===$customer,'existing customer reused');
$payloads=['deals'=>['customer_id'=>$customer,'title'=>'Deal A','amount'=>'1299.50'],'tasks'=>['customer_id'=>$customer,'title'=>'Follow up','due_at'=>'2027-01-05 10:30:00'],'tickets'=>['customer_id'=>$customer,'subject'=>'Help']];
$updates=['deals'=>['stage'=>'won'],'tasks'=>['completed'=>true],'tickets'=>['status'=>'closed']];
foreach($payloads as $kind=>$payload){
    result($c->collection(request('POST',$tokens['b'],$payload),$kind),404);
    $item=result($c->collection(request('POST',$tokens['a'],$payload),$kind),201);
    result($c->resource(request('GET',$tokens['b']),$kind,$item['id']),404);
    result($c->resource(request('PATCH',$tokens['b'],$updates[$kind]),$kind,$item['id']),404);
    result($c->resource(request('PATCH',$tokens['a'],['tenant_id'=>$tenants['b']]),$kind,$item['id']),400);
    result($c->resource(request('PATCH',$tokens['a'],$updates[$kind]),$kind,$item['id']),200);
    check(count(result($c->collection(request('GET',$tokens['a']),$kind),200)['items'])===1,'tenant list');
    check(count(result($c->collection(request('GET',$tokens['b']),$kind),200)['items'])===0,'foreign records leaked');
}
result($c->collection(request('POST',$tokens['a'],['customer_id'=>$customer,'title'=>'Bad','amount'=>'-1']),'deals'),400);
result($c->collection(request('POST',$tokens['a'],['customer_id'=>$customer,'title'=>'Bad','due_at'=>'2027-02-30 10:00:00']),'tasks'),400);
$view=result($c->customer360(request('GET',$tokens['reader']),$customer),200);
check($view['customer']['full_name']==='Alice','existing customer overwritten');
check(count($view['deals']['items'])===1&&count($view['tasks']['items'])===1&&count($view['tickets']['items'])===1&&count($view['leads']['items'])===2,'360 links missing');
check(count($view['recent_activity'])===8,'activity journal count');
result($c->customer360(request('GET',$tokens['b']),$customer),404);
$dash=result($c->dashboard(request('GET',$tokens['a'])),200);
check((string)$dash['won_amount']==='1299.50'&&(int)$dash['open_tasks']===0,'dashboard KPI incorrect');
check((int)result($c->dashboard(request('GET',$tokens['b'])),200)['customers']===0,'dashboard leak');
echo "CRM core integration: lead conversion, sales, tasks, tickets, dashboard, activity, permissions and tenant isolation passed\n";
