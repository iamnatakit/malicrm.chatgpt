<?php
declare(strict_types=1);
namespace App\Repository;
use PDO;
final class WorkRepository {
 public function __construct(private PDO $db) {}
 // Staff authorization required before invoking.
 public function createProject(string $tenant,string $name): string {
  $this->validate($tenant,$name); $q=$this->db->prepare('INSERT INTO projects(tenant_id,name) VALUES (?,?)'); $q->execute([$tenant,$name]); return $this->db->lastInsertId();
 }
 public function addTask(string $tenant,string $project,string $title): string {
  $this->validate($tenant,$title); $q=$this->db->prepare('INSERT INTO project_tasks(tenant_id,project_id,title) VALUES (?,?,?)'); $q->execute([$tenant,$project,$title]); return $this->db->lastInsertId();
 }
 public function tasks(string $tenant,string $project): array {
  if ($tenant==='') throw new \InvalidArgumentException('Missing tenant');
  $q=$this->db->prepare('SELECT id,title,done FROM project_tasks WHERE tenant_id=? AND project_id=? ORDER BY id LIMIT 100'); $q->execute([$tenant,$project]); return $q->fetchAll(PDO::FETCH_ASSOC);
 }
 private function validate(string $tenant,string $text): void { if ($tenant==='' || trim($text)==='' || strlen($text)>255) throw new \InvalidArgumentException('Invalid input'); }
}
