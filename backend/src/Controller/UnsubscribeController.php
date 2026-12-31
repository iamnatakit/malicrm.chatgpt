<?php
declare(strict_types=1);
namespace App\Controller;
use PDO;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
final class UnsubscribeController {
 #[Route('/mail/unsubscribe/{token}',methods:['GET','POST'])]
 public function unsubscribe(Request $r,string $token):Response {
  $headers=['Cache-Control'=>'no-store','Referrer-Policy'=>'no-referrer','Content-Security-Policy'=>"default-src 'none'; form-action 'self'; frame-ancestors 'none'"];
  if(!preg_match('/^[a-f0-9]{64}$/D',$token))return new Response('Invalid link',404,$headers);
  if($r->isMethod('GET'))return new Response('<!doctype html><meta charset="utf-8"><title>Unsubscribe</title><form method="post"><button type="submit">ยืนยันยกเลิกรับอีเมลการตลาด</button></form>',200,$headers);
  $db=new PDO(getenv('DATABASE_DSN'),getenv('DATABASE_USER'),getenv('DATABASE_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
  $q=$db->prepare('INSERT INTO marketing_suppressions(tenant_id,customer_id) SELECT tenant_id,customer_id FROM email_jobs WHERE unsubscribe_hash=? ON DUPLICATE KEY UPDATE customer_id=marketing_suppressions.customer_id');$q->execute([hash('sha256',$token)]);
  return new Response('หากลิงก์ถูกต้อง ระบบได้บันทึกการยกเลิกรับอีเมลแล้ว',200,$headers);
 }
}
