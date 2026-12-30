<?php
declare(strict_types=1);
namespace App\Controller;
use App\Database\Connection;
use App\Security\AuthService;
use App\Repository\CrmFailure;
use PDO;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
final class EnterpriseController {
    private function q(PDO $db,string $sql,array $args=[]):\PDOStatement{$q=$db->prepare($sql);$q->execute($args);return $q;}
    private function run(Request $r,callable $fn,string $permission='privacy.manage'):JsonResponse {
        $headers=['Cache-Control'=>'no-store'];
        try{
            $db=Connection::open();$auth=new AuthService($db);$a=$auth->actor($r->headers->get('Authorization',''),$permission==='privacy.manage');
            if(!$a)throw new CrmFailure(401,'Unauthorized');
            if(($a['role']!=='customer'||$permission!=='privacy.manage')&&!$auth->permits($a,$permission))throw new CrmFailure(403,'Forbidden');
            return new JsonResponse($fn($db,$a),200,$headers);
        }catch(CrmFailure $e){return new JsonResponse(['error'=>$e->getMessage()],$e->status,$headers);}
    }
    private function body(Request $r):array {
        if(strlen($r->getContent())>4096)throw new CrmFailure(413,'Payload too large');
        try{$b=json_decode($r->getContent(),false,8,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new CrmFailure(400,'Invalid JSON');}
        if(!$b instanceof \stdClass)throw new CrmFailure(400,'Expected object');return (array)$b;
    }
    private function customer(PDO $db,array $a,string $id,bool $lock=false):void {
        if($a['role']==='customer'&&(string)$a['customer_id']!==$id)throw new CrmFailure(404,'Not found');
        if(!$this->q($db,'SELECT id FROM customers WHERE tenant_id=? AND id=?'.($lock?' FOR UPDATE':''),[$a['tenant_id'],$id])->fetchColumn())throw new CrmFailure(404,'Not found');
    }
    #[Route('/api/privacy/customers/{id}/consent',methods:['GET','POST'],requirements:['id'=>'[1-9][0-9]{0,19}'])]
    public function consent(Request $r,string $id):JsonResponse {
        return $this->run($r,function(PDO $db,array $a)use($r,$id){
            $t=$a['tenant_id'];
            if($r->isMethod('POST')){
                $b=$this->body($r);if(array_keys($b)!==['granted']||!is_bool($b['granted']))throw new CrmFailure(400,'Expected granted boolean');
                if($b['granted']&&$a['role']!=='customer')throw new CrmFailure(403,'Only the customer may grant consent');
                $db->beginTransaction();
                try{
                    $this->customer($db,$a,$id,true);
                    $this->q($db,"INSERT INTO consent_events(tenant_id,customer_id,purpose,granted) VALUES (?,?,'email_marketing',?)",[$t,$id,(int)$b['granted']]);$event=$db->lastInsertId();
                    $this->q($db,'INSERT INTO privacy_consent_audit(event_id,tenant_id,actor_id) VALUES (?,?,?)',[$event,$t,$a['id']]);
                    if(!$b['granted'])$this->q($db,'INSERT INTO marketing_suppressions(tenant_id,customer_id) VALUES (?,?) ON DUPLICATE KEY UPDATE customer_id=marketing_suppressions.customer_id',[$t,$id]);
                    $db->commit();
                }catch(\Throwable $e){$db->rollBack();throw $e;}
            }else $this->customer($db,$a,$id);
            $events=$this->q($db,"SELECT id,granted,created_at FROM consent_events WHERE tenant_id=? AND customer_id=? AND purpose='email_marketing' ORDER BY id DESC LIMIT 100",[$t,$id])->fetchAll(PDO::FETCH_ASSOC);
            $suppressed=(bool)$this->q($db,'SELECT 1 FROM marketing_suppressions WHERE tenant_id=? AND customer_id=?',[$t,$id])->fetchColumn();
            return ['events'=>$events,'suppressed'=>$suppressed,'marketing_allowed'=>!$suppressed&&(bool)($events[0]['granted']??false)];
        });
    }
    #[Route('/api/privacy/customers/{id}/requests',methods:['GET','POST'],requirements:['id'=>'[1-9][0-9]{0,19}'])]
    public function requests(Request $r,string $id):JsonResponse {
        return $this->run($r,function(PDO $db,array $a)use($r,$id){
            $t=$a['tenant_id'];$this->customer($db,$a,$id);
            if($r->isMethod('POST')){
                $b=$this->body($r);if(array_keys($b)!==['kind']||!in_array($b['kind'],['access','correction','erasure','restriction','portability','objection'],true))throw new CrmFailure(400,'Invalid request kind');
                $db->beginTransaction();
                try{
                    $this->customer($db,$a,$id,true);
                    if($this->q($db,"SELECT id FROM privacy_requests WHERE tenant_id=? AND customer_id=? AND kind=? AND status<>'closed'",[$t,$id,$b['kind']])->fetchColumn())throw new CrmFailure(409,'Request already open');
                    $this->q($db,'INSERT INTO privacy_requests(tenant_id,customer_id,kind) VALUES (?,?,?)',[$t,$id,$b['kind']]);$rid=$db->lastInsertId();
                    $this->q($db,"INSERT INTO privacy_request_audit(request_id,tenant_id,actor_id,status) VALUES (?,?,?,'open')",[$rid,$t,$a['id']]);$db->commit();
                }catch(\Throwable $e){$db->rollBack();throw $e;}
            }
            return ['items'=>$this->q($db,'SELECT id,kind,status,created_at,updated_at FROM privacy_requests WHERE tenant_id=? AND customer_id=? ORDER BY id DESC LIMIT 100',[$t,$id])->fetchAll(PDO::FETCH_ASSOC)];
        });
    }
    #[Route('/api/privacy/requests/{id}',methods:['PATCH'],requirements:['id'=>'[1-9][0-9]{0,19}'])]
    public function resolve(Request $r,string $id):JsonResponse {
        return $this->run($r,function(PDO $db,array $a)use($r,$id){
            if($a['role']!=='staff')throw new CrmFailure(403,'Forbidden');
            $b=$this->body($r);if(array_keys($b)!==['status']||!in_array($b['status'],['reviewing','closed'],true))throw new CrmFailure(400,'Invalid status');
            $t=$a['tenant_id'];$db->beginTransaction();
            try{
                $status=$this->q($db,'SELECT status FROM privacy_requests WHERE tenant_id=? AND id=? FOR UPDATE',[$t,$id])->fetchColumn();
                if($status===false)throw new CrmFailure(404,'Not found');
                if($status==='closed'||($status==='open'&&$b['status']==='closed'))throw new CrmFailure(409,'Invalid transition');
                $this->q($db,'UPDATE privacy_requests SET status=? WHERE tenant_id=? AND id=?',[$b['status'],$t,$id]);
                $this->q($db,'INSERT INTO privacy_request_audit(request_id,tenant_id,actor_id,status) VALUES (?,?,?,?)',[$id,$t,$a['id'],$b['status']]);$db->commit();return ['id'=>$id,'status'=>$b['status'],'automatic_data_action'=>false];
            }catch(\Throwable $e){$db->rollBack();throw $e;}
        });
    }
    #[Route('/api/ops/overview',methods:['GET'])]
    public function ops(Request $r):JsonResponse {
        return $this->run($r,function(PDO $db,array $a){
            $t=$a['tenant_id'];$counts=[];
            foreach(['mail_queued'=>"SELECT COUNT(*) FROM email_jobs WHERE tenant_id=? AND state='queued'",'mail_uncertain'=>"SELECT COUNT(*) FROM email_jobs WHERE tenant_id=? AND state='uncertain'",'handoffs_pending'=>"SELECT COUNT(*) FROM ai_handoffs WHERE tenant_id=? AND status='pending'",'privacy_open'=>"SELECT COUNT(*) FROM privacy_requests WHERE tenant_id=? AND status<>'closed'",'ai_attempts_today'=>"SELECT COUNT(*) FROM ai_mock_runs WHERE tenant_id=? AND created_at>=UTC_DATE()"] as $key=>$sql)$counts[$key]=(int)$this->q($db,$sql,[$t])->fetchColumn();
            return ['counts'=>$counts,'mail_enabled'=>getenv('MAIL_DELIVERY_ENABLED')==='1','webhook_enabled'=>getenv('MALI_SANDBOX_WEBHOOK_ENABLED')==='1','ai_driver'=>getenv('AI_MOCK_DRIVER')?:'php','privileged_mfa_required'=>getenv('MALI_REQUIRE_PRIVILEGED_MFA')==='1'];
        },'ops.read');
    }
}
