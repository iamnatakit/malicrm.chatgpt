<?php
declare(strict_types=1);
namespace App\Repository;
use App\Saas\Policy;
use PDO;
final class SaasRepository {
    public function __construct(private PDO $db){}
    private function q(string $sql,array $args=[]):\PDOStatement{$q=$this->db->prepare($sql);$q->execute($args);return $q;}
    private function tx(callable $f):mixed{$this->db->beginTransaction();try{$r=$f();$this->db->commit();return $r;}catch(\Throwable $e){$this->db->rollBack();throw $e;}}
    private function rows(string $sql,array $args=[]):array{return array_map(function($r){foreach(['id','tenant_id','plan_id','account_id','resource_id'] as $k)if(isset($r[$k]))$r[$k]=(string)$r[$k];return $r;},$this->q($sql,$args)->fetchAll(PDO::FETCH_ASSOC));}
    private function fields(array $b,array $allowed):void{if(array_diff(array_keys($b),$allowed))throw new CrmFailure(400,'Unexpected field');}
    private function text(mixed $v,int $max):string{if(!is_string($v)||trim($v)===''||strlen($v)>$max)throw new CrmFailure(400,'Invalid text');return trim($v);}
    public function isAdmin(string $a):bool{return (bool)$this->q("SELECT 1 FROM platform_admins p JOIN accounts a ON a.id=p.account_id WHERE a.id=? AND a.role='staff' AND a.enabled=1",[$a])->fetchColumn();}
    private function lockAdmin(string $a):void{if(!$this->q("SELECT a.id FROM platform_admins p JOIN accounts a ON a.id=p.account_id WHERE a.id=? AND a.role='staff' AND a.enabled=1 FOR UPDATE",[$a])->fetchColumn())throw new CrmFailure(403,'Platform access denied');}
    private function audit(string $a,?string $t,string $kind,string $id,string $action):void{$this->q('INSERT INTO saas_audit(account_id,tenant_id,resource,resource_id,action) VALUES (?,?,?,?,?)',[$a,$t,$kind,$id,$action]);}
    public function plans():array{return $this->rows('SELECT * FROM saas_plans ORDER BY id DESC LIMIT 100');}
    public function createPlan(string $a,array $b):array{
        $keys=['code','name','monthly_price','user_limit','customer_limit','email_limit','ai_limit','marketing','inbox','commerce','ai'];$this->fields($b,$keys);
        if(!is_string($b['code']??null)||!preg_match('/^[a-z0-9_-]{1,64}$/D',$b['code'])||!is_string($b['monthly_price']??null)||!preg_match('/^(0|[1-9][0-9]{0,9})(\.[0-9]{1,2})?$/D',$b['monthly_price']))throw new CrmFailure(400,'Invalid code or price');
        $name=$this->text($b['name']??null,255);
        foreach(['user_limit','customer_limit','email_limit','ai_limit'] as $k)if(!is_int($b[$k]??null)||$b[$k]<($k==='user_limit'?1:0)||$b[$k]>10000000)throw new CrmFailure(400,'Invalid quota');
        foreach(['marketing','inbox','commerce','ai'] as $k)if(!is_bool($b[$k]??null))throw new CrmFailure(400,'Invalid feature flag');
        return $this->tx(function()use($a,$b,$name){
            $this->lockAdmin($a);
            try{$this->q('INSERT INTO saas_plans(code,name,monthly_price,user_limit,customer_limit,email_limit,ai_limit,marketing,inbox,commerce,ai) VALUES (?,?,?,?,?,?,?,?,?,?,?)',[$b['code'],$name,$b['monthly_price'],$b['user_limit'],$b['customer_limit'],$b['email_limit'],$b['ai_limit'],(int)$b['marketing'],(int)$b['inbox'],(int)$b['commerce'],(int)$b['ai']]);}
            catch(\PDOException $e){if((int)($e->errorInfo[1]??0)===1062)throw new CrmFailure(409,'Plan code exists');throw $e;}
            $id=$this->db->lastInsertId();$this->audit($a,null,'plan',$id,'created');return ['id'=>$id];
        });
    }
    public function tenants():array{return $this->rows('SELECT t.id,t.name,s.plan_id,s.status,p.code AS plan_code FROM tenants t LEFT JOIN saas_subscriptions s ON s.tenant_id=t.id LEFT JOIN saas_plans p ON p.id=s.plan_id ORDER BY t.id DESC LIMIT 100');}
    public function createTenant(string $a,array $b):array{
        $this->fields($b,['name','owner_email','owner_password','plan_id']);$name=$this->text($b['name']??null,255);$email=$b['owner_email']??null;$password=$b['owner_password']??null;$plan=CrmCoreRepository::id($b['plan_id']??null);
        if(!is_string($email)||strlen($email)>255||!filter_var($email,FILTER_VALIDATE_EMAIL)||!is_string($password)||strlen($password)<12||strlen($password)>72||str_contains($password,"\0"))throw new CrmFailure(400,'Invalid owner credentials');
        $hash=password_hash($password,PASSWORD_DEFAULT);
        return $this->tx(function()use($a,$name,$email,$hash,$plan){
            $this->lockAdmin($a);if(!$this->q('SELECT 1 FROM saas_plans WHERE id=?',[$plan])->fetchColumn())throw new CrmFailure(404,'Plan not found');
            $this->q('INSERT INTO tenants(name) VALUES (?)',[$name]);$t=$this->db->lastInsertId();
            $this->q("INSERT INTO accounts(tenant_id,email,password_hash,role) VALUES (?,?,?,'staff')",[$t,$email,$hash]);$owner=$this->db->lastInsertId();
            foreach(['users.manage','billing.read','crm.read','crm.write'] as $p)$this->q('INSERT INTO account_permissions VALUES (?,?)',[$owner,$p]);
            $this->q('INSERT INTO saas_subscriptions(tenant_id,plan_id) VALUES (?,?)',[$t,$plan]);$this->audit($a,$t,'tenant',$t,'created');return ['id'=>$t,'owner_id'=>$owner];
        });
    }
    public function subscribe(string $a,string $t,array $b):array{
        CrmCoreRepository::id($t);$this->fields($b,['plan_id','status']);$plan=CrmCoreRepository::id($b['plan_id']??null);$status=$b['status']??null;if(!in_array($status,['active','suspended'],true))throw new CrmFailure(400,'Invalid status');
        return $this->tx(function()use($a,$t,$plan,$status){
            $this->lockAdmin($a);$policy=new Policy($this->db);$policy->lock($t);
            if(!$this->q('SELECT 1 FROM saas_plans WHERE id=?',[$plan])->fetchColumn())throw new CrmFailure(404,'Plan not found');
            $this->q('INSERT INTO saas_subscriptions(tenant_id,plan_id,status) VALUES (?,?,?) ON DUPLICATE KEY UPDATE plan_id=?,status=?',[$t,$plan,$status,$plan,$status]);$this->audit($a,$t,'subscription',$t,$status);return ['tenant_id'=>$t,'status'=>$status];
        });
    }
    public function overview(string $t):array{
        $p=new Policy($this->db);return ['subscription'=>$p->plan($t),'usage'=>$p->usage($t),'invoices'=>$this->invoices($t),'mode'=>'sandbox'];
    }
    public function invoices(?string $t=null):array{return $this->rows('SELECT id,tenant_id,plan_id,period_start,amount,currency,status,created_at,paid_at FROM saas_invoices'.($t===null?'':' WHERE tenant_id=?').' ORDER BY id DESC LIMIT 100',$t===null?[]:[$t]);}
    public function invoice(string $a,string $t):array{
        CrmCoreRepository::id($t);
        return $this->tx(function()use($a,$t){
            $this->lockAdmin($a);$p=new Policy($this->db);$p->lock($t);$plan=$p->plan($t,true);
            $period=gmdate('Y-m-01');$old=$this->q('SELECT id FROM saas_invoices WHERE tenant_id=? AND period_start=?',[$t,$period])->fetchColumn();if($old)return ['id'=>(string)$old,'existing'=>true];
            if(!$plan||$plan['status']!=='active')throw new CrmFailure(409,'Active subscription required');
            $this->q('INSERT INTO saas_invoices(tenant_id,plan_id,period_start,amount) VALUES (?,?,?,?)',[$t,$plan['id'],$period,$plan['monthly_price']]);$id=$this->db->lastInsertId();$this->audit($a,$t,'invoice',$id,'issued');return ['id'=>$id,'existing'=>false];
        });
    }
    public function payment(string $a,string $t,string $id,array $b):array{
        CrmCoreRepository::id($t);CrmCoreRepository::id($id);$this->fields($b,['reference']);$ref=$b['reference']??null;
        if(!is_string($ref)||!preg_match('/^[A-Za-z0-9._:-]{1,100}$/D',$ref))throw new CrmFailure(400,'Invalid sandbox reference');
        return $this->tx(function()use($a,$t,$id,$ref){
            $this->lockAdmin($a);(new Policy($this->db))->lock($t);
            $invoice=$this->q('SELECT amount,status FROM saas_invoices WHERE tenant_id=? AND id=? FOR UPDATE',[$t,$id])->fetch(PDO::FETCH_ASSOC);if(!$invoice)throw new CrmFailure(404,'Invoice not found');
            $old=$this->q('SELECT reference FROM saas_payment_simulations WHERE tenant_id=? AND invoice_id=?',[$t,$id])->fetchColumn();
            if($old!==false){if($old!==$ref)throw new CrmFailure(409,'Invoice already simulated');return ['id'=>$id,'existing'=>true,'mode'=>'sandbox'];}
            if($invoice['status']!=='open'||$this->q('SELECT 1 FROM saas_payment_simulations WHERE tenant_id=? AND reference=?',[$t,$ref])->fetchColumn())throw new CrmFailure(409,'Invoice or reference unavailable');
            $this->q('INSERT INTO saas_payment_simulations(tenant_id,invoice_id,reference,amount) VALUES (?,?,?,?)',[$t,$id,$ref,$invoice['amount']]);$this->q("UPDATE saas_invoices SET status='paid_simulated',paid_at=UTC_TIMESTAMP() WHERE tenant_id=? AND id=?",[$t,$id]);$this->audit($a,$t,'invoice',$id,'paid_simulated');return ['id'=>$id,'existing'=>false,'mode'=>'sandbox'];
        });
    }
    public function dashboard():array{
        $r=$this->q("SELECT COUNT(*) AS active_subscriptions,COALESCE(SUM(p.monthly_price),0) AS simulated_mrr,COALESCE(SUM(p.monthly_price)*12,0) AS simulated_arr FROM saas_subscriptions s JOIN saas_plans p ON p.id=s.plan_id WHERE s.status='active'")->fetch(PDO::FETCH_ASSOC);
        $r['mode']='sandbox';$r['tenants']=(int)$this->q('SELECT COUNT(*) FROM tenants')->fetchColumn();$r['invoices']=$this->rows('SELECT status,COUNT(*) AS total,COALESCE(SUM(amount),0) AS amount FROM saas_invoices GROUP BY status');return $r;
    }
}
