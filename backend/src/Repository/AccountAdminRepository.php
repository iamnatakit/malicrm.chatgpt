<?php
declare(strict_types=1);
namespace App\Repository;
use PDO;
use App\Security\AuthService;
final class AccountAdminRepository {
    public function __construct(private PDO $db) {}
    public static function assignable():array {return array_values(array_diff(AuthService::PERMISSIONS,['users.manage']));}
    private function permissions(mixed $v):array {
        if(!is_array($v)||!array_is_list($v)||count($v)>count(self::assignable()))throw new CrmFailure(400,'Invalid permissions');
        foreach($v as $p)if(!is_string($p)||!in_array($p,self::assignable(),true))throw new CrmFailure(400,'Permission not assignable');
        return array_values(array_unique($v));
    }
    private function password(mixed $p):string {
        if(!is_string($p)||strlen($p)<12||strlen($p)>72||str_contains($p,"\0"))throw new CrmFailure(400,'Password must be 12–72 bytes');
        return password_hash($p,PASSWORD_DEFAULT);
    }
    private function grants(string $id):array {
        $q=$this->db->prepare('SELECT permission FROM account_permissions WHERE account_id=? ORDER BY permission');$q->execute([$id]);return $q->fetchAll(PDO::FETCH_COLUMN);
    }
    private function platformAdmin(string $id):bool {$q=$this->db->prepare('SELECT 1 FROM platform_admins WHERE account_id=?');$q->execute([$id]);return (bool)$q->fetchColumn();}
    private function publicRow(array $r):array {
        $r['id']=(string)$r['id'];$r['customer_id']=isset($r['customer_id'])?(string)$r['customer_id']:null;
        $r['enabled']=(bool)$r['enabled'];$r['permissions']=$this->grants($r['id']);$r['protected']=in_array('users.manage',$r['permissions'],true)||$this->platformAdmin($r['id']);return $r;
    }
    public function list(string $tenant,string $after):array {
        CrmCoreRepository::id($after,true);
        $q=$this->db->prepare('SELECT id,email,role,customer_id,enabled FROM accounts WHERE tenant_id=? AND id>? ORDER BY id LIMIT 101');$q->execute([$tenant,$after]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);$more=count($rows)>100;if($more)array_pop($rows);
        return ['items'=>array_map(fn($r)=>$this->publicRow($r),$rows),'next_cursor'=>$more?(string)end($rows)['id']:null,'assignable_permissions'=>self::assignable()];
    }
    private function lockActor(string $tenant,string $actor):void {
        $q=$this->db->prepare("SELECT a.id FROM accounts a JOIN account_permissions p ON p.account_id=a.id AND p.permission='users.manage' WHERE a.tenant_id=? AND a.id=? AND a.enabled=1 AND a.role='staff' FOR UPDATE");
        $q->execute([$tenant,$actor]);if(!$q->fetchColumn())throw new CrmFailure(403,'Forbidden');
    }
    private function lockTarget(string $tenant,string $actor,string $id):array {
        CrmCoreRepository::id($id);
        $q=$this->db->prepare('SELECT id,email,role,customer_id,enabled FROM accounts WHERE tenant_id=? AND id=? FOR UPDATE');
        $q->execute([$tenant,$id]);$r=$q->fetch(PDO::FETCH_ASSOC);if(!$r)throw new CrmFailure(404,'Account not found');
        if($id===$actor||in_array('users.manage',$this->grants($id),true)||$this->platformAdmin($id))throw new CrmFailure(403,'Administrator accounts are managed by trusted CLI only');
        return $r;
    }
    private function setGrants(string $id,array $permissions):void {
        $q=$this->db->prepare('DELETE FROM account_permissions WHERE account_id=?');$q->execute([$id]);
        $q=$this->db->prepare('INSERT INTO account_permissions(account_id,permission) VALUES (?,?)');foreach($permissions as $p)$q->execute([$id,$p]);
    }
    private function audit(string $tenant,string $actor,string $target,string $action):void {
        $q=$this->db->prepare('INSERT INTO account_admin_audit(tenant_id,actor_id,target_id,action) VALUES (?,?,?,?)');$q->execute([$tenant,$actor,$target,$action]);
    }
    private function revoke(string $id):void {$q=$this->db->prepare('DELETE FROM access_tokens WHERE account_id=?');$q->execute([$id]);}
    public function create(string $tenant,string $actor,array $b):array {
        if(array_diff(array_keys($b),['email','role','password','customer_id','permissions'])||!is_string($b['email']??null)||strlen($b['email'])>255||!filter_var($b['email'],FILTER_VALIDATE_EMAIL)||!in_array($b['role']??null,['staff','customer'],true))throw new CrmFailure(400,'Invalid account');
        $password=$this->password($b['password']??null);$permissions=$this->permissions($b['permissions']??[]);$role=$b['role'];$customer=null;
        if($role==='staff'&&isset($b['customer_id']))throw new CrmFailure(400,'Staff cannot link customer');
        if($role==='customer'){if($permissions)throw new CrmFailure(400,'Customer cannot receive staff permissions');$customer=CrmCoreRepository::id($b['customer_id']??null);}
        $this->db->beginTransaction();
        try {
            (new \App\Saas\Policy($this->db))->capacity($tenant,'user');
            $this->lockActor($tenant,$actor);
            if($customer!==null){
                $q=$this->db->prepare('SELECT email FROM customers WHERE tenant_id=? AND id=? FOR UPDATE');$q->execute([$tenant,$customer]);$email=$q->fetchColumn();
                if($email===false)throw new CrmFailure(404,'Customer not found');
                if(strcasecmp($email,$b['email'])!==0)throw new CrmFailure(400,'Customer email must match customer record');
            }
            $q=$this->db->prepare('INSERT INTO accounts(tenant_id,email,role,customer_id,password_hash) VALUES (?,?,?,?,?)');$q->execute([$tenant,$b['email'],$role,$customer,$password]);$id=$this->db->lastInsertId();
            $this->setGrants($id,$permissions);$this->audit($tenant,$actor,$id,'created');$this->db->commit();return ['id'=>$id];
        }catch(\PDOException $e){$this->db->rollBack();if((int)($e->errorInfo[1]??0)===1062)throw new CrmFailure(409,'Account already exists');throw $e;}
        catch(\Throwable $e){$this->db->rollBack();throw $e;}
    }
    public function update(string $tenant,string $actor,string $id,array $b):array {
        if(count($b)!==1||array_diff(array_keys($b),['enabled','permissions','password']))throw new CrmFailure(400,'Exactly one supported change required');
        $this->db->beginTransaction();
        try {
            $this->lockActor($tenant,$actor);$r=$this->lockTarget($tenant,$actor,$id);
            if(array_key_exists('enabled',$b)){
                if(!is_bool($b['enabled']))throw new CrmFailure(400,'enabled must be boolean');
                $q=$this->db->prepare('UPDATE accounts SET enabled=? WHERE tenant_id=? AND id=?');$q->execute([$b['enabled']?1:0,$tenant,$id]);$action=$b['enabled']?'enabled':'disabled';
            }elseif(array_key_exists('permissions',$b)){
                if($r['role']!=='staff')throw new CrmFailure(400,'Customer permissions cannot be changed');
                $this->setGrants($id,$this->permissions($b['permissions']));$action='permissions_changed';
            }else{
                $q=$this->db->prepare('UPDATE accounts SET password_hash=? WHERE tenant_id=? AND id=?');$q->execute([$this->password($b['password']),$tenant,$id]);$action='password_reset';
            }
            $this->revoke($id);$this->audit($tenant,$actor,$id,$action);$this->db->commit();return ['id'=>$id,'action'=>$action,'sessions_revoked'=>true];
        }catch(\Throwable $e){$this->db->rollBack();throw $e;}
    }
    public function auditList(string $tenant,string $after):array {
        CrmCoreRepository::id($after,true);
        $q=$this->db->prepare('SELECT id,actor_id,target_id,action,created_at FROM account_admin_audit WHERE tenant_id=? AND id>? ORDER BY id LIMIT 101');$q->execute([$tenant,$after]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);$more=count($rows)>100;if($more)array_pop($rows);
        foreach($rows as &$r)foreach(['id','actor_id','target_id'] as $k)$r[$k]=(string)$r[$k];unset($r);
        return ['items'=>$rows,'next_cursor'=>$more?end($rows)['id']:null];
    }
}
