<?php
declare(strict_types=1);
namespace App\Mail;
use PDO;
final class DeliveryWorker {
 public function __construct(private PDO $db,private NativeTransport $transport){}
 public function tick():bool {
  if(getenv('MAIL_DELIVERY_ENABLED')!=='1')return false;
  $this->db->beginTransaction();
  try {
   $r=$this->db->query("SELECT j.*,c.email,m.sender_email,m.hourly_limit FROM email_jobs j JOIN customers c ON c.tenant_id=j.tenant_id AND c.id=j.customer_id JOIN tenant_mail_settings m ON m.tenant_id=j.tenant_id AND m.enabled=1 AND m.verified=1 WHERE j.state='queued' AND j.due_at<=UTC_TIMESTAMP() ORDER BY j.due_at,j.id LIMIT 1 FOR UPDATE SKIP LOCKED")->fetch(PDO::FETCH_ASSOC);
   if(!$r){$this->db->commit();return false;}
   if(!(new \App\Saas\Policy($this->db))->allowed((string)$r['tenant_id'],'marketing')){$this->finish($r,'cancelled','subscription_unavailable');$this->db->commit();return true;}
   $q=$this->db->prepare("SELECT (SELECT granted FROM consent_events WHERE tenant_id=? AND customer_id=? AND purpose='email_marketing' ORDER BY id DESC LIMIT 1)=1 AND NOT EXISTS(SELECT 1 FROM marketing_suppressions WHERE tenant_id=? AND customer_id=?)");
   $q->execute([$r['tenant_id'],$r['customer_id'],$r['tenant_id'],$r['customer_id']]);
   if((int)$q->fetchColumn()!==1){$this->finish($r,'cancelled','consent_or_suppression');$this->db->commit();return true;}
   $hour=gmdate('Y-m-d H:00:00');
   $q=$this->db->prepare('INSERT INTO mail_hourly_usage(tenant_id,hour_utc) VALUES (?,?) ON DUPLICATE KEY UPDATE attempts=attempts');$q->execute([$r['tenant_id'],$hour]);
   $q=$this->db->prepare('UPDATE mail_hourly_usage SET attempts=attempts+1 WHERE tenant_id=? AND hour_utc=? AND attempts<?');$q->execute([$r['tenant_id'],$hour,$r['hourly_limit']]);
   if($q->rowCount()!==1){$q=$this->db->prepare('UPDATE email_jobs SET due_at=TIMESTAMPADD(HOUR,1,?) WHERE tenant_id=? AND id=?');$q->execute([$hour,$r['tenant_id'],$r['id']]);$this->db->commit();return true;}
   $base=rtrim((string)getenv('MAIL_PUBLIC_BASE_URL'),'/');
   if(!filter_var($base,FILTER_VALIDATE_URL)||parse_url($base,PHP_URL_SCHEME)!=='https')throw new \RuntimeException('HTTPS mail base required');
   $token=bin2hex(random_bytes(32));
   $q=$this->db->prepare("UPDATE email_jobs SET state='sending',claimed_at=UTC_TIMESTAMP(),unsubscribe_hash=? WHERE tenant_id=? AND id=?");$q->execute([hash('sha256',$token),$r['tenant_id'],$r['id']]);
   $message=(new OutboundMessage($this->db))->prepare($r,$base,$token,getenv('MAIL_OPEN_TRACKING_ENABLED')==='1');
   $this->db->commit();
  }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
  try{$ok=$this->transport->send($r['email'],$r['subject'],$message['plain'],$r['sender_email'],$message['html'],$message['message_id']);}
  catch(\Throwable){$this->finish($r,'failed','transport_exception');return true;}
  $this->finish($r,$ok?'accepted':'failed',$ok?null:'transport_rejected');return true;
 }
 private function finish(array $r,string $state,?string $code):void{
  $q=$this->db->prepare('UPDATE email_jobs SET state=?,failure_code=?,finished_at=UTC_TIMESTAMP() WHERE tenant_id=? AND id=? AND state IN (\'queued\',\'sending\')');$q->execute([$state,$code,$r['tenant_id'],$r['id']]);
 }
}
