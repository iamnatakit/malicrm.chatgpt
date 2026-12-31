<?php
declare(strict_types=1);
namespace App\Marketing;
use PDO;
final class RecurringScheduler {
 public function __construct(private PDO $db) {}
 public function create(string $tenant,string $segment,int $minutes,string $next,string $subject,string $body): string {
  $d=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$next,new \DateTimeZone('UTC'));
  if ($tenant==='' || $minutes<60 || $minutes>525600 || !$d || $d->format('Y-m-d H:i:s')!==$next || trim($subject)==='' || strlen($subject)>255 || preg_match('/[\r\n]/',$subject) || strlen($body)>100000) throw new \InvalidArgumentException('Invalid schedule');
  $q=$this->db->prepare('INSERT INTO workflow_schedules(tenant_id,segment_id,interval_minutes,next_at,subject,body) SELECT tenant_id,id,?,?,?,? FROM customer_segments WHERE tenant_id=? AND id=?');
  $q->execute([$minutes,$next,$subject,$body,$tenant,$segment]);
  if ($q->rowCount()!==1) throw new \InvalidArgumentException('Unknown segment');
  return $this->db->lastInsertId();
 }
 public function tick(): bool {
  $this->db->beginTransaction();
  try {
   $r=$this->db->query("SELECT * FROM workflow_schedules WHERE enabled=1 AND next_at<=UTC_TIMESTAMP() ORDER BY next_at,id LIMIT 1 FOR UPDATE SKIP LOCKED")->fetch(PDO::FETCH_ASSOC);
   if (!$r) {$this->db->commit();return false;}
   $key='rec-'.$r['id'].'-'.str_replace([' ','-',':'],'',$r['next_at']);
   (new WorkflowScheduler($this->db))->schedule((string)$r['tenant_id'],(string)$r['segment_id'],$key,$r['next_at'],$r['subject'],$r['body']);
   $q=$this->db->prepare('UPDATE workflow_schedules SET next_at=TIMESTAMPADD(MINUTE,interval_minutes,GREATEST(next_at,UTC_TIMESTAMP())) WHERE tenant_id=? AND id=?');
   $q->execute([$r['tenant_id'],$r['id']]);$this->db->commit();return true;
  } catch (\Throwable $e) {$this->db->rollBack();throw $e;}
 }
}
