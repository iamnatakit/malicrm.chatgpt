<?php
declare(strict_types=1);
namespace App\Mail;
use PDO;
final class OutboundMessage {
 public function __construct(private PDO $db){}
 // Call inside the delivery claim transaction, before transport.
 public function prepare(array $job,string $base,string $unsubscribe,bool $tracking=false):array {
  $host=parse_url($base,PHP_URL_HOST);
  if(parse_url($base,PHP_URL_SCHEME)!=='https'||!is_string($host)||!preg_match('/^[a-z0-9.-]+$/D',$host))throw new \InvalidArgumentException('Invalid public origin');
  $ref=bin2hex(random_bytes(32));$open=bin2hex(random_bytes(32));
  $q=$this->db->prepare('UPDATE email_jobs SET message_ref=?,tracking_hash=? WHERE tenant_id=? AND id=?');
  $q->execute([$ref,hash('sha256',$open),$job['tenant_id'],$job['id']]);
  $url=rtrim($base,'/').'/mail/unsubscribe/'.$unsubscribe;
  return ['plain'=>$job['body']."\n\nUnsubscribe: ".$url,'html'=>(new HtmlRenderer())->render($job['body'],$url,$tracking?rtrim($base,'/').'/mail/open/'.$open:null),'message_id'=>'<'.$ref.'@'.$host.'>'];
 }
}
