<?php
declare(strict_types=1);
namespace App\Marketing;
use App\Repository\CrmFailure;
use PDO;

/** Deliberately has no dependency on the delivery queue or transport. */
final class Simulation {
    public function __construct(private PDO $db) {}
    private function query(string $sql,array $args=[]): \PDOStatement {
        $q=$this->db->prepare($sql);$q->execute($args);return $q;
    }
    private function tx(callable $f): mixed {
        $this->db->beginTransaction();
        try {$r=$f();$this->db->commit();return $r;}
        catch(\Throwable $e){$this->db->rollBack();throw $e;}
    }
    private function id(mixed $v):string {
        if(!is_string($v)||!preg_match('/^[1-9][0-9]{0,19}$/D',$v)||(strlen($v)===20&&strcmp($v,'18446744073709551615')>0))throw new CrmFailure(400,'Invalid ID');
        return $v;
    }
    private function value(mixed $v,int $max):string {
        if(!is_string($v)||trim($v)===''||strlen($v)>$max)throw new CrmFailure(400,'Invalid text');
        return $v;
    }
    private function ids(array $row):array {
        foreach(['id','campaign_id','customer_id','segment_id','template_id','journey_id','start_activity_id'] as $key)if(isset($row[$key]))$row[$key]=(string)$row[$key];
        return $row;
    }
    private function fields(array $b,array $allowed):void {
        if(array_diff(array_keys($b),$allowed))throw new CrmFailure(400,'Unexpected field');
    }
    public function templates(string $t):array {
        return array_map($this->ids(...),$this->query('SELECT id,name,subject,body,created_at FROM marketing_templates WHERE tenant_id=? ORDER BY id DESC LIMIT 100',[$t])->fetchAll(PDO::FETCH_ASSOC));
    }
    public function template(string $t,array $b):array {
        $this->fields($b,['name','subject','body']);
        $name=$this->value($b['name']??null,255);$subject=$this->value($b['subject']??null,255);$body=$this->value($b['body']??null,16000);
        if(preg_match('/[\x00-\x1f\x7f]/',$subject))throw new CrmFailure(400,'Invalid subject');
        $this->query('INSERT INTO marketing_templates(tenant_id,name,subject,body) VALUES (?,?,?,?)',[$t,$name,$subject,$body]);return ['id'=>$this->db->lastInsertId()];
    }
    public function segments(string $t):array {
        return array_map($this->ids(...),(new WorkflowAdmin($this->db))->segments($t));
    }
    public function campaigns(string $t):array {
        return array_map($this->ids(...),$this->query('SELECT c.id,c.name,c.status,m.segment_id,m.trigger_kind FROM campaigns c JOIN marketing_campaign_config m ON m.tenant_id=c.tenant_id AND m.campaign_id=c.id WHERE c.tenant_id=? ORDER BY c.id DESC LIMIT 100',[$t])->fetchAll(PDO::FETCH_ASSOC));
    }
    private function campaign(string $t,string $id,bool $lock=false):array {
        $this->id($id);$r=$this->query('SELECT c.id,c.name,c.status,m.segment_id,m.trigger_kind,m.start_activity_id FROM campaigns c JOIN marketing_campaign_config m ON m.tenant_id=c.tenant_id AND m.campaign_id=c.id WHERE c.tenant_id=? AND c.id=?'.($lock?' FOR UPDATE':''),[$t,$id])->fetch(PDO::FETCH_ASSOC);
        if(!$r)throw new CrmFailure(404,'Campaign not found');return $this->ids($r);
    }
    private function criteria(string $t,string $segment):array {
        $raw=$this->query('SELECT criteria FROM customer_segments WHERE tenant_id=? AND id=?',[$t,$segment])->fetchColumn();
        if($raw===false)throw new CrmFailure(404,'Segment not found');
        try{return SegmentCriteria::compile(json_decode($raw,true,32,JSON_THROW_ON_ERROR));}
        catch(\InvalidArgumentException|\JsonException){throw new CrmFailure(400,'Invalid segment');}
    }
    public function create(string $t,string $actor,array $b):array {
        $this->fields($b,['name','segment_id','trigger_kind','steps']);
        $name=$this->value($b['name']??null,255);$segment=$this->id($b['segment_id']??null);$trigger=$b['trigger_kind']??null;$steps=$b['steps']??null;
        if(!in_array($trigger,['manual','lead_converted'],true)||!is_array($steps)||!array_is_list($steps)||count($steps)<1||count($steps)>10)throw new CrmFailure(400,'Invalid trigger or steps');
        return $this->tx(function()use($t,$actor,$name,$segment,$trigger,$steps){
            $this->criteria($t,$segment);
            $this->query('INSERT INTO campaigns(tenant_id,name) VALUES (?,?)',[$t,$name]);$id=$this->db->lastInsertId();
            $this->query('INSERT INTO marketing_campaign_config(tenant_id,campaign_id,segment_id,trigger_kind) VALUES (?,?,?,?)',[$t,$id,$segment,$trigger]);
            foreach($steps as $i=>$step){
                if(!is_array($step))throw new CrmFailure(400,'Invalid step');
                $this->fields($step,['template_id','delay_minutes']);
                $template=$this->id($step['template_id']??null);$delay=$step['delay_minutes']??null;
                if(!is_int($delay)||$delay<0||$delay>43200||($i>0&&$delay<1))throw new CrmFailure(400,'Invalid delay');
                if(!$this->query('SELECT 1 FROM marketing_templates WHERE tenant_id=? AND id=?',[$t,$template])->fetchColumn())throw new CrmFailure(404,'Template not found');
                $this->query('INSERT INTO marketing_steps VALUES (?,?,?,?,?)',[$t,$id,$i+1,$template,$delay]);
            }
            $this->audit($t,$id,$actor,'created');return ['id'=>$id];
        });
    }
    private function audit(string $t,string $id,?string $actor,string $action):void {
        $this->query('INSERT INTO marketing_campaign_audit(tenant_id,campaign_id,account_id,action) VALUES (?,?,?,?)',[$t,$id,$actor,$action]);
    }
    public function status(string $t,string $actor,string $id,array $b):array {
        $this->fields($b,['status']);$status=$b['status']??null;
        if(!in_array($status,['active','paused'],true))throw new CrmFailure(400,'Invalid status');
        return $this->tx(function()use($t,$actor,$id,$status){
            $c=$this->campaign($t,$id,true);
            if($c['status']===$status)return ['status'=>$status];
            if($c['status']==='draft'&&$status==='paused')throw new CrmFailure(409,'Activate first');
            if($c['status']==='draft'){
                $start=$this->query('SELECT COALESCE(MAX(id),0) FROM crm_activity WHERE tenant_id=?',[$t])->fetchColumn();
                $this->query('UPDATE marketing_campaign_config SET start_activity_id=? WHERE tenant_id=? AND campaign_id=?',[$start,$t,$id]);
            }
            $this->query('UPDATE campaigns SET status=? WHERE tenant_id=? AND id=?',[$status,$t,$id]);$this->audit($t,$id,$actor,$status);
            return ['status'=>$status,'mode'=>'simulation'];
        });
    }
    private function eligibility(string $t,string $customer):?string {
        $q=$this->query("SELECT (SELECT granted FROM consent_events WHERE tenant_id=c.tenant_id AND customer_id=c.id AND purpose='email_marketing' ORDER BY id DESC LIMIT 1) AS consented,
        EXISTS(SELECT 1 FROM marketing_suppressions WHERE tenant_id=c.tenant_id AND customer_id=c.id) AS suppressed FROM customers c WHERE c.tenant_id=? AND c.id=?",[$t,$customer])->fetch(PDO::FETCH_ASSOC);
        if(!$q||!(bool)$q['consented'])return 'no_consent';
        if((bool)$q['suppressed'])return 'suppressed';
        return null;
    }
    private function audience(string $t,array $c,bool $exclude):array {
        [$where,$args]=$this->criteria($t,(string)$c['segment_id']);
        $sql="SELECT c.id FROM customers c WHERE c.tenant_id=? AND ($where)";$params=[$t,...$args];
        if($c['trigger_kind']==='lead_converted'){
            $sql.=" AND EXISTS (SELECT 1 FROM crm_activity a WHERE a.tenant_id=c.tenant_id AND a.customer_id=c.id AND a.resource='leads' AND a.action='converted' AND a.id>?)";
            $params[]=$c['start_activity_id']??'18446744073709551615';
        }
        if($exclude){$sql.=' AND NOT EXISTS (SELECT 1 FROM marketing_journeys j WHERE j.tenant_id=c.tenant_id AND j.customer_id=c.id AND j.campaign_id=?)';$params[]=$c['id'];}
        return $this->query($sql.' ORDER BY c.id LIMIT 101',$params)->fetchAll(PDO::FETCH_COLUMN);
    }
    public function preview(string $t,string $id):array {
        $c=$this->campaign($t,$id);$ids=$this->audience($t,$c,true);$eligible=0;$blocked=0;
        foreach(array_slice($ids,0,100) as $customer){if($this->eligibility($t,(string)$customer)===null)$eligible++;else $blocked++;}
        return ['eligible'=>$eligible,'blocked'=>$blocked,'more'=>count($ids)>100,'mode'=>'simulation'];
    }
    private function enrollBatch(string $t,array $c):int {
        $ids=array_slice($this->audience($t,$c,true),0,100);
        $delay=(int)$this->query('SELECT delay_minutes FROM marketing_steps WHERE tenant_id=? AND campaign_id=? AND step_no=1',[$t,$c['id']])->fetchColumn();
        foreach($ids as $customer){
            $reason=$this->eligibility($t,(string)$customer);
            $this->query('INSERT INTO marketing_journeys(tenant_id,campaign_id,customer_id,due_at,state,reason) VALUES (?,?,?,TIMESTAMPADD(MINUTE,?,UTC_TIMESTAMP()),?,?)',[$t,$c['id'],$customer,$delay,$reason?'blocked':'pending',$reason]);
        }
        return count($ids);
    }
    public function enroll(string $t,string $actor,string $id):array {
        return $this->tx(function()use($t,$actor,$id){
            $c=$this->campaign($t,$id,true);
            if($c['status']!=='active'||$c['trigger_kind']!=='manual')throw new CrmFailure(409,'Active manual campaign required');
            $n=$this->enrollBatch($t,$c);$this->audit($t,$id,$actor,'enroll');return ['enrolled'=>$n,'mode'=>'simulation'];
        });
    }
    public function tick(string $t,?string $actor,string $id):array {
        return $this->tx(function()use($t,$actor,$id){
            $policy=new \App\Saas\Policy($this->db);$policy->lock($t);$policy->requireFeature($t,'marketing');
            $c=$this->campaign($t,$id,true);
            if($c['status']!=='active')throw new CrmFailure(409,'Campaign not active');
            $n=$c['trigger_kind']==='lead_converted'?$this->enrollBatch($t,$c):0;
            $rows=$this->query("SELECT id,customer_id,next_step FROM marketing_journeys WHERE tenant_id=? AND campaign_id=? AND state='pending' AND due_at<=UTC_TIMESTAMP() ORDER BY due_at,id LIMIT 100 FOR UPDATE",[$t,$id])->fetchAll(PDO::FETCH_ASSOC);
            $simulated=0;$blocked=0;$quotaReached=false;
            foreach($rows as $j){
                $reason=$this->eligibility($t,(string)$j['customer_id']);$step=(int)$j['next_step'];
                if(!$reason){try{$policy->meter($t,'email');}catch(CrmFailure $e){if($e->status!==429)throw $e;$quotaReached=true;break;}}
                $this->query('INSERT INTO marketing_simulation_events(tenant_id,journey_id,step_no,outcome,reason) VALUES (?,?,?,?,?)',[$t,$j['id'],$step,$reason?'blocked':'simulated',$reason]);
                if($reason){$blocked++;$this->query("UPDATE marketing_journeys SET state='blocked',reason=? WHERE tenant_id=? AND id=?",[$reason,$t,$j['id']]);continue;}
                $simulated++;
                $delay=$this->query('SELECT delay_minutes FROM marketing_steps WHERE tenant_id=? AND campaign_id=? AND step_no=?',[$t,$id,$step+1])->fetchColumn();
                if($delay===false)$this->query("UPDATE marketing_journeys SET state='completed' WHERE tenant_id=? AND id=?",[$t,$j['id']]);
                else $this->query('UPDATE marketing_journeys SET next_step=?,due_at=TIMESTAMPADD(MINUTE,?,UTC_TIMESTAMP()) WHERE tenant_id=? AND id=?',[$step+1,(int)$delay,$t,$j['id']]);
            }
            if($actor!==null||$n||$rows)$this->audit($t,$id,$actor,'tick');
            return ['enrolled'=>$n,'simulated'=>$simulated,'blocked'=>$blocked,'quota_reached'=>$quotaReached,'mode'=>'simulation'];
        });
    }
    public function cancel(string $t,string $actor,string $id,string $journey):array {
        $this->id($journey);
        return $this->tx(function()use($t,$actor,$id,$journey){
            $this->campaign($t,$id,true);
            $q=$this->query("UPDATE marketing_journeys SET state='cancelled',reason='operator' WHERE tenant_id=? AND campaign_id=? AND id=? AND state='pending'",[$t,$id,$journey]);
            if(!$q->rowCount())throw new CrmFailure(409,'No pending journey');
            $this->audit($t,$id,$actor,'cancel_journey');return ['status'=>'cancelled'];
        });
    }
    public function detail(string $t,string $id):array {
        $c=$this->campaign($t,$id);
        $c['steps']=$this->query('SELECT s.step_no,s.template_id,s.delay_minutes,m.name,m.subject FROM marketing_steps s JOIN marketing_templates m ON m.tenant_id=s.tenant_id AND m.id=s.template_id WHERE s.tenant_id=? AND s.campaign_id=? ORDER BY s.step_no',[$t,$id])->fetchAll(PDO::FETCH_ASSOC);
        $c['journeys']=$this->query('SELECT id,customer_id,next_step,due_at,state,reason FROM marketing_journeys WHERE tenant_id=? AND campaign_id=? ORDER BY id DESC LIMIT 100',[$t,$id])->fetchAll(PDO::FETCH_ASSOC);
        $c['events']=$this->query('SELECT e.journey_id,e.step_no,e.outcome,e.reason,e.created_at FROM marketing_simulation_events e JOIN marketing_journeys j ON j.tenant_id=e.tenant_id AND j.id=e.journey_id WHERE j.tenant_id=? AND j.campaign_id=? ORDER BY e.created_at DESC,e.journey_id DESC,e.step_no DESC LIMIT 100',[$t,$id])->fetchAll(PDO::FETCH_ASSOC);
        foreach(['steps','journeys','events'] as $key)$c[$key]=array_map($this->ids(...),$c[$key]);
        $c['analytics']=$this->analytics($t,$id);$c['mode']='simulation';return $c;
    }
    public function analytics(string $t,?string $id=null):array {
        $where='j.tenant_id=?';$args=[$t];if($id!==null){$where.=' AND j.campaign_id=?';$args[]=$id;}
        $states=array_fill_keys(['pending','completed','blocked','cancelled'],0);
        foreach($this->query("SELECT j.state,COUNT(*) AS n FROM marketing_journeys j WHERE $where GROUP BY j.state",$args)->fetchAll(PDO::FETCH_ASSOC) as $r)$states[$r['state']]=(int)$r['n'];
        $events=array_fill_keys(['simulated','blocked'],0);
        foreach($this->query("SELECT e.outcome,COUNT(*) AS n FROM marketing_simulation_events e JOIN marketing_journeys j ON j.tenant_id=e.tenant_id AND j.id=e.journey_id WHERE $where GROUP BY e.outcome",$args)->fetchAll(PDO::FETCH_ASSOC) as $r)$events[$r['outcome']]=(int)$r['n'];
        return ['mode'=>'simulation','enrolled'=>array_sum($states),'journeys'=>$states,'step_events'=>$events];
    }
}
