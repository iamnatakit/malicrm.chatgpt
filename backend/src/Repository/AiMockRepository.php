<?php
declare(strict_types=1);
namespace App\Repository;
use App\Ai\MockClient;
use PDO;
final class AiMockRepository {
    public function __construct(private PDO $db){}
    private function q(string $sql,array $args=[]):\PDOStatement{$q=$this->db->prepare($sql);$q->execute($args);return $q;}
    private function tx(callable $f):mixed{$this->db->beginTransaction();try{$r=$f();$this->db->commit();return $r;}catch(\Throwable $e){$this->db->rollBack();throw $e;}}
    private function rows(string $sql,array $args):array{return array_map(function($r){foreach(['id','run_id','account_id','resolved_by'] as $k)if(isset($r[$k]))$r[$k]=(string)$r[$k];return $r;},$this->q($sql,$args)->fetchAll(PDO::FETCH_ASSOC));}
    private function fields(array $b,array $allowed):void{if(array_diff(array_keys($b),$allowed))throw new CrmFailure(400,'Unexpected field');}
    private function text(mixed $v,int $max):string{if(!is_string($v)||trim($v)===''||strlen($v)>$max)throw new CrmFailure(400,'Invalid text');return trim($v);}
    public function knowledge(string $t):array{return $this->rows('SELECT id,title,body,published,created_at FROM ai_knowledge WHERE tenant_id=? ORDER BY id DESC LIMIT 100',[$t]);}
    public function create(string $t,array $b):array {
        $this->fields($b,['title','body']);$title=$this->text($b['title']??null,255);$body=$this->text($b['body']??null,2000);
        $this->q('INSERT INTO ai_knowledge(tenant_id,title,body) VALUES (?,?,?)',[$t,$title,$body]);return ['id'=>$this->db->lastInsertId(),'published'=>false];
    }
    public function publish(string $t,string $id,array $b):array {
        CrmCoreRepository::id($id);$this->fields($b,['published']);if(!is_bool($b['published']??null))throw new CrmFailure(400,'Boolean required');
        if(!$this->q('SELECT 1 FROM ai_knowledge WHERE tenant_id=? AND id=?',[$t,$id])->fetchColumn())throw new CrmFailure(404,'Knowledge not found');
        $this->q('UPDATE ai_knowledge SET published=? WHERE tenant_id=? AND id=?',[(int)$b['published'],$t,$id]);return ['id'=>$id,'published'=>$b['published']];
    }
    private function consume(string $t,string $a):void {
        $bucket=hash('sha256','ai-mock:'.$t.':'.$a);$window=gmdate('Y-m-d H:00:00');
        $this->tx(function()use($bucket,$window){
            $this->q('INSERT INTO auth_rate_limits(bucket,window_start) VALUES (?,?) ON DUPLICATE KEY UPDATE attempts=attempts',[$bucket,$window]);
            if($this->q('UPDATE auth_rate_limits SET attempts=attempts+1 WHERE bucket=? AND window_start=? AND attempts<60',[$bucket,$window])->rowCount()!==1)throw new CrmFailure(429,'Mock hourly limit reached');
        });
    }
    public function simulate(string $t,string $a,array $b):array {
        $this->fields($b,['message']);$message=$this->text($b['message']??null,2000);
        $this->consume($t,$a);
        $this->tx(fn()=>(new \App\Saas\Policy($this->db))->meter($t,'ai'));
        $docs=$this->rows('SELECT id,title,body FROM ai_knowledge WHERE tenant_id=? AND published=1 ORDER BY id DESC LIMIT 40',[$t]);
        $r=(new MockClient())->invoke($message,$docs);
        return $this->tx(function()use($t,$a,$r,$message){
            $this->q('INSERT INTO ai_mock_runs(tenant_id,account_id,intent,agent,complexity,tier,input_tokens,output_tokens,estimated_cost_usd,baseline_cost_usd,handoff_reason) VALUES (?,?,?,?,?,?,?,?,?,?,?)',[$t,$a,$r['intent'],$r['agent'],$r['complexity'],$r['tier'],$r['input_tokens'],$r['output_tokens'],$r['estimated_cost_usd'],$r['baseline_cost_usd'],$r['handoff_reason']]);
            $id=$this->db->lastInsertId();$handoff=null;
            if($r['handoff_reason']!==null){
                $brief=$r['handoff_reason']==='security_review'?'Security review requested. Original content omitted.':$message;
                $this->q('INSERT INTO ai_handoffs(tenant_id,run_id,request_text) VALUES (?,?,?)',[$t,$id,$brief]);$handoff=$this->db->lastInsertId();
            }
            // No provider usage entry: ai_usage remains reserved for actual billing.
            return [...$r,'run_id'=>$id,'handoff_id'=>$handoff];
        });
    }
    public function runs(string $t):array{return $this->rows('SELECT id,intent,agent,complexity,tier,input_tokens,output_tokens,estimated_cost_usd,baseline_cost_usd,handoff_reason,created_at FROM ai_mock_runs WHERE tenant_id=? ORDER BY id DESC LIMIT 100',[$t]);}
    public function analytics(string $t):array {
        $r=$this->rows('SELECT tier,COUNT(*) AS requests,SUM(input_tokens) AS input_tokens,SUM(output_tokens) AS output_tokens,SUM(estimated_cost_usd) AS estimated_cost_usd,SUM(baseline_cost_usd) AS baseline_cost_usd FROM ai_mock_runs WHERE tenant_id=? GROUP BY tier',[$t]);
        return ['mode'=>'mock','actual_cost_usd'=>'0.00000000','items'=>$r];
    }
    public function handoffs(string $t):array{return $this->rows('SELECT h.id,h.run_id,h.request_text,h.status,h.resolved_by,h.created_at,h.resolved_at,r.handoff_reason FROM ai_handoffs h JOIN ai_mock_runs r ON r.tenant_id=h.tenant_id AND r.id=h.run_id WHERE h.tenant_id=? ORDER BY h.id DESC LIMIT 100',[$t]);}
    public function resolve(string $t,string $a,string $id):array {
        CrmCoreRepository::id($id);
        return $this->tx(function()use($t,$a,$id){
            $status=$this->q('SELECT status FROM ai_handoffs WHERE tenant_id=? AND id=? FOR UPDATE',[$t,$id])->fetchColumn();if($status===false)throw new CrmFailure(404,'Handoff not found');
            if($status==='pending')$this->q("UPDATE ai_handoffs SET status='resolved',resolved_by=?,resolved_at=UTC_TIMESTAMP() WHERE tenant_id=? AND id=?",[$a,$t,$id]);
            return ['id'=>$id,'status'=>'resolved'];
        });
    }
}
