<?php
declare(strict_types=1);
namespace App\Marketing;
use PDO;
final class WorkflowScheduler {
 public function __construct(private PDO $db) {}
 public function saveSegment(string $tenant,string $name,array $criteria): string {
  if ($tenant==='' || trim($name)==='' || strlen($name)>255) throw new \InvalidArgumentException('Invalid segment');
  SegmentCriteria::compile($criteria);
  $q=$this->db->prepare('INSERT INTO customer_segments(tenant_id,name,criteria) VALUES (?,?,?)');
  $q->execute([$tenant,$name,json_encode($criteria,JSON_THROW_ON_ERROR)]); return $this->db->lastInsertId();
 }
 public function preview(string $tenant,string $segment): array {
  [$where,$params]=$this->criteria($tenant,$segment);
  $q=$this->db->prepare("SELECT c.id FROM customers c WHERE c.tenant_id=? AND ($where) ORDER BY c.id LIMIT 100");
  $q->execute([$tenant,...$params]); return $q->fetchAll(PDO::FETCH_COLUMN);
 }
 private function criteria(string $tenant,string $segment): array {
  if ($tenant==='' || $segment==='') throw new \InvalidArgumentException('Missing identity');
  $q=$this->db->prepare('SELECT criteria FROM customer_segments WHERE tenant_id=? AND id=?'); $q->execute([$tenant,$segment]);
  $raw=$q->fetchColumn(); if ($raw===false) throw new \InvalidArgumentException('Unknown segment');
  return SegmentCriteria::compile(json_decode($raw,true,512,JSON_THROW_ON_ERROR));
 }
 public function schedule(string $tenant,string $segment,string $key,string $due,string $subject,string $body): string {
  $this->criteria($tenant,$segment);
  $date=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$due,new \DateTimeZone('UTC'));
  if (!$date || $date->format('Y-m-d H:i:s')!==$due || !preg_match('/^[a-zA-Z0-9_-]{1,100}$/D',$key) || trim($subject)==='' || strlen($subject)>255 || preg_match('/[\r\n]/',$subject) || strlen($body)>100000) throw new \InvalidArgumentException('Invalid workflow');
  $q=$this->db->prepare('INSERT INTO workflow_runs(tenant_id,segment_id,run_key,due_at,subject,body) VALUES (?,?,?,?,?,?)');
  $q->execute([$tenant,$segment,$key,$due,$subject,$body]); return $this->db->lastInsertId();
 }
 public function tick(): bool {
  $this->db->beginTransaction();
  try {
   $run=$this->db->query("SELECT * FROM workflow_runs WHERE state='queued' AND due_at<=UTC_TIMESTAMP() ORDER BY due_at,id LIMIT 1 FOR UPDATE SKIP LOCKED")->fetch(PDO::FETCH_ASSOC);
   if (!$run) { $this->db->commit(); return false; }
   [$where,$params]=$this->criteria((string)$run['tenant_id'],(string)$run['segment_id']);
   $q=$this->db->prepare("SELECT c.id FROM customers c WHERE c.tenant_id=? AND ($where)
    AND (SELECT e.granted FROM consent_events e WHERE e.tenant_id=c.tenant_id AND e.customer_id=c.id AND e.purpose='email_marketing' ORDER BY e.id DESC LIMIT 1)=1
    AND NOT EXISTS (SELECT 1 FROM marketing_suppressions s WHERE s.tenant_id=c.tenant_id AND s.customer_id=c.id)
    AND NOT EXISTS (SELECT 1 FROM workflow_recipients r WHERE r.tenant_id=c.tenant_id AND r.run_id=? AND r.customer_id=c.id)
    ORDER BY c.id LIMIT 100");
   $q->execute([$run['tenant_id'],...$params,$run['id']]); $ids=$q->fetchAll(PDO::FETCH_COLUMN);
   $insert=$this->db->prepare('INSERT INTO workflow_recipients(tenant_id,run_id,customer_id) VALUES (?,?,?)');
   $queue=new \App\Repository\EmailQueueRepository($this->db);
   foreach ($ids as $id) {
    $insert->execute([$run['tenant_id'],$run['id'],$id]);
    $queue->enqueue((string)$run['tenant_id'],(string)$id,$run['subject'],$run['body'],0);
   }
   $q=$this->db->prepare("UPDATE workflow_runs SET processed=processed+?,state=? WHERE tenant_id=? AND id=?");
   $q->execute([count($ids),count($ids)<100?'done':'queued',$run['tenant_id'],$run['id']]);
   $this->db->commit(); return true;
  } catch (\Throwable $e) { $this->db->rollBack(); throw $e; }
 }
}
