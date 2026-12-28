<?php
declare(strict_types=1);
namespace App\Repository;
use PDO;
final class TicketReplyRepository {
 public function __construct(private PDO $db) {}
 public function replyOwn(string $tenant,string $customer,string $ticket,string $body): bool {
  if ($tenant==='' || $customer==='' || trim($body)==='' || strlen($body)>16000) throw new \InvalidArgumentException('Invalid reply');
  $q=$this->db->prepare("INSERT INTO ticket_replies(tenant_id,ticket_id,body) SELECT tenant_id,id,? FROM tickets WHERE tenant_id=? AND customer_id=? AND id=? AND status='open'");
  $q->execute([$body,$tenant,$customer,$ticket]); return $q->rowCount()===1;
 }
}
