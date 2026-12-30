<?php
declare(strict_types=1);
namespace App\Repository;
use PDO;
final class CrmCoreRepository {
    // Identifiers are static, never supplied by callers.
    private const SPEC=[
        'leads'=>['table'=>'leads','fields'=>['name','email','status','customer_id','created_at'],'create'=>['name','email'],'edit'=>['name','email','status']],
        'deals'=>['table'=>'deals','fields'=>['customer_id','title','amount','stage','portal_visible'],'create'=>['customer_id','title','amount','stage','portal_visible'],'edit'=>['title','amount','stage','portal_visible']],
        'tasks'=>['table'=>'customer_tasks','fields'=>['customer_id','title','due_at','completed','portal_visible'],'create'=>['customer_id','title','due_at','completed','portal_visible'],'edit'=>['title','due_at','completed','portal_visible']],
        'tickets'=>['table'=>'tickets','fields'=>['customer_id','subject','status','portal_visible'],'create'=>['customer_id','subject','status','portal_visible'],'edit'=>['subject','status','portal_visible']],
    ];
    public function __construct(private PDO $db) {}
    private function spec(string $kind):array {return self::SPEC[$kind]??throw new CrmFailure(404,'Unknown resource');}
    public static function id(mixed $v,bool $zero=false):string {
        if(!is_string($v)||!preg_match('/^(0|[1-9][0-9]{0,19})$/D',$v)||(!$zero&&$v==='0')||(strlen($v)===20&&strcmp($v,'18446744073709551615')>0))throw new CrmFailure(400,'Invalid identifier');
        return $v;
    }
    private function text(mixed $v):string {
        if(!is_string($v)||trim($v)===''||strlen($v)>255)throw new CrmFailure(400,'Invalid text');
        return trim($v);
    }
    private function validate(string $kind,array $data,bool $create):array {
        $spec=$this->spec($kind);
        if(!$data||array_diff(array_keys($data),$spec[$create?'create':'edit']))throw new CrmFailure(400,'Unsupported or empty fields');
        if($create)foreach(match($kind){'leads'=>['name'],'tickets'=>['customer_id','subject'],default=>['customer_id','title']} as $key)if(!array_key_exists($key,$data))throw new CrmFailure(400,'Missing required field');
        foreach($data as $k=>&$v){
            switch($k){
                case 'customer_id':$v=self::id($v);break;
                case 'name':case 'title':case 'subject':$v=$this->text($v);break;
                case 'email':if($v!==null&&(!is_string($v)||strlen($v)>255||!filter_var($v,FILTER_VALIDATE_EMAIL)))throw new CrmFailure(400,'Invalid email');break;
                case 'amount':if(!is_string($v)||!preg_match('/^(0|[1-9][0-9]{0,12})(\.[0-9]{1,2})?$/D',$v))throw new CrmFailure(400,'Amount must be a nonnegative decimal string');break;
                case 'stage':if(!in_array($v,['new','proposal','won','lost'],true))throw new CrmFailure(400,'Invalid stage');break;
                case 'status':if(!in_array($v,$kind==='leads'?['new','qualified','lost']:['open','closed'],true))throw new CrmFailure(400,'Invalid status');break;
                case 'portal_visible':case 'completed':if(!is_bool($v))throw new CrmFailure(400,'Expected boolean');$v=$v?1:0;break;
                case 'due_at':
                    if($v!==null){if(!is_string($v))throw new CrmFailure(400,'Invalid due date');
                    $date=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$v,new \DateTimeZone('UTC'));
                    if(!$date||$date->format('Y-m-d H:i:s')!==$v||substr($v,0,4)<'1000')throw new CrmFailure(400,'Use UTC YYYY-MM-DD HH:MM:SS');}
                    break;
            }
        }
        unset($v);return $data;
    }
    private function row(string $tenant,string $kind,string $id,bool $lock=false):array {
        $s=$this->spec($kind);$q=$this->db->prepare('SELECT id,'.implode(',',$s['fields']).' FROM '.$s['table'].' WHERE tenant_id=? AND id=?'.($lock?' FOR UPDATE':''));
        $q->execute([$tenant,$id]);$r=$q->fetch(PDO::FETCH_ASSOC);
        if(!$r)throw new CrmFailure(404,'Resource not found');
        return $this->ids($r);
    }
    private function ids(array $row):array {foreach(['id','customer_id','account_id','resource_id'] as $k)if(isset($row[$k]))$row[$k]=(string)$row[$k];return $row;}
    private function customer(string $tenant,string $id):array {
        $q=$this->db->prepare('SELECT c.id,c.email,p.full_name FROM customers c LEFT JOIN customer_profiles p ON p.tenant_id=c.tenant_id AND p.customer_id=c.id WHERE c.tenant_id=? AND c.id=?');$q->execute([$tenant,$id]);$r=$q->fetch(PDO::FETCH_ASSOC);
        if(!$r)throw new CrmFailure(404,'Customer not found');return $this->ids($r);
    }
    public function list(string $tenant,string $kind,string $after='0',?string $customer=null):array {
        $s=$this->spec($kind);self::id($after,true);
        if($customer!==null)$this->customer($tenant,self::id($customer));
        $q=$this->db->prepare('SELECT id,'.implode(',',$s['fields']).' FROM '.$s['table'].' WHERE tenant_id=? AND id>?'.($customer!==null?' AND customer_id=?':'').' ORDER BY id LIMIT 101');
        $params=[$tenant,$after];if($customer!==null)$params[]=$customer;
        $q->execute($params);$items=$q->fetchAll(PDO::FETCH_ASSOC);$more=count($items)>100;if($more)array_pop($items);
        $items=array_map(fn($r)=>$this->ids($r),$items);return ['items'=>$items,'next_cursor'=>$more?end($items)['id']:null];
    }
    public function get(string $tenant,string $kind,string $id):array {return $this->row($tenant,$kind,self::id($id));}
    private function event(string $tenant,string $actor,string $kind,string $id,?string $customer,string $action):void {
        $q=$this->db->prepare('INSERT INTO crm_activity(tenant_id,account_id,resource,resource_id,customer_id,action) VALUES (?,?,?,?,?,?)');$q->execute([$tenant,$actor,$kind,$id,$customer,$action]);
    }
    public function create(string $tenant,string $actor,string $kind,array $data):array {
        $data=$this->validate($kind,$data,true);$s=$this->spec($kind);
        $this->db->beginTransaction();
        try {
            if(isset($data['customer_id']))$this->customer($tenant,$data['customer_id']);
            $q=$this->db->prepare('INSERT INTO '.$s['table'].' (tenant_id,'.implode(',',array_keys($data)).') VALUES (?,'.implode(',',array_fill(0,count($data),'?')).')');
            $q->execute([$tenant,...array_values($data)]);$id=$this->db->lastInsertId();$r=$this->row($tenant,$kind,$id);
            $this->event($tenant,$actor,$kind,$id,$r['customer_id']??null,'created');$this->db->commit();return $r;
        }catch(\Throwable $e){$this->db->rollBack();throw $e;}
    }
    public function update(string $tenant,string $actor,string $kind,string $id,array $data):array {
        self::id($id);$data=$this->validate($kind,$data,false);$s=$this->spec($kind);
        $this->db->beginTransaction();
        try{
            $before=$this->row($tenant,$kind,$id,true);
            if($kind==='leads'&&$before['status']==='converted')throw new CrmFailure(409,'Converted lead is immutable');
            $q=$this->db->prepare('UPDATE '.$s['table'].' SET '.implode(',',array_map(fn($k)=>$k.'=?',array_keys($data))).' WHERE tenant_id=? AND id=?');$q->execute([...array_values($data),$tenant,$id]);
            $r=$this->row($tenant,$kind,$id);$this->event($tenant,$actor,$kind,$id,$r['customer_id']??null,'updated');$this->db->commit();return $r;
        }catch(\Throwable $e){$this->db->rollBack();throw $e;}
    }
    public function convert(string $tenant,string $actor,string $id):array {
        self::id($id);$this->db->beginTransaction();
        try {
            $policy=new \App\Saas\Policy($this->db);$policy->lock($tenant);
            $lead=$this->row($tenant,'leads',$id,true);
            if($lead['status']==='converted'&&$lead['customer_id']!==null){$this->db->commit();return ['lead_id'=>$id,'customer_id'=>$lead['customer_id'],'already_converted'=>true];}
            if($lead['status']!=='qualified'||!is_string($lead['email'])||!filter_var($lead['email'],FILTER_VALIDATE_EMAIL))throw new CrmFailure(409,'Qualified lead with valid email required');
            $q=$this->db->prepare('SELECT id FROM customers WHERE tenant_id=? AND email=? FOR UPDATE');$q->execute([$tenant,$lead['email']]);if(!$q->fetchColumn())$policy->capacity($tenant,'customer');
            // Existing customer identity is preserved; duplicate email in the same tenant is reused.
            $q=$this->db->prepare('INSERT INTO customers(tenant_id,email) VALUES (?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)');$q->execute([$tenant,$lead['email']]);$customer=$this->db->lastInsertId();
            $q=$this->db->prepare('INSERT INTO customer_profiles(tenant_id,customer_id,full_name) VALUES (?,?,?) ON DUPLICATE KEY UPDATE full_name=customer_profiles.full_name');$q->execute([$tenant,$customer,$lead['name']]);
            $q=$this->db->prepare("UPDATE leads SET status='converted',customer_id=? WHERE tenant_id=? AND id=?");$q->execute([$customer,$tenant,$id]);
            $this->event($tenant,$actor,'leads',$id,$customer,'converted');$this->db->commit();return ['lead_id'=>$id,'customer_id'=>$customer,'already_converted'=>false];
        }catch(\Throwable $e){$this->db->rollBack();throw $e;}
    }
    public function customer360(string $tenant,string $id):array {
        $r=['customer'=>$this->customer($tenant,self::id($id))];
        foreach(array_keys(self::SPEC) as $kind)$r[$kind]=$this->list($tenant,$kind,'0',$id);
        $q=$this->db->prepare('SELECT id,account_id,resource,resource_id,action,created_at FROM crm_activity WHERE tenant_id=? AND customer_id=? ORDER BY id DESC LIMIT 100');$q->execute([$tenant,$id]);
        $r['recent_activity']=array_map(fn($row)=>$this->ids($row),$q->fetchAll(PDO::FETCH_ASSOC));return $r;
    }
    public function dashboard(string $tenant):array {
        $r=(new OperationsRepository($this->db))->dashboard($tenant);
        $q=$this->db->prepare('SELECT stage,COUNT(*) AS total,SUM(amount) AS amount FROM deals WHERE tenant_id=? GROUP BY stage');$q->execute([$tenant]);$r['pipeline']=$q->fetchAll(PDO::FETCH_ASSOC);
        $q=$this->db->prepare('SELECT COUNT(*) FROM customer_tasks WHERE tenant_id=? AND completed=0');$q->execute([$tenant]);$r['open_tasks']=(int)$q->fetchColumn();
        return $r;
    }
}
