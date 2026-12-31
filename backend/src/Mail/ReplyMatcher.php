<?php
declare(strict_types=1);
namespace App\Mail;
use PDO;
final class ReplyMatcher {
 public function __construct(private PDO $db){}
 // Input must come from a trusted mailbox adapter with verified sender identity.
 public function match(string $tenant,string $sender,string $inReplyTo,string $receipt):bool {
  $host=parse_url((string)getenv('MAIL_PUBLIC_BASE_URL'),PHP_URL_HOST);
  if(!is_string($host)||!preg_match('/^<([a-f0-9]{64})@'.preg_quote($host,'/').'>$/D',trim($inReplyTo),$m))return false;
  $q=$this->db->prepare("SELECT j.id FROM email_jobs j JOIN customers c ON c.tenant_id=j.tenant_id AND c.id=j.customer_id WHERE j.tenant_id=? AND j.message_ref=? AND LOWER(c.email)=LOWER(?) AND j.state='accepted'");
  $q->execute([$tenant,$m[1],$sender]);$id=$q->fetchColumn();
  return $id!==false&&(new FeedbackService($this->db))->record($tenant,(string)$id,$receipt,'reply');
 }
}
