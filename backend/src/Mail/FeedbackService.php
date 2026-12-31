<?php
declare(strict_types=1);
namespace App\Mail;
use PDO;
final class FeedbackService {
 public function __construct(private PDO $db){}
 // Trusted mailbox/MTA adapter only. Never accept unverified public feedback.
 public function record(string $tenant,string $job,string $receipt,string $kind):bool {
  if($tenant===''||$job===''||$receipt===''||!in_array($kind,['reply','bounce'],true))throw new \InvalidArgumentException('Invalid feedback');
  $this->db->beginTransaction();
  try {
   $q=$this->db->prepare("SELECT customer_id FROM email_jobs WHERE tenant_id=? AND id=? AND state='accepted' FOR UPDATE");$q->execute([$tenant,$job]);$customer=$q->fetchColumn();
   if($customer===false){$this->db->rollBack();return false;}
   $hash=hash('sha256',$receipt);
   $q=$this->db->prepare('SELECT 1 FROM mail_feedback_receipts WHERE tenant_id=? AND receipt_hash=?');$q->execute([$tenant,$hash]);if($q->fetchColumn()){$this->db->commit();return false;}
   $q=$this->db->prepare('INSERT INTO mail_feedback_receipts(tenant_id,receipt_hash,job_id) VALUES (?,?,?)');$q->execute([$tenant,$hash,$job]);
   $q=$this->db->prepare('INSERT INTO email_events(tenant_id,job_id,kind) VALUES (?,?,?)');$q->execute([$tenant,$job,$kind]);
   $column=$kind==='reply'?'reply_at':'bounce_at';
   $q=$this->db->prepare("UPDATE email_jobs SET $column=UTC_TIMESTAMP() WHERE tenant_id=? AND id=?");$q->execute([$tenant,$job]);
   // Conservative policy: pause all marketing for this customer until reviewed.
   $q=$this->db->prepare('INSERT INTO marketing_suppressions(tenant_id,customer_id) VALUES (?,?) ON DUPLICATE KEY UPDATE customer_id=marketing_suppressions.customer_id');$q->execute([$tenant,$customer]);
   $q=$this->db->prepare("UPDATE email_jobs SET state='cancelled',failure_code='feedback_pause',finished_at=UTC_TIMESTAMP() WHERE tenant_id=? AND customer_id=? AND state='queued'");$q->execute([$tenant,$customer]);
   $this->db->commit();return true;
  }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
 }
}
