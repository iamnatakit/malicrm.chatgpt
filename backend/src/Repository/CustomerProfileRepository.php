<?php
declare(strict_types=1);
namespace App\Repository;
use PDO;
final class CustomerProfileRepository {
    public function __construct(private PDO $db) {}
    // Both identifiers must originate from authenticated server-side context.
    public function findOwn(string $tenant, string $customer): ?array {
        if ($tenant === '' || $customer === '') { throw new \InvalidArgumentException('Missing identity'); }
        $q=$this->db->prepare('SELECT customer_id, full_name FROM customer_profiles WHERE tenant_id=:tenant AND customer_id=:customer');
        $q->execute(['tenant'=>$tenant,'customer'=>$customer]);
        $row=$q->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }
    public function renameOwn(string $tenant,string $customer,string $name): void {
        if ($tenant === '' || $customer === '' || trim($name)==='' || strlen($name)>255) { throw new \InvalidArgumentException('Invalid profile'); }
        $q=$this->db->prepare('UPDATE customer_profiles SET full_name=:name WHERE tenant_id=:tenant AND customer_id=:customer');
        $q->execute(['tenant'=>$tenant,'customer'=>$customer,'name'=>$name]);
    }
}
