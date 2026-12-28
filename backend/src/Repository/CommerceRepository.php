<?php
declare(strict_types=1);
namespace App\Repository;
use PDO;
final class CommerceRepository {
 public function __construct(private PDO $db) {}
 // Only call with authenticated tenant/customer identifiers.
 public function catalog(string $tenant): array {
  if ($tenant==='') throw new \InvalidArgumentException('Missing tenant');
  $q=$this->db->prepare('SELECT id,sku,name,price FROM products WHERE tenant_id=? AND active=1 ORDER BY id LIMIT 100'); $q->execute([$tenant]); return $q->fetchAll(PDO::FETCH_ASSOC);
 }
 public function order(string $tenant,string $customer,string $product,int $quantity): string {
  if ($tenant==='' || $customer==='' || $product==='' || $quantity<1 || $quantity>10000) throw new \InvalidArgumentException('Invalid order');
  $this->db->beginTransaction();
  try {
   $q=$this->db->prepare('SELECT price FROM products WHERE tenant_id=? AND id=? AND active=1 FOR UPDATE'); $q->execute([$tenant,$product]); $price=$q->fetchColumn();
   if ($price===false) throw new \InvalidArgumentException('Product unavailable');
   $q=$this->db->prepare('INSERT INTO sales_orders(tenant_id,customer_id,total) VALUES (?,?,CAST(? AS DECIMAL(15,2))*?)'); $q->execute([$tenant,$customer,$price,$quantity]); $id=$this->db->lastInsertId();
   $q=$this->db->prepare('INSERT INTO order_items(tenant_id,order_id,product_id,quantity,unit_price) VALUES (?,?,?,?,?)'); $q->execute([$tenant,$id,$product,$quantity,$price]);
   $this->db->commit(); return $id;
  } catch (\Throwable $e) { $this->db->rollBack(); throw $e; }
 }
 public function ownOrders(string $tenant,string $customer): array {
  if ($tenant==='' || $customer==='') throw new \InvalidArgumentException('Missing identity');
  $q=$this->db->prepare('SELECT id,total,status FROM sales_orders WHERE tenant_id=? AND customer_id=? ORDER BY id DESC LIMIT 100'); $q->execute([$tenant,$customer]); return $q->fetchAll(PDO::FETCH_ASSOC);
 }
}
