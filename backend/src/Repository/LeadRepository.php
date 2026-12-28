<?php
declare(strict_types=1);
namespace App\Repository;
use PDO;
final class LeadRepository {
    public function __construct(private PDO $db) {}
    // Internal staff authorization must precede every call.
    public function create(string $tenant,string $name,?string $email): string {
        if ($tenant==='' || trim($name)==='' || strlen($name)>255 || ($email!==null && (strlen($email)>255 || !filter_var($email,FILTER_VALIDATE_EMAIL)))) { throw new \InvalidArgumentException('Invalid lead'); }
        $q=$this->db->prepare('INSERT INTO leads (tenant_id,name,email) VALUES (:tenant,:name,:email)');
        $q->execute(['tenant'=>$tenant,'name'=>$name,'email'=>$email]);
        return $this->db->lastInsertId();
    }
    public function list(string $tenant): array {
        if ($tenant==='') { throw new \InvalidArgumentException('Missing tenant'); }
        $q=$this->db->prepare('SELECT id,name,email,status,created_at FROM leads WHERE tenant_id=:tenant ORDER BY id DESC LIMIT 100');
        $q->execute(['tenant'=>$tenant]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }
}
