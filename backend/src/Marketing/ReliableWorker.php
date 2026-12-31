<?php
declare(strict_types=1);
namespace App\Marketing;
use PDO;
final class ReliableWorker {
 public function __construct(private PDO $db) {}
 public function tick(): bool {
  $this->db->beginTransaction();
  try {
   $r=$this->db->query("SELECT * FROM workflow_runs WHERE state='queued' AND due_at<=UTC_TIMESTAMP() AND (retry_at IS NULL OR retry_at<=UTC_TIMESTAMP()) ORDER BY due_at,id LIMIT 1 FOR UPDATE SKIP LOCKED")->fetch(PDO::FETCH_ASSOC);
   if (!$r) {$this->db->commit();return false;}
   $this->db->exec('SAVEPOINT workflow_batch');
   try {
    $q=$this->db->prepare('SELECT criteria FROM customer_segments WHERE tenant_id=? AND id=?');$q->execute([$r['tenant_id'],$r['segment_id']]);
    [$where,$params]=SegmentCriteria::compile(json_decode($q->fetchColumn(),true,512,JSON_THROW_ON_ERROR));
    $q=$this->db->prepare("SELECT c.id FROM customers c WHERE c.tenant_id=? AND ($where) AND (SELECT e.granted FROM consent_events e WHERE e.tenant_id=c.tenant_id AND e.customer_id=c.id AND e.purpose='email_marketing' ORDER BY e.id DESC LIMIT 1)=1 AND NOT EXISTS (SELECT 1 FROM marketing_suppressions s WHERE s.tenant_id=c.tenant_id AND s.customer_id=c.id) AND NOT EXISTS (SELECT 1 FROM workflow_recipients w WHERE w.tenant_id=c.tenant_id AND w.run_id=? AND w.customer_id=c.id) ORDER BY c.id LIMIT 100");
    $q->execute([$r['tenant_id'],...$params,$r['id']]);$ids=$q->fetchAll(PDO::FETCH_COLUMN);
    $q=$this->db->prepare('INSERT INTO workflow_recipients(tenant_id,run_id,customer_id) VALUES (?,?,?)');
    $queue=new \App\Repository\EmailQueueRepository($this->db);
    foreach($ids as $id){$q->execute([$r['tenant_id'],$r['id'],$id]);$queue->enqueue((string)$r['tenant_id'],(string)$id,$r['subject'],$r['body'],0);}
    $q=$this->db->prepare('UPDATE workflow_runs SET processed=processed+?,state=?,attempts=0,retry_at=NULL,last_error=NULL WHERE tenant_id=? AND id=?');
    $q->execute([count($ids),count($ids)<100?'done':'queued',$r['tenant_id'],$r['id']]);
   } catch (\Throwable $e) {
    $this->db->exec('ROLLBACK TO SAVEPOINT workflow_batch');
    $n=(int)$r['attempts']+1;
    $q=$this->db->prepare('UPDATE workflow_runs SET attempts=?,state=?,retry_at=TIMESTAMPADD(MINUTE,?,UTC_TIMESTAMP()),last_error=? WHERE tenant_id=? AND id=?');
    $q->execute([$n,$n>=5?'dead':'queued',min(60,2**min($n,6)),'batch_failed',$r['tenant_id'],$r['id']]);
   }
   $this->db->commit();return true;
  } catch (\Throwable $e) {if($this->db->inTransaction())$this->db->rollBack();throw $e;}
 }
}
