<?php
declare(strict_types=1);
namespace App\Security;
use PDO;
final class AuthService {
    public const PERMISSIONS=['crm.read','crm.write','marketing.manage','workflow.read','workflow.manage','mail.read','users.manage','inbox.manage','commerce.manage','ai.use','ai.manage','billing.read'];
    public function __construct(private PDO $db) {}
    public function actor(string $authorization): ?array {
        if(!preg_match('/^Bearer ([a-f0-9]{64})$/D',$authorization,$m)) return null;
        $q=$this->db->prepare('SELECT a.id,a.tenant_id,a.customer_id,a.role FROM accounts a JOIN access_tokens t ON t.account_id=a.id WHERE t.token_hash=? AND t.expires_at>UTC_TIMESTAMP() AND a.enabled=1');
        $q->execute([hash('sha256',$m[1])]);$a=$q->fetch(PDO::FETCH_ASSOC);
        if(!$a||($a['role']==='customer'&&!(new \App\Saas\Policy($this->db))->allowed((string)$a['tenant_id'])))return null;return $a;
    }
    public function permits(array $actor,string $permission): bool {
        if($actor['role']!=='staff'||!in_array($permission,self::PERMISSIONS,true)) return false;
        $q=$this->db->prepare('SELECT 1 FROM account_permissions p JOIN accounts a ON a.id=p.account_id WHERE a.id=? AND a.tenant_id=? AND a.enabled=1 AND p.permission=?');
        $q->execute([$actor['id'],$actor['tenant_id'],$permission]);return (bool)$q->fetchColumn()&&(new \App\Saas\Policy($this->db))->permission((string)$actor['tenant_id'],$permission);
    }
    private function consume(string $key,int $limit): bool {
        $secret=(string)getenv('APP_SECRET');
        if(strlen($secret)<32) throw new \RuntimeException('APP_SECRET must contain at least 32 characters');
        $bucket=hash_hmac('sha256',$key,$secret);$window=gmdate('Y-m-d H:00:00');
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare('INSERT INTO auth_rate_limits(bucket,window_start) VALUES (?,?) ON DUPLICATE KEY UPDATE attempts=attempts');$q->execute([$bucket,$window]);
            $q=$this->db->prepare('UPDATE auth_rate_limits SET attempts=attempts+1 WHERE bucket=? AND window_start=? AND attempts<?');$q->execute([$bucket,$window,$limit]);
            $ok=$q->rowCount()===1;$this->db->commit();return $ok;
        }catch(\Throwable $e){$this->db->rollBack();throw $e;}
    }
    public function login(string $tenant,string $email,string $password,string $ip): array {
        if(!preg_match('/^[1-9][0-9]{0,19}$/D',$tenant)||strlen($email)>255||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($password)>72||$password==='') return ['status'=>401];
        if(!$this->consume('ip:'.$ip,60)||!$this->consume('account:'.$tenant.':'.strtolower($email),10)) return ['status'=>429];
        $q=$this->db->prepare('SELECT id,password_hash FROM accounts WHERE tenant_id=? AND email=? AND enabled=1');
        $q->execute([$tenant,$email]);$a=$q->fetch(PDO::FETCH_ASSOC);
        // Constant-cost fallback for non-existent accounts.
        $valid=password_verify($password,$a['password_hash']??'$2y$12$N9qo8uLOickgx2ZMRZoMyeIjZAgcfl7p92ldGxad68LJZdL17lhWy');
        if(!$a||!$valid) return ['status'=>401];
        $token=bin2hex(random_bytes(32));
        // Issue only if password hash still matches (prevents concurrent reset race).
        $q=$this->db->prepare('INSERT INTO access_tokens(token_hash,account_id,expires_at) SELECT ?,id,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 1 HOUR) FROM accounts WHERE id=? AND enabled=1 AND password_hash=?');
        $q->execute([hash('sha256',$token),$a['id'],$a['password_hash']]);
        return $q->rowCount()===1?['status'=>200,'token'=>$token,'expires_in'=>3600]:['status'=>401];
    }
    public function logout(string $authorization): void {
        if(!preg_match('/^Bearer ([a-f0-9]{64})$/D',$authorization,$m)) return;
        $q=$this->db->prepare('DELETE FROM access_tokens WHERE token_hash=?');$q->execute([hash('sha256',$m[1])]);
    }
}
