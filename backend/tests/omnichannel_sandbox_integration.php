<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
use App\Database\Connection;
use App\Controller\SandboxController;
use Symfony\Component\HttpFoundation\Request;
function check(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
function req(string $method,string $token='',array $b=[],array $headers=[]):Request{return Request::create('/',$method,[],[],[],['HTTP_AUTHORIZATION'=>$token,'CONTENT_TYPE'=>'application/json',...$headers],json_encode((object)$b));}
function result($r,int $status):array{check($r->getStatusCode()===$status,'Expected '.$status.' got '.$r->getStatusCode().' '.$r->getContent());return json_decode($r->getContent(),true,32,JSON_THROW_ON_ERROR);}
$db=Connection::open();
function sql(string $s,array $p=[]):PDOStatement{global $db;$q=$db->prepare($s);$q->execute($p);return $q;}
function tenant(string $n):string{global $db;sql('INSERT INTO tenants(name) VALUES (?)',[$n]);return $db->lastInsertId();}
function customer(string $t,string $email):string{global $db;sql('INSERT INTO customers(tenant_id,email) VALUES (?,?)',[$t,$email]);return $db->lastInsertId();}
function account(string $t,string $email,?string $customer,array $permissions=[]):array{global $db;sql('INSERT INTO accounts(tenant_id,email,password_hash,role,customer_id) VALUES (?,?,?,?,?)',[$t,$email,password_hash('test-only-password',PASSWORD_DEFAULT),$customer===null?'staff':'customer',$customer]);$id=$db->lastInsertId();foreach($permissions as $p)sql('INSERT INTO account_permissions VALUES (?,?)',[$id,$p]);$token=bin2hex(random_bytes(32));sql('INSERT INTO access_tokens VALUES (?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 1 HOUR))',[hash('sha256',$token),$id]);return [$id,'Bearer '.$token];}
$a=tenant('Sandbox A');$b=tenant('Sandbox B');$one=customer($a,'one@example.invalid');$two=customer($a,'two@example.invalid');$foreign=customer($b,'foreign@example.invalid');
[$agent,$staff]=account($a,'agent@example.invalid',null,['inbox.manage','commerce.manage']);[$otherAgent,$otherStaff]=account($b,'agent@example.invalid',null,['inbox.manage','commerce.manage']);[, $denied]=account($a,'denied@example.invalid',null);
[, $user]=account($a,'one@example.invalid',$one);[, $userTwo]=account($a,'two@example.invalid',$two);[, $userB]=account($b,'foreign@example.invalid',$foreign);
$c=new SandboxController();
result($c->threads(req('GET'),'inbox'),401);result($c->threads(req('GET',$denied),'inbox'),403);result($c->threads(req('GET',$user),'inbox'),403);result($c->threads(req('GET',$staff),'web'),403);
$web=result($c->threads(req('POST',$user),'web'),201)['id'];check(result($c->threads(req('POST',$user),'web'),201)['id']===$web,'duplicate web thread');
result($c->threads(req('POST',$user,['customer_id'=>$two]),'web'),400);
result($c->messages(req('POST',$user,['body'=>'hello']),'web',$web),201);result($c->messages(req('GET',$userTwo),'web',$web),404);result($c->messages(req('GET',$userB),'web',$web),404);
result($c->messages(req('POST',$staff,['body'=>'agent reply']),'inbox',$web),201);
check(count(result($c->messages(req('GET',$user),'web',$web),200)['items'])===2,'web conversation');
result($c->thread(req('PATCH',$staff,['assigned_account_id'=>$otherAgent]),$web),404);result($c->thread(req('PATCH',$staff,['assigned_account_id'=>$agent]),$web),200);
result($c->thread(req('PATCH',$staff,['status'=>'closed']),$web),200);result($c->messages(req('POST',$user,['body'=>'closed']),'web',$web),409);result($c->thread(req('PATCH',$staff,['status'=>'open']),$web),200);
$payload=['customer_id'=>$one,'channel'=>'line','external_ref'=>'sandbox-user'];
$line=result($c->threads(req('POST',$staff,$payload),'inbox'),201)['id'];
$bad=$payload;$bad['customer_id']=$foreign;result($c->threads(req('POST',$staff,$bad),'inbox'),404);
$bad['customer_id']=$two;result($c->threads(req('POST',$staff,$bad),'inbox'),409);
$fb=result($c->threads(req('POST',$staff,['customer_id'=>$one,'channel'=>'facebook','external_ref'=>'sandbox-user']),'inbox'),201)['id'];
result($c->messages(req('GET',$user),'web',$line),404);result($c->messages(req('GET',$otherStaff),'inbox',$line),404);
$event=['event_id'=>'event-1','external_ref'=>'sandbox-user','body'=>'LINE test'];
check(!result($c->simulate(req('POST',$staff,$event),'line'),200)['duplicate'],'simulate initial');
check(result($c->simulate(req('POST',$staff,$event),'line'),200)['duplicate'],'simulate replay');
$bad=$event;$bad['body']='changed';result($c->simulate(req('POST',$staff,$bad),'line'),409);
result($c->simulate(req('POST',$staff,$event),'facebook'),200);
check(count(result($c->messages(req('GET',$staff),'inbox',$line),200)['items'])===1,'duplicate line message');
check(count(result($c->messages(req('GET',$staff),'inbox',$fb),200)['items'])===1,'facebook message');
putenv('MALI_SANDBOX_WEBHOOK_ENABLED=0');result($c->webhook(req('POST','',$event),$a,'line'),404);
$key=bin2hex(random_bytes(32));putenv('MALI_SANDBOX_WEBHOOK_ENABLED=1');putenv('MALI_SANDBOX_WEBHOOK_KEYS='.json_encode([$a.':line'=>$key]));
$event['event_id']='signed-2';
function signed(string $t,string $channel,array $b,string $key,int $time):Request{$ts=(string)$time;$raw=json_encode((object)$b);$sig=hash_hmac('sha256',$t."\n".$channel."\n".$ts."\n".$raw,$key);return req('POST','',$b,['HTTP_X_MALI_TIMESTAMP'=>$ts,'HTTP_X_MALI_SIGNATURE'=>$sig]);}
result($c->webhook(req('POST','',$event),$a,'line'),401);
result($c->webhook(signed($a,'line',$event,$key,time()-301),$a,'line'),401);
result($c->webhook(signed($a,'line',$event,$key,time()),$b,'line'),401);
result($c->webhook(signed($a,'line',$event,$key,time()),$a,'facebook'),401);
result($c->webhook(signed($a,'line',$event,'wrong-key',time()),$a,'line'),401);
check(!result($c->webhook(signed($a,'line',$event,$key,time()),$a,'line'),200)['duplicate'],'signed receipt');
check(result($c->webhook(signed($a,'line',$event,$key,time()),$a,'line'),200)['duplicate'],'signed replay');
putenv('MALI_SANDBOX_WEBHOOK_ENABLED=0');putenv('MALI_SANDBOX_WEBHOOK_KEYS');
result($c->commerce(req('GET',$user),'products'),403);result($c->commerce(req('GET',$denied),'orders'),403);
function product($c,string $token,string $sku,string $price):string{return result($c->commerce(req('POST',$token,['sku'=>$sku,'name'=>$sku,'price'=>$price]),'products'),201)['id'];}
$p1=product($c,$staff,'P1','10.25');$p2=product($c,$staff,'P2','20.10');$p3=product($c,$otherStaff,'P1','1.00');
result($c->commerce(req('POST',$staff,['sku'=>'P1','name'=>'duplicate','price'=>'1']),'products'),409);result($c->change(req('PATCH',$staff,['price'=>'1.00']),'products',$p3),404);
$input=['customer_id'=>$one,'request_key'=>'order-1','items'=>[['product_id'=>$p1,'quantity'=>2],['product_id'=>$p2,'quantity'=>3]]];
$bad=$input;$bad['items'][1]['product_id']=$p3;result($c->commerce(req('POST',$staff,$bad),'orders'),404);
check(count(result($c->commerce(req('GET',$staff),'orders'),200)['items'])===0,'rollback');
$order=result($c->commerce(req('POST',$staff,$input),'orders'),201)['id'];
check(result($c->commerce(req('POST',$staff,$input),'orders'),201)['existing'],'order dedup');
$bad=$input;$bad['items'][0]['quantity']=3;result($c->commerce(req('POST',$staff,$bad),'orders'),409);
$d=result($c->orderDetail(req('GET',$staff),$order),200);check($d['total']==='80.80'&&count($d['items'])===2,'decimal total');
result($c->orderDetail(req('GET',$otherStaff),$order),404);
result($c->change(req('PATCH',$staff,['price'=>'100.00']),'products',$p1),200);
check(result($c->orderDetail(req('GET',$staff),$order),200)['total']==='80.80','price snapshot');
result($c->change(req('PATCH',$staff,['status'=>'confirmed']),'orders',$order),200);
result($c->change(req('PATCH',$staff,['status'=>'cancelled']),'orders',$order),409);
result($c->change(req('PATCH',$staff,['active'=>false]),'products',$p2),200);
$bad=$input;$bad['request_key']='order-2';result($c->commerce(req('POST',$staff,$bad),'orders'),404);
check(count(result($c->commerce(req('GET',$otherStaff),'analytics'),200)['items'])===0,'tenant analytics');
check(count(result($c->commerce(req('GET',$staff),'analytics'),200)['items'])===1,'analytics');
check((int)sql('SELECT COUNT(*) FROM sandbox_audit WHERE tenant_id=?',[$a])->fetchColumn()>0,'audit missing');
echo "Omnichannel sandbox integration: staff/customer isolation, assignment, signed replay protection, dedup, transactional order totals and RBAC passed\n";
