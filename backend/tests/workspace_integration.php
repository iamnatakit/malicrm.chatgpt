<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
use App\Database\Connection;
use App\Controller\AuthController;
use App\Controller\WorkspaceController;
use App\Controller\CrmCoreController;
use App\Security\WorkspaceSession;
use Symfony\Component\HttpFoundation\Request;
function check(bool $v,string $m):void{if(!$v)throw new RuntimeException($m);}
function req(string $url,string $method='GET',array $body=[],string $token='',array $headers=[]):Request{
    return Request::create('http://127.0.0.1'.$url,$method,[], $token?[WorkspaceSession::NAME=>$token]:[],[],array_merge(['HTTP_X_MALI_WORKSPACE'=>'1','CONTENT_TYPE'=>'application/json'],$headers),json_encode((object)$body));
}
function result($r,int $expected):array{check($r->getStatusCode()===$expected,'Expected '.$expected.' got '.$r->getStatusCode().' '.$r->getContent());return json_decode($r->getContent(),true,512,JSON_THROW_ON_ERROR);}
$db=Connection::open();$auth=new AuthController();$ws=new WorkspaceController();$crm=new CrmCoreController();$suffix=bin2hex(random_bytes(5));$tokens=[];$tenants=[];$emails=[];
foreach(['a','b','reader','none'] as $label){
    if(in_array($label,['a','b'],true)){$q=$db->prepare('INSERT INTO tenants(name) VALUES (?)');$q->execute(['Workspace '.$label]);$tenants[$label]=(string)$db->lastInsertId();}
    $t=$tenants[$label==='b'?'b':'a'];$email=$label.$suffix.'@example.invalid';$emails[$label]=$email;
    $q=$db->prepare("INSERT INTO accounts(tenant_id,email,password_hash,role) VALUES (?,?,?,'staff')");$q->execute([$t,$email,password_hash('workspace-ci-only-password',PASSWORD_DEFAULT)]);$id=$db->lastInsertId();
    foreach(match($label){'none'=>[],'reader'=>['crm.read'],default=>['crm.read','crm.write','inbox.manage','commerce.manage','marketing.manage','ai.manage','privacy.manage']} as $perm){$q=$db->prepare('INSERT INTO account_permissions VALUES (?,?)');$q->execute([$id,$perm]);}
    $body=['tenant_id'=>$t,'email'=>$email,'password'=>'workspace-ci-only-password'];
    result($auth->workspaceLogin(req('/api/auth/workspace/login','POST',$body,'',['HTTP_ORIGIN'=>'https://invalid.example'])),403);
    $r=$auth->workspaceLogin(req('/api/auth/workspace/login','POST',$body));$d=result($r,200);check(!isset($d['token']),'Bearer in response');
    $cookie=$r->headers->getCookies()[0];check($cookie->isHttpOnly()&&$cookie->getSameSite()==='strict','Cookie attributes');$tokens[$label]=$cookie->getValue();
}
function access(string $url,string $token,string $method='GET',array $body=[]):Request{$r=req($url,$method,$body,$token);WorkspaceSession::bridge($r);return $r;}
$profile=result($auth->session(access('/api/auth/session',$tokens['a'])),200);check(in_array('crm.read',$profile['permissions'],true)&&!isset($profile['token']),'Profile permissions');
$r=req('/api/auth/session','GET',[],$tokens['a'],['HTTP_X_MALI_WORKSPACE'=>'0']);WorkspaceSession::bridge($r);result($auth->session($r),401);
$r=req('/api/auth/session','GET',[],$tokens['a'],['HTTP_SEC_FETCH_SITE'=>'cross-site']);WorkspaceSession::bridge($r);result($auth->session($r),401);
$r=req('/api/auth/session','GET',[],$tokens['a'],['HTTP_AUTHORIZATION'=>'Bearer invalid']);WorkspaceSession::bridge($r);result($auth->session($r),401);
$t=$tokens['a'];$lead=result($crm->collection(access('/api/crm/leads',$t,'POST',['name'=>'Workspace Alice','email'=>'alice'.$suffix.'@example.invalid']),'leads'),201);
result($crm->resource(access('/api/crm/leads/'.$lead['id'],$t,'PATCH',['status'=>'qualified']),'leads',$lead['id']),200);
$customer=result($crm->convert(access('/api/crm/leads/'.$lead['id'].'/convert',$t,'POST'),$lead['id']),200)['customer_id'];
$tenant=$tenants['a'];
$q=$db->prepare("INSERT INTO conversations(tenant_id,customer_id,channel) VALUES (?,?,'web')");$q->execute([$tenant,$customer]);$thread=(string)$db->lastInsertId();
$q=$db->prepare("INSERT INTO sandbox_threads(tenant_id,conversation_id,channel,external_ref) VALUES (?,?,'web',?)");$q->execute([$tenant,$thread,$suffix]);
$q=$db->prepare("INSERT INTO sales_orders(tenant_id,customer_id,total) VALUES (?,?,100)");$q->execute([$tenant,$customer]);$order=(string)$db->lastInsertId();
$q=$db->prepare("INSERT INTO sandbox_orders(tenant_id,order_id,request_key,payload_hash) VALUES (?,?,?,?)");$q->execute([$tenant,$order,$suffix,hash('sha256',$suffix)]);
$view=result($ws->customer(access('/api/workspace/customer/'.$customer,$t),$customer),200);
check($view['customer']['full_name']==='Workspace Alice'&&($view['orders'][0]['id']??null)===$order&&($view['inbox'][0]['id']??null)===$thread&&isset($view['journeys']),'Customer links missing');
$reader=result($ws->customer(access('/api/workspace/customer/'.$customer,$tokens['reader']),$customer),200);check(!array_key_exists('orders',$reader)&&!array_key_exists('inbox',$reader)&&!array_key_exists('journeys',$reader),'Restricted data leaked');
result($ws->customer(access('/api/workspace/customer/'.$customer,$tokens['b']),$customer),404);
result($ws->customer(access('/api/workspace/customer/'.$customer,$tokens['none']),$customer),403);
$search=result($ws->search(access('/api/workspace/search?q=Workspace',$t)),200);check(count($search['customers'])===1&&count($search['leads'])===1,'Search result mismatch');
$foreign=result($ws->search(access('/api/workspace/search?q=Workspace',$tokens['b'])),200);check(!$foreign['customers']&&!$foreign['leads'],'Search leak');
$dash=result($ws->dashboard(access('/api/workspace/dashboard',$t)),200);check((int)$dash['crm']['customers']===1&&isset($dash['open_threads'],$dash['sandbox_orders'],$dash['pending_journeys']),'Dashboard missing');
$reader=result($ws->dashboard(access('/api/workspace/dashboard',$tokens['reader'])),200);check(array_keys($reader)===['crm'],'Dashboard permission leak');
result($auth->logout(access('/api/auth/logout',$t,'POST')),200);result($auth->session(access('/api/auth/session',$t)),401);
$result=result($auth->session(access('/api/auth/session',$tokens['b'])),200);check($result['tenant_id']===$tenants['b'],'Other session revoked');
if($file=getenv('WORKSPACE_HTTP_FIXTURE'))file_put_contents($file,json_encode(['tenant_id'=>$tenants['a'],'email'=>$emails['a'],'password'=>'workspace-ci-only-password']));
echo "Workspace integration passed: cookies, RBAC, tenant isolation, dashboard, search, customer links and logout\n";
