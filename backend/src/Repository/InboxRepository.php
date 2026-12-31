<?php
declare(strict_types=1);
namespace App\Repository;
use PDO;
final class InboxRepository {
 public function __construct(private PDO $db) {}
 public function openWeb(string $tenant,string $customer): string {
  if ($tenant==='' || $customer==='') throw new \InvalidArgumentException('Missing identity');
  $q=$this->db->prepare("INSERT INTO conversations(tenant_id,customer_id,channel) VALUES (?,?,'web')"); $q->execute([$tenant,$customer]); return $this->db->lastInsertId();
 }
 public function appendOwn(string $tenant,string $customer,string $conversation,string $body): bool {
  if ($tenant==='' || $customer==='' || trim($body)==='' || strlen($body)>16000) throw new \InvalidArgumentException('Invalid input');
  $q=$this->db->prepare("INSERT INTO inbox_messages(tenant_id,conversation_id,direction,body) SELECT tenant_id,id,'in',? FROM conversations WHERE tenant_id=? AND customer_id=? AND id=? AND channel='web'"); $q->execute([$body,$tenant,$customer,$conversation]); return $q->rowCount()===1;
 }
 public function ownMessages(string $tenant,string $customer,string $conversation): array {
  if ($tenant==='' || $customer==='') throw new \InvalidArgumentException('Missing identity');
  $q=$this->db->prepare('SELECT m.id,m.direction,m.body,m.created_at FROM inbox_messages m JOIN conversations c ON c.tenant_id=m.tenant_id AND c.id=m.conversation_id WHERE c.tenant_id=? AND c.customer_id=? AND c.id=? ORDER BY m.id LIMIT 100'); $q->execute([$tenant,$customer,$conversation]); return $q->fetchAll(PDO::FETCH_ASSOC);
 }
}
