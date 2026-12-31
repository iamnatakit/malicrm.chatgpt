<?php
declare(strict_types=1);
namespace App\Repository;
use PDO;
final class SocialRepository {
 public function __construct(private PDO $db) {}
 // Staff authorization required. Draft only; no provider transmission.
 public function draft(string $tenant,string $channel,string $body): string {
  if ($tenant==='' || !in_array($channel,['line','facebook'],true) || trim($body)==='' || strlen($body)>16000) throw new \InvalidArgumentException('Invalid post');
  $q=$this->db->prepare('INSERT INTO social_posts(tenant_id,channel,body) VALUES (?,?,?)'); $q->execute([$tenant,$channel,$body]); return $this->db->lastInsertId();
 }
 public function drafts(string $tenant): array {
  if ($tenant==='') throw new \InvalidArgumentException('Missing tenant');
  $q=$this->db->prepare("SELECT id,channel,body FROM social_posts WHERE tenant_id=? AND status='draft' ORDER BY id DESC LIMIT 100"); $q->execute([$tenant]); return $q->fetchAll(PDO::FETCH_ASSOC);
 }
}
