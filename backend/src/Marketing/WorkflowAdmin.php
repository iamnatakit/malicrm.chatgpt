<?php
declare(strict_types=1);
namespace App\Marketing;
use PDO;
final class WorkflowAdmin {
 public function __construct(private PDO $db){}
 public function runs(string $tenant):array {
  $q=$this->db->prepare('SELECT id,segment_id,run_key,due_at,state,processed,attempts,retry_at,last_error FROM workflow_runs WHERE tenant_id=? ORDER BY id DESC LIMIT 100');
  $q->execute([$tenant]);return $q->fetchAll(PDO::FETCH_ASSOC);
 }
 public function segments(string $tenant):array {
  $q=$this->db->prepare('SELECT id,name,criteria FROM customer_segments WHERE tenant_id=? ORDER BY id DESC LIMIT 100');$q->execute([$tenant]);return $q->fetchAll(PDO::FETCH_ASSOC);
 }
 public function change(string $tenant,string $account,string $run,string $action):bool {
  $sql=match($action){
   'retry'=>"UPDATE workflow_runs SET state='queued',attempts=0,retry_at=NULL,last_error=NULL WHERE tenant_id=? AND id=? AND state='dead'",
   'cancel'=>"UPDATE workflow_runs SET state='cancelled' WHERE tenant_id=? AND id=? AND state='queued'",
   default=>throw new \InvalidArgumentException()};
  $this->db->beginTransaction();
  try {
   $q=$this->db->prepare($sql);$q->execute([$tenant,$run]);
   if($q->rowCount()!==1){$this->db->rollBack();return false;}
   $q=$this->db->prepare('INSERT INTO workflow_admin_audit(tenant_id,run_id,account_id,action) VALUES (?,?,?,?)');$q->execute([$tenant,$run,$account,$action]);
   $this->db->commit();return true;
  }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
 }
}
