<?php
declare(strict_types=1);
namespace App\Repository;
use PDO;
final class EmailQueueRepository {
 public function __construct(private PDO $db) {}
 // Staff authorization and lawful purpose required; marketing consent checked again before delivery.
 public function enqueue(string $tenant,string $customer,string $subject,string $body,int $delayMinutes): string {
  if ($tenant==='' || $customer==='' || trim($subject)==='' || strlen($subject)>255 || preg_match('/[\r\n]/',$subject) || strlen($body)>100000 || $delayMinutes<0 || $delayMinutes>525600) throw new \InvalidArgumentException('Invalid mail');
  $token=bin2hex(random_bytes(32));
  $due=gmdate('Y-m-d H:i:s',time()+60*$delayMinutes);
  $own=!$this->db->inTransaction();if($own)$this->db->beginTransaction();
  try{
  (new \App\Saas\Policy($this->db))->meter($tenant,'email');
  $q=$this->db->prepare('INSERT INTO email_jobs(tenant_id,customer_id,subject,body,due_at,tracking_hash) VALUES (?,?,?,?,?,?)');
  $q->execute([$tenant,$customer,$subject,$body,$due,hash('sha256',$token)]);if($own)$this->db->commit();return $token;
  }catch(\Throwable $e){if($own)$this->db->rollBack();throw $e;}
 }
 public function recordSignal(string $token,string $kind): bool {
  if (!preg_match('/^[a-f0-9]{64}$/D',$token) || !in_array($kind,['open','click'],true)) return false;
  $q=$this->db->prepare("INSERT INTO email_events(tenant_id,job_id,kind) SELECT tenant_id,id,? FROM email_jobs WHERE tracking_hash=? AND state='accepted'");
  $q->execute([$kind,hash('sha256',$token)]); return $q->rowCount()===1;
 }
}
