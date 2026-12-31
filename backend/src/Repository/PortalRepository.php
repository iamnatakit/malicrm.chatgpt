<?php
declare(strict_types=1);
namespace App\Repository;
use PDO;
final class PortalRepository {
    private const VIEW=['deals'=>['deals','id,title,amount,stage'],'tasks'=>['customer_tasks','id,title,due_at,completed'],'tickets'=>['tickets','id,subject,status']];
    public function __construct(private PDO $db) {}
    private function rows(array $items):array {foreach($items as &$r)$r['id']=(string)$r['id'];unset($r);return $items;}
    public function overview(string $tenant,string $customer):array {
        $q=$this->db->prepare('SELECT c.id,c.email,p.full_name FROM customers c LEFT JOIN customer_profiles p ON p.tenant_id=c.tenant_id AND p.customer_id=c.id WHERE c.tenant_id=? AND c.id=?');
        $q->execute([$tenant,$customer]);$profile=$q->fetch(PDO::FETCH_ASSOC);if(!$profile)throw new CrmFailure(404,'Customer not found');$profile['id']=(string)$profile['id'];
        $counts=[];foreach(self::VIEW as $kind=>[$table,$fields]){$q=$this->db->prepare('SELECT COUNT(*) FROM '.$table.' WHERE tenant_id=? AND customer_id=? AND portal_visible=1');$q->execute([$tenant,$customer]);$counts[$kind]=(int)$q->fetchColumn();}
        return ['profile'=>$profile,'counts'=>$counts];
    }
    public function list(string $tenant,string $customer,string $kind,string $after):array {
        CrmCoreRepository::id($after,true);[$table,$fields]=self::VIEW[$kind]??throw new CrmFailure(404,'Unknown resource');
        $q=$this->db->prepare('SELECT '.$fields.' FROM '.$table.' WHERE tenant_id=? AND customer_id=? AND portal_visible=1 AND id>? ORDER BY id LIMIT 101');
        $q->execute([$tenant,$customer,$after]);$items=$q->fetchAll(PDO::FETCH_ASSOC);$more=count($items)>100;if($more)array_pop($items);$items=$this->rows($items);
        return ['items'=>$items,'next_cursor'=>$more?end($items)['id']:null];
    }
    private function message(mixed $v,int $max):string {
        if(!is_string($v)||trim($v)===''||strlen($v)>$max)throw new CrmFailure(400,'Invalid message');return trim($v);
    }
    public function createTicket(string $tenant,string $customer,string $actor,array $b):array {
        if(array_diff(array_keys($b),['subject','body']))throw new CrmFailure(400,'Unsupported field');
        $subject=$this->message($b['subject']??null,255);$body=$this->message($b['body']??null,16000);
        $this->db->beginTransaction();
        try{
            $q=$this->db->prepare("INSERT INTO tickets(tenant_id,customer_id,subject,portal_visible) VALUES (?,?,?,1)");$q->execute([$tenant,$customer,$subject]);$id=$this->db->lastInsertId();
            $q=$this->db->prepare("INSERT INTO ticket_replies(tenant_id,ticket_id,body,author_role) VALUES (?,?,?,'customer')");$q->execute([$tenant,$id,$body]);
            $q=$this->db->prepare("INSERT INTO crm_activity(tenant_id,customer_id,account_id,resource,resource_id,action) VALUES (?,?,?,'tickets',?,'created')");$q->execute([$tenant,$customer,$actor,$id]);
            $this->db->commit();return ['id'=>$id,'status'=>'open'];
        }catch(\Throwable $e){$this->db->rollBack();throw $e;}
    }
    private function ticket(string $tenant,?string $customer,string $id,bool $lock=false):array {
        CrmCoreRepository::id($id);
        $sql='SELECT id,subject,status,portal_visible FROM tickets WHERE tenant_id=? AND id=? AND portal_visible=1';$params=[$tenant,$id];
        if($customer!==null){$sql.=' AND customer_id=?';$params[]=$customer;}if($lock)$sql.=' FOR UPDATE';
        $q=$this->db->prepare($sql);$q->execute($params);$row=$q->fetch(PDO::FETCH_ASSOC);if(!$row)throw new CrmFailure(404,'Ticket not found');return $this->rows([$row])[0];
    }
    public function replies(string $tenant,?string $customer,string $id,string $after):array {
        $ticket=$this->ticket($tenant,$customer,$id);CrmCoreRepository::id($after,true);
        // Join again to avoid disclosing a ticket unpublished between the two reads.
        $sql="SELECT r.id,r.body,r.author_role,r.created_at FROM ticket_replies r JOIN tickets t ON t.tenant_id=r.tenant_id AND t.id=r.ticket_id WHERE t.tenant_id=? AND t.id=? AND t.portal_visible=1 AND r.author_role IN ('customer','staff') AND r.id>?";$params=[$tenant,$id,$after];
        if($customer!==null){$sql.=' AND t.customer_id=?';$params[]=$customer;}
        $q=$this->db->prepare($sql.' ORDER BY r.id LIMIT 101');$q->execute($params);$rows=$q->fetchAll(PDO::FETCH_ASSOC);$more=count($rows)>100;if($more)array_pop($rows);$rows=$this->rows($rows);
        return ['ticket'=>$ticket,'items'=>$rows,'next_cursor'=>$more?end($rows)['id']:null];
    }
    public function reply(string $tenant,?string $customer,string $id,array $b):array {
        if(array_diff(array_keys($b),['body']))throw new CrmFailure(400,'Unsupported field');
        $message=$this->message($b['body']??null,16000);
        $this->db->beginTransaction();
        try{
            $ticket=$this->ticket($tenant,$customer,$id,true);
            if($ticket['status']!=='open')throw new CrmFailure(409,'Ticket is closed');
            $q=$this->db->prepare('INSERT INTO ticket_replies(tenant_id,ticket_id,body,author_role) VALUES (?,?,?,?)');$q->execute([$tenant,$id,$message,$customer===null?'staff':'customer']);$reply=$this->db->lastInsertId();$this->db->commit();return ['id'=>$reply];
        }catch(\Throwable $e){$this->db->rollBack();throw $e;}
    }
}
