<?php
declare(strict_types=1);
namespace App\Repository;
use PDO;
final class SandboxRepository {
    public function __construct(private PDO $db){}
    private function q(string $sql,array $args=[]):\PDOStatement {$q=$this->db->prepare($sql);$q->execute($args);return $q;}
    private function tx(callable $f):mixed {$this->db->beginTransaction();try{$v=$f();$this->db->commit();return $v;}catch(\Throwable $e){$this->db->rollBack();throw $e;}}
    private function lockTenant(string $t):void {if(!$this->q('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$t])->fetchColumn())throw new CrmFailure(404,'Tenant not found');}
    private function ids(array $r):array {foreach(['id','customer_id','conversation_id','assigned_account_id','order_id','product_id'] as $k)if(isset($r[$k]))$r[$k]=(string)$r[$k];return $r;}
    private function rows(string $sql,array $args):array {return array_map($this->ids(...),$this->q($sql,$args)->fetchAll(PDO::FETCH_ASSOC));}
    private function fields(array $b,array $keys):void {if(array_diff(array_keys($b),$keys))throw new CrmFailure(400,'Unexpected field');}
    private function text(mixed $v,int $max):string {if(!is_string($v)||trim($v)===''||strlen($v)>$max)throw new CrmFailure(400,'Invalid text');return $v;}
    private function key(mixed $v,int $max=128):string {if(!is_string($v)||strlen($v)>$max||!preg_match('/^[A-Za-z0-9._:-]+$/D',$v))throw new CrmFailure(400,'Invalid reference');return $v;}
    private function customer(string $t,mixed $id):string {$id=CrmCoreRepository::id($id);if(!$this->q('SELECT 1 FROM customers WHERE tenant_id=? AND id=?',[$t,$id])->fetchColumn())throw new CrmFailure(404,'Customer not found');return $id;}
    private function audit(string $t,string $a,string $kind,string $id,string $action):void {$this->q('INSERT INTO sandbox_audit(tenant_id,account_id,resource,resource_id,action) VALUES (?,?,?,?,?)',[$t,$a,$kind,$id,$action]);}
    public function threads(string $t,?string $customer=null):array {
        $sql='SELECT c.id,c.customer_id,s.channel,s.external_ref,s.assigned_account_id,s.status FROM sandbox_threads s JOIN conversations c ON c.tenant_id=s.tenant_id AND c.id=s.conversation_id WHERE s.tenant_id=?';
        $args=[$t];if($customer!==null){$sql.=" AND c.customer_id=? AND s.channel='web'";$args[]=$customer;}
        return $this->rows($sql.' ORDER BY c.id DESC LIMIT 100',$args);
    }
    private function thread(string $t,string $id,?string $customer=null,bool $lock=false):array {
        CrmCoreRepository::id($id);$sql='SELECT c.id,c.customer_id,s.channel,s.assigned_account_id,s.status FROM sandbox_threads s JOIN conversations c ON c.tenant_id=s.tenant_id AND c.id=s.conversation_id WHERE s.tenant_id=? AND c.id=?';$args=[$t,$id];
        if($customer!==null){$sql.=" AND c.customer_id=? AND s.channel='web'";$args[]=$customer;}
        $r=$this->q($sql.($lock?' FOR UPDATE':''),$args)->fetch(PDO::FETCH_ASSOC);
        if(!$r)throw new CrmFailure(404,'Thread not found');return $this->ids($r);
    }
    public function open(string $t,string $actor,?string $own,array $b):array {
        $this->fields($b,$own===null?['customer_id','channel','external_ref']:[]);
        $customer=$this->customer($t,$own??($b['customer_id']??null));$channel=$own===null?($b['channel']??null):'web';
        if(!in_array($channel,['web','line','facebook'],true))throw new CrmFailure(400,'Invalid channel');
        $ref=$channel==='web'?'customer:'.$customer:$this->key($b['external_ref']??null);
        return $this->tx(function()use($t,$actor,$customer,$channel,$ref){
            $this->lockTenant($t);
            $r=$this->q('SELECT c.id,c.customer_id FROM sandbox_threads s JOIN conversations c ON c.tenant_id=s.tenant_id AND c.id=s.conversation_id WHERE s.tenant_id=? AND s.channel=? AND s.external_ref=?',[$t,$channel,$ref])->fetch(PDO::FETCH_ASSOC);
            if($r){if((string)$r['customer_id']!==$customer)throw new CrmFailure(409,'Reference already bound');return ['id'=>(string)$r['id'],'existing'=>true];}
            $this->q('INSERT INTO conversations(tenant_id,customer_id,channel) VALUES (?,?,?)',[$t,$customer,$channel]);$id=$this->db->lastInsertId();
            $this->q('INSERT INTO sandbox_threads(tenant_id,conversation_id,channel,external_ref) VALUES (?,?,?,?)',[$t,$id,$channel,$ref]);$this->audit($t,$actor,'thread',$id,'opened');return ['id'=>$id,'existing'=>false];
        });
    }
    public function messages(string $t,string $id,?string $own,string $after='0'):array {
        $this->thread($t,$id,$own);CrmCoreRepository::id($after,true);
        $rows=$this->rows('SELECT id,direction,body,created_at FROM inbox_messages WHERE tenant_id=? AND conversation_id=? AND id>? ORDER BY id LIMIT 101',[$t,$id,$after]);
        $more=count($rows)>100;if($more)array_pop($rows);return ['items'=>$rows,'next_cursor'=>$more?end($rows)['id']:null,'mode'=>'sandbox'];
    }
    public function message(string $t,string $actor,string $id,?string $own,array $b):array {
        $this->fields($b,['body']);$body=$this->text($b['body']??null,16000);
        return $this->tx(function()use($t,$actor,$id,$own,$body){
            $r=$this->thread($t,$id,$own,true);if($r['status']!=='open')throw new CrmFailure(409,'Thread closed');
            $this->q('INSERT INTO inbox_messages(tenant_id,conversation_id,direction,body) VALUES (?,?,?,?)',[$t,$id,$own===null?'out':'in',$body]);$mid=$this->db->lastInsertId();
            $this->audit($t,$actor,'thread',$id,$own===null?'sandbox_reply':'web_message');return ['id'=>$mid,'mode'=>'sandbox'];
        });
    }
    public function changeThread(string $t,string $actor,string $id,array $b):array {
        $this->fields($b,['status','assigned_account_id']);if(count($b)!==1)throw new CrmFailure(400,'One change required');
        return $this->tx(function()use($t,$actor,$id,$b){
            $this->thread($t,$id,null,true);
            if(array_key_exists('status',$b)){
                if(!in_array($b['status'],['open','closed'],true))throw new CrmFailure(400,'Invalid status');
                $this->q('UPDATE sandbox_threads SET status=? WHERE tenant_id=? AND conversation_id=?',[$b['status'],$t,$id]);$action=$b['status'];
            }else{
                $a=$b['assigned_account_id'];if($a!==null){$a=CrmCoreRepository::id($a);if(!$this->q("SELECT 1 FROM accounts a JOIN account_permissions p ON p.account_id=a.id AND p.permission='inbox.manage' WHERE a.tenant_id=? AND a.id=? AND a.role='staff' AND a.enabled=1",[$t,$a])->fetchColumn())throw new CrmFailure(404,'Agent not found');}
                $this->q('UPDATE sandbox_threads SET assigned_account_id=? WHERE tenant_id=? AND conversation_id=?',[$a,$t,$id]);$action='assigned';
            }
            $this->audit($t,$actor,'thread',$id,$action);return $this->thread($t,$id);
        });
    }
    public function ingest(string $t,string $channel,array $b):array {
        if(!in_array($channel,['line','facebook'],true))throw new CrmFailure(400,'Invalid channel');
        $this->fields($b,['event_id','external_ref','body']);$event=$this->key($b['event_id']??null);$ref=$this->key($b['external_ref']??null);$body=$this->text($b['body']??null,16000);$hash=hash('sha256',json_encode([$ref,$body],JSON_THROW_ON_ERROR));
        return $this->tx(function()use($t,$channel,$event,$ref,$body,$hash){
            $this->lockTenant($t);
            $old=$this->q('SELECT payload_hash,conversation_id FROM sandbox_webhook_receipts WHERE tenant_id=? AND channel=? AND event_id=?',[$t,$channel,$event])->fetch(PDO::FETCH_ASSOC);
            if($old){if(!hash_equals($old['payload_hash'],$hash))throw new CrmFailure(409,'Event ID conflict');return ['duplicate'=>true,'conversation_id'=>(string)$old['conversation_id']];}
            $id=$this->q('SELECT conversation_id FROM sandbox_threads WHERE tenant_id=? AND channel=? AND external_ref=?',[$t,$channel,$ref])->fetchColumn();if($id===false)throw new CrmFailure(404,'Unmapped sandbox identity');
            $id=(string)$id;$r=$this->thread($t,$id,null,true);if($r['status']!=='open')throw new CrmFailure(409,'Thread closed');
            $this->q("INSERT INTO inbox_messages(tenant_id,conversation_id,direction,body) VALUES (?,?,'in',?)",[$t,$id,$body]);
            $this->q('INSERT INTO sandbox_webhook_receipts(tenant_id,channel,event_id,payload_hash,conversation_id) VALUES (?,?,?,?,?)',[$t,$channel,$event,$hash,$id]);return ['duplicate'=>false,'conversation_id'=>$id,'mode'=>'sandbox'];
        });
    }
    public function products(string $t):array {return $this->rows('SELECT id,sku,name,price,active FROM products WHERE tenant_id=? ORDER BY id DESC LIMIT 100',[$t]);}
    private function price(mixed $v):string {if(!is_string($v)||!preg_match('/^(0|[1-9][0-9]{0,7})(\.[0-9]{1,2})?$/D',$v))throw new CrmFailure(400,'Invalid price');return $v;}
    public function product(string $t,string $a,?string $id,array $b):array {
        $this->fields($b,['sku','name','price','active']);if(!$b)throw new CrmFailure(400,'Empty product');
        $data=[];foreach($b as $k=>$v)$data[$k]=match($k){'sku'=>$this->key($v,100),'name'=>$this->text($v,255),'price'=>$this->price($v),'active'=>is_bool($v)?(int)$v:throw new CrmFailure(400,'Invalid active flag')};
        return $this->tx(function()use($t,$a,$id,$data){
            $this->lockTenant($t);
            if(isset($data['sku'])&&$this->q('SELECT 1 FROM products WHERE tenant_id=? AND sku=?'.($id===null?'':' AND id<>?'),$id===null?[$t,$data['sku']]:[$t,$data['sku'],$id])->fetchColumn())throw new CrmFailure(409,'SKU already exists');
            if($id===null){if(array_diff(['sku','name','price'],array_keys($data)))throw new CrmFailure(400,'Missing product fields');$this->q('INSERT INTO products(tenant_id,'.implode(',',array_keys($data)).') VALUES (?,'.implode(',',array_fill(0,count($data),'?')).')',[$t,...array_values($data)]);$id=$this->db->lastInsertId();$action='created';}
            else{CrmCoreRepository::id($id);if(!$this->q('SELECT 1 FROM products WHERE tenant_id=? AND id=? FOR UPDATE',[$t,$id])->fetchColumn())throw new CrmFailure(404,'Product not found');$this->q('UPDATE products SET '.implode(',',array_map(fn($k)=>$k.'=?',array_keys($data))).' WHERE tenant_id=? AND id=?',[...array_values($data),$t,$id]);$action='updated';}
            $this->audit($t,$a,'product',$id,$action);return ['id'=>$id];
        });
    }
    public function orders(string $t):array {return $this->rows('SELECT o.id,o.customer_id,o.total,o.status,s.created_at FROM sandbox_orders s JOIN sales_orders o ON o.tenant_id=s.tenant_id AND o.id=s.order_id WHERE s.tenant_id=? ORDER BY o.id DESC LIMIT 100',[$t]);}
    public function orderDetail(string $t,string $id,bool $lock=false):array {
        CrmCoreRepository::id($id);$r=$this->q('SELECT o.id,o.customer_id,o.total,o.status FROM sandbox_orders s JOIN sales_orders o ON o.tenant_id=s.tenant_id AND o.id=s.order_id WHERE s.tenant_id=? AND o.id=?'.($lock?' FOR UPDATE':''),[$t,$id])->fetch(PDO::FETCH_ASSOC);
        if(!$r)throw new CrmFailure(404,'Order not found');$r=$this->ids($r);$r['items']=$this->rows('SELECT i.product_id,p.sku,p.name,i.quantity,i.unit_price FROM order_items i JOIN products p ON p.tenant_id=i.tenant_id AND p.id=i.product_id WHERE i.tenant_id=? AND i.order_id=? ORDER BY i.product_id',[$t,$id]);return $r;
    }
    public function order(string $t,string $a,array $b):array {
        $this->fields($b,['customer_id','request_key','items']);$customer=$this->customer($t,$b['customer_id']??null);$key=$this->key($b['request_key']??null,100);$items=$b['items']??null;
        if(!is_array($items)||!array_is_list($items)||count($items)<1||count($items)>20)throw new CrmFailure(400,'Invalid items');
        $lines=[];foreach($items as $i){if(!is_array($i))throw new CrmFailure(400,'Invalid item');$this->fields($i,['product_id','quantity']);$pid=CrmCoreRepository::id($i['product_id']??null);$qty=$i['quantity']??null;if(!is_int($qty)||$qty<1||$qty>1000||isset($lines[$pid]))throw new CrmFailure(400,'Invalid quantity or duplicate item');$lines[$pid]=$qty;}ksort($lines,SORT_STRING);$hash=hash('sha256',json_encode([$customer,$lines],JSON_THROW_ON_ERROR));
        return $this->tx(function()use($t,$a,$customer,$key,$lines,$hash){
            $this->lockTenant($t);
            $old=$this->q('SELECT order_id,payload_hash FROM sandbox_orders WHERE tenant_id=? AND request_key=?',[$t,$key])->fetch(PDO::FETCH_ASSOC);
            if($old){if(!hash_equals($old['payload_hash'],$hash))throw new CrmFailure(409,'Request key conflict');return ['id'=>(string)$old['order_id'],'existing'=>true];}
            $this->q('INSERT INTO sales_orders(tenant_id,customer_id,total) VALUES (?,?,0)',[$t,$customer]);$id=$this->db->lastInsertId();
            foreach($lines as $pid=>$qty){$price=$this->q('SELECT price FROM products WHERE tenant_id=? AND id=? AND active=1 FOR UPDATE',[$t,$pid])->fetchColumn();if($price===false)throw new CrmFailure(404,'Product unavailable');$this->price((string)$price);$this->q('INSERT INTO order_items(tenant_id,order_id,product_id,quantity,unit_price) VALUES (?,?,?,?,?)',[$t,$id,$pid,$qty,$price]);}
            $this->q('UPDATE sales_orders SET total=(SELECT SUM(quantity*unit_price) FROM order_items WHERE tenant_id=? AND order_id=?) WHERE tenant_id=? AND id=?',[$t,$id,$t,$id]);
            $this->q('INSERT INTO sandbox_orders(tenant_id,order_id,request_key,payload_hash) VALUES (?,?,?,?)',[$t,$id,$key,$hash]);$this->audit($t,$a,'order',$id,'created');return ['id'=>$id,'existing'=>false];
        });
    }
    public function changeOrder(string $t,string $a,string $id,array $b):array {
        $this->fields($b,['status']);$status=$b['status']??null;if(!in_array($status,['confirmed','cancelled'],true))throw new CrmFailure(400,'Invalid status');
        return $this->tx(function()use($t,$a,$id,$status){$r=$this->orderDetail($t,$id,true);if($r['status']===$status)return $r;if($r['status']!=='draft')throw new CrmFailure(409,'Order is final');$this->q('UPDATE sales_orders SET status=? WHERE tenant_id=? AND id=?',[$status,$t,$id]);$this->audit($t,$a,'order',$id,$status);return $this->orderDetail($t,$id);});
    }
    public function analytics(string $t):array {return $this->rows('SELECT o.status,COUNT(*) AS total_orders,SUM(o.total) AS total_amount FROM sandbox_orders s JOIN sales_orders o ON o.tenant_id=s.tenant_id AND o.id=s.order_id WHERE s.tenant_id=? GROUP BY o.status',[$t]);}
}
