<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
use App\Database\Connection;
use App\Controller\MarketingStudioController;
use App\Repository\CrmCoreRepository;
use Symfony\Component\HttpFoundation\Request;

function check(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
function request(string $method,string $token='',array $b=[]):Request{return Request::create('/',$method,[],[],[],['HTTP_AUTHORIZATION'=>$token,'CONTENT_TYPE'=>'application/json'],json_encode((object)$b));}
function response($r,int $expected):array{check($r->getStatusCode()===$expected,'Expected '.$expected.' got '.$r->getStatusCode().' '.$r->getContent());return json_decode($r->getContent(),true,32,JSON_THROW_ON_ERROR);}
$db=Connection::open();
function sql(string $sql,array $args=[]):PDOStatement{global $db;$q=$db->prepare($sql);$q->execute($args);return $q;}
function seedCustomer(string $t,string $email,bool $consent):string{global $db;sql('INSERT INTO customers(tenant_id,email) VALUES (?,?)',[$t,$email]);$id=$db->lastInsertId();sql("INSERT INTO consent_events(tenant_id,customer_id,purpose,granted) VALUES (?,?,'email_marketing',?)",[$t,$id,(int)$consent]);return $id;}
function seedAccount(string $t,string $email,bool $marketing):array{global $db;sql("INSERT INTO accounts(tenant_id,email,password_hash,role) VALUES (?,?,?,'staff')",[$t,$email,password_hash('test-only-password',PASSWORD_DEFAULT)]);$id=$db->lastInsertId();if($marketing)sql("INSERT INTO account_permissions VALUES (?,'marketing.manage')",[$id]);$token=bin2hex(random_bytes(32));sql('INSERT INTO access_tokens(token_hash,account_id,expires_at) VALUES (?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 1 HOUR))',[hash('sha256',$token),$id]);return [$id,'Bearer '.$token];}
$suffix=bin2hex(random_bytes(5));sql('INSERT INTO tenants(name) VALUES (?)',['Marketing A']);$a=$db->lastInsertId();sql('INSERT INTO tenants(name) VALUES (?)',['Marketing B']);$b=$db->lastInsertId();
[$actor,$token]=seedAccount($a,'a'.$suffix.'@example.invalid',true);[$other,$otherToken]=seedAccount($b,'b'.$suffix.'@example.invalid',true);[, $denied]=seedAccount($a,'c'.$suffix.'@example.invalid',false);
$first=seedCustomer($a,'first@marketing.invalid',true);$second=seedCustomer($a,'second@marketing.invalid',true);$third=seedCustomer($a,'third@marketing.invalid',false);$fourth=seedCustomer($a,'fourth@marketing.invalid',true);$foreign=seedCustomer($b,'other@marketing.invalid',true);
sql('INSERT INTO marketing_suppressions VALUES (?,?)',[$a,$fourth]);
$mailBefore=(int)sql('SELECT COUNT(*) FROM email_jobs')->fetchColumn();
$c=new MarketingStudioController();
response($c->collection(request('GET'),'analytics'),401);
response($c->collection(request('GET',$denied),'analytics'),403);
function create($c,string $token,string $kind,array $b):string{return (string)response($c->collection(request('POST',$token,$b),$kind),201)['id'];}
$template=create($c,$token,'templates',['name'=>'Welcome','subject'=>'Welcome','body'=>'Plain text <script>alert(1)</script>']);
$follow=create($c,$token,'templates',['name'=>'Follow-up','subject'=>'Follow-up','body'=>'Test follow-up']);
$otherTemplate=create($c,$otherToken,'templates',['name'=>'Foreign','subject'=>'Foreign','body'=>'Foreign']);
response($c->collection(request('POST',$token,['name'=>'Bad','subject'=>"Bad\r\nBcc: test",'body'=>'Text']),'templates'),400);
check(count(response($c->collection(request('GET',$token),'templates'),200)['items'])===2,'template scope');
$segment=create($c,$token,'segments',['name'=>'Selected','criteria'=>['email_domain'=>'marketing.invalid']]);
$otherSegment=create($c,$otherToken,'segments',['name'=>'Other','criteria'=>[]]);
$payload=['name'=>'Campaign','segment_id'=>$segment,'trigger_kind'=>'manual','steps'=>[['template_id'=>$template,'delay_minutes'=>0],['template_id'=>$follow,'delay_minutes'=>60]]];
$bad=$payload;$bad['segment_id']=$otherSegment;response($c->collection(request('POST',$token,$bad),'campaigns'),404);
$bad=$payload;$bad['steps'][1]['template_id']=$otherTemplate;response($c->collection(request('POST',$token,$bad),'campaigns'),404);
$bad=$payload;$bad['steps'][1]['delay_minutes']=0;response($c->collection(request('POST',$token,$bad),'campaigns'),400);
$id=create($c,$token,'campaigns',$payload);
check(count(response($c->collection(request('GET',$token),'campaigns'),200)['items'])===1,'rollback or campaign scope');
response($c->resource(request('GET',$otherToken),$id),404);
response($c->action(request('POST',$otherToken),$id,'tick'),404);
response($c->action(request('POST',$token),$id,'enroll'),409);
$p=response($c->action(request('POST',$token),$id,'preview'),200);check($p['eligible']===2&&$p['blocked']===2,'preview consent/suppression');
response($c->resource(request('PATCH',$token,['status'=>'active']),$id),200);
check(response($c->action(request('POST',$token),$id,'enroll'),200)['enrolled']===4,'enrollment count');
check(response($c->action(request('POST',$token),$id,'enroll'),200)['enrolled']===0,'duplicate enrollment');
$r=response($c->action(request('POST',$token),$id,'tick'),200);check($r['simulated']===2,'first step');
check(response($c->action(request('POST',$token),$id,'tick'),200)['simulated']===0,'delay enforcement');
response($c->resource(request('PATCH',$token,['status'=>'paused']),$id),200);
response($c->action(request('POST',$token),$id,'tick'),409);
response($c->resource(request('PATCH',$token,['status'=>'active']),$id),200);
sql("INSERT INTO consent_events(tenant_id,customer_id,purpose,granted) VALUES (?,?,'email_marketing',0)",[$a,$first]);
sql("UPDATE marketing_journeys SET due_at=UTC_TIMESTAMP() WHERE tenant_id=? AND campaign_id=? AND state='pending'",[$a,$id]);
$r=response($c->action(request('POST',$token),$id,'tick'),200);
check($r['simulated']===1&&$r['blocked']===1,'follow-up consent recheck');
$d=response($c->resource(request('GET',$token),$id),200);check($d['analytics']['journeys']['completed']===1&&$d['analytics']['journeys']['blocked']===3&&$d['analytics']['step_events']['simulated']===3&&count($d['events'])===4,'analytics and timeline');
$autoPayload=$payload;$autoPayload['name']='Auto responder';$autoPayload['trigger_kind']='lead_converted';$auto=create($c,$token,'campaigns',$autoPayload);
$crm=new CrmCoreRepository($db);
$old=$crm->create($a,$actor,'leads',['name'=>'Old','email'=>'old@marketing.invalid']);
$crm->update($a,$actor,'leads',(string)$old['id'],['status'=>'qualified']);
$oldCustomer=(string)$crm->convert($a,$actor,(string)$old['id'])['customer_id'];
sql("INSERT INTO consent_events(tenant_id,customer_id,purpose,granted) VALUES (?,?,'email_marketing',1)",[$a,$oldCustomer]);
response($c->resource(request('PATCH',$token,['status'=>'active']),$auto),200);
$lead=$crm->create($a,$actor,'leads',['name'=>'New','email'=>'new@marketing.invalid']);
$crm->update($a,$actor,'leads',(string)$lead['id'],['status'=>'qualified']);
$newCustomer=(string)$crm->convert($a,$actor,(string)$lead['id'])['customer_id'];
sql("INSERT INTO consent_events(tenant_id,customer_id,purpose,granted) VALUES (?,?,'email_marketing',1)",[$a,$newCustomer]);
$r=response($c->action(request('POST',$token),$auto,'tick'),200);check($r['enrolled']===1&&$r['simulated']===1,'auto responder after activation');
$d=response($c->resource(request('GET',$token),$auto),200);check((string)$d['journeys'][0]['customer_id']===$newCustomer,'wrong auto responder recipient');
$crm->convert($a,$actor,(string)$lead['id']);
check(response($c->action(request('POST',$token),$auto,'tick'),200)['enrolled']===0,'auto dedup');
sql('INSERT INTO marketing_suppressions VALUES (?,?)',[$a,$newCustomer]);
sql('UPDATE marketing_journeys SET due_at=UTC_TIMESTAMP() WHERE tenant_id=? AND campaign_id=?',[$a,$auto]);
check(response($c->action(request('POST',$token),$auto,'tick'),200)['blocked']===1,'suppression stops follow-up');
$cancel=create($c,$token,'campaigns',$payload);
response($c->resource(request('PATCH',$token,['status'=>'active']),$cancel),200);
response($c->action(request('POST',$token),$cancel,'enroll'),200);
$d=response($c->resource(request('GET',$token),$cancel),200);
foreach($d['journeys'] as $j)if($j['state']==='pending'){$jid=(string)$j['id'];break;}
response($c->action(request('POST',$token,['journey_id'=>$jid]),$cancel,'cancel'),200);
response($c->action(request('POST',$token,['journey_id'=>$jid]),$cancel,'cancel'),409);
check(response($c->collection(request('GET',$otherToken),'analytics'),200)['enrolled']===0,'tenant analytics leakage');
check((int)sql('SELECT COUNT(*) FROM email_jobs')->fetchColumn()===$mailBefore,'simulation wrote live mail queue');
check((int)sql('SELECT COUNT(*) FROM marketing_campaign_audit WHERE tenant_id=?',[$a])->fetchColumn()>0,'missing audit');
echo "Marketing simulation integration: RBAC, tenant scope, rollback, consent, suppression, delay, pause, auto trigger, dedup, cancellation, analytics and no live queue writes passed\n";
