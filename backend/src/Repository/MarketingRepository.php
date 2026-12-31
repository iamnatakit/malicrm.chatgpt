<?php
declare(strict_types=1);
namespace App\Repository;
use PDO;
final class MarketingRepository {
 public function __construct(private PDO $db) {}
 // Staff authorization required before invoking.
 public function draftPage(string $tenant,string $slug,string $title,string $body): string {
  if ($tenant==='' || !preg_match('/^[a-z0-9-]{1,100}$/D',$slug) || trim($title)==='' || strlen($title)>255 || strlen($body)>100000) throw new \InvalidArgumentException('Invalid page');
  $q=$this->db->prepare('INSERT INTO landing_pages(tenant_id,slug,title,body) VALUES (?,?,?,?)'); $q->execute([$tenant,$slug,$title,$body]); return $this->db->lastInsertId();
 }
 public function publishedPage(string $tenant,string $slug): ?array {
  if ($tenant==='') throw new \InvalidArgumentException('Missing tenant');
  $q=$this->db->prepare('SELECT title,body FROM landing_pages WHERE tenant_id=? AND slug=? AND published=1'); $q->execute([$tenant,$slug]); return $q->fetch(PDO::FETCH_ASSOC) ?: null;
 }
 public function draftAd(string $tenant,string $name,string $platform,string $budget): string {
  if ($tenant==='' || trim($name)==='' || strlen($name)>255 || !in_array($platform,['facebook','google','line'],true) || !preg_match('/^\d{1,13}(\.\d{1,2})?$/D',$budget)) throw new \InvalidArgumentException('Invalid ad');
  $q=$this->db->prepare('INSERT INTO ad_campaigns(tenant_id,name,platform,budget) VALUES (?,?,?,?)'); $q->execute([$tenant,$name,$platform,$budget]); return $this->db->lastInsertId();
 }
}
