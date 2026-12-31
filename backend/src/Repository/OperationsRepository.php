<?php
declare(strict_types=1);
namespace App\Repository;
use PDO;
final class OperationsRepository {
 public function __construct(private PDO $db) {}
 // Caller must authorize staff role and derive tenant from verified identity.
 public function dashboard(string $tenant): array {
  if ($tenant==='') throw new \InvalidArgumentException('Missing tenant');
  $result=[];
  foreach (['leads'=>'SELECT COUNT(*) FROM leads WHERE tenant_id=?','customers'=>'SELECT COUNT(*) FROM customers WHERE tenant_id=?','open_tickets'=>"SELECT COUNT(*) FROM tickets WHERE tenant_id=? AND status='open'",'won_amount'=>"SELECT COALESCE(SUM(amount),0) FROM deals WHERE tenant_id=? AND stage='won'"] as $key=>$sql) {
   $q=$this->db->prepare($sql); $q->execute([$tenant]); $result[$key]=$q->fetchColumn();
  }
  return $result;
 }
 public function createTicket(string $tenant,string $customer,string $subject): string {
  if ($tenant==='' || $customer==='' || trim($subject)==='' || strlen($subject)>255) throw new \InvalidArgumentException('Invalid ticket');
  $q=$this->db->prepare('INSERT INTO tickets(tenant_id,customer_id,subject) VALUES (?,?,?)');
  $q->execute([$tenant,$customer,$subject]); return $this->db->lastInsertId();
 }
 public function ownTickets(string $tenant,string $customer): array {
  if ($tenant==='' || $customer==='') throw new \InvalidArgumentException('Missing identity');
  $q=$this->db->prepare('SELECT id,subject,status FROM tickets WHERE tenant_id=? AND customer_id=? ORDER BY id DESC LIMIT 100');
  $q->execute([$tenant,$customer]); return $q->fetchAll(PDO::FETCH_ASSOC);
 }
}
