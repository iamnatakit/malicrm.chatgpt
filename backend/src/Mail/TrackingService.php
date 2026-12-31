<?php
declare(strict_types=1);
namespace App\Mail;
use PDO;
final class TrackingService {
 public function __construct(private PDO $db){}
 public function issueLink(string $tenant,string $job,string $destination):string {
  if(strlen($destination)>2048||!filter_var($destination,FILTER_VALIDATE_URL)||parse_url($destination,PHP_URL_SCHEME)!=='https'||parse_url($destination,PHP_URL_USER)!==null||parse_url($destination,PHP_URL_PASS)!==null)throw new \InvalidArgumentException('Invalid destination');
  $token=bin2hex(random_bytes(32));
  $q=$this->db->prepare('INSERT INTO mail_tracking_links(token_hash,tenant_id,job_id,destination) SELECT ?,tenant_id,id,? FROM email_jobs WHERE tenant_id=? AND id=?');
  $q->execute([hash('sha256',$token),$destination,$tenant,$job]);if($q->rowCount()!==1)throw new \InvalidArgumentException('Unknown job');return $token;
 }
 public function click(string $token):?string {
  if(!preg_match('/^[a-f0-9]{64}$/D',$token))return null;
  $q=$this->db->prepare("SELECT l.* FROM mail_tracking_links l JOIN email_jobs j ON j.tenant_id=l.tenant_id AND j.id=l.job_id WHERE l.token_hash=? AND j.state='accepted'");
  $q->execute([hash('sha256',$token)]);$r=$q->fetch(PDO::FETCH_ASSOC);if(!$r)return null;
  $q=$this->db->prepare("INSERT INTO email_events(tenant_id,job_id,kind) VALUES (?,?,'click')");$q->execute([$r['tenant_id'],$r['job_id']]);return $r['destination'];
 }
}
