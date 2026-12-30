<?php
declare(strict_types=1);
namespace App\Saas;
use App\Repository\CrmFailure;
use PDO;
final class Policy {
    public function __construct(private PDO $db){}
    private function q(string $sql,array $args=[]):\PDOStatement{$q=$this->db->prepare($sql);$q->execute($args);return $q;}
    public function lock(string $t):void {
        if(!$this->db->inTransaction())throw new \LogicException('Tenant lock requires transaction');
        if(!$this->q('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$t])->fetchColumn())throw new CrmFailure(404,'Tenant not found');
    }
    public function plan(string $t,bool $lock=false):?array {
        $r=$this->q('SELECT s.status,p.* FROM saas_subscriptions s JOIN saas_plans p ON p.id=s.plan_id WHERE s.tenant_id=?'.($lock?' FOR UPDATE':''),[$t])->fetch(PDO::FETCH_ASSOC);return $r?:null;
    }
    public function allowed(string $t,string $feature='core'):bool {
        $p=$this->plan($t);return !$p||($p['status']==='active'&&($feature==='core'||(bool)($p[$feature]??false)));
    }
    public function permission(string $t,string $permission):bool {
        if(in_array($permission,['billing.read','privacy.manage','ops.read'],true))return true;
        $feature=match($permission){'marketing.manage','workflow.read','workflow.manage','mail.read'=>'marketing','inbox.manage'=>'inbox','commerce.manage'=>'commerce','ai.use','ai.manage'=>'ai',default=>'core'};
        return $this->allowed($t,$feature);
    }
    public function requireFeature(string $t,string $feature):void {if(!$this->allowed($t,$feature))throw new CrmFailure(403,'Subscription feature unavailable');}
    public function capacity(string $t,string $resource):void {
        // Caller must lock tenant before reading/writing account or customer rows.
        $table=match($resource){'user'=>'accounts','customer'=>'customers',default=>throw new \LogicException('Invalid quota')};
        $this->lock($t);$p=$this->plan($t,true);
        if(!$p)return;
        if($p['status']!=='active')throw new CrmFailure(403,'Subscription suspended');
        if((int)$this->q("SELECT COUNT(*) FROM $table WHERE tenant_id=?",[$t])->fetchColumn()>=(int)$p[$resource.'_limit'])throw new CrmFailure(429,'Subscription capacity reached');
    }
    // Must be in caller transaction; rolls back with failed simulated work.
    public function meter(string $t,string $resource):void {
        if(!in_array($resource,['email','ai'],true))throw new \LogicException('Invalid meter');
        $this->lock($t);$p=$this->plan($t,true);$feature=$resource==='email'?'marketing':'ai';
        if($p&&($p['status']!=='active'||!(bool)$p[$feature]))throw new CrmFailure(403,'Subscription feature unavailable');
        $month=gmdate('Y-m-01');
        $this->q('INSERT INTO saas_meter(tenant_id,period_start,resource) VALUES (?,?,?) ON DUPLICATE KEY UPDATE used=used',[$t,$month,$resource]);
        $q=$this->q('UPDATE saas_meter SET used=used+1 WHERE tenant_id=? AND period_start=? AND resource=? AND used<?',[$t,$month,$resource,$p?(int)$p[$resource.'_limit']:4294967295]);
        if(!$q->rowCount())throw new CrmFailure(429,'Monthly quota reached');
    }
    public function usage(string $t):array {
        $r=['users'=>(int)$this->q('SELECT COUNT(*) FROM accounts WHERE tenant_id=?',[$t])->fetchColumn(),'customers'=>(int)$this->q('SELECT COUNT(*) FROM customers WHERE tenant_id=?',[$t])->fetchColumn(),'email'=>0,'ai'=>0,'period_start'=>gmdate('Y-m-01')];
        foreach($this->q('SELECT resource,used FROM saas_meter WHERE tenant_id=? AND period_start=?',[$t,$r['period_start']])->fetchAll(PDO::FETCH_ASSOC) as $m)$r[$m['resource']]=(int)$m['used'];return $r;
    }
}
