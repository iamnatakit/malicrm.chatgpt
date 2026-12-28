<?php
declare(strict_types=1);
namespace App\Controller;
use PDO;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
final class MailMonitoringController {
 #[Route('/api/mail/monitoring',methods:['GET'])]
 public function summary(Request $r):JsonResponse {
  if(!preg_match('/^Bearer ([a-f0-9]{64})$/D',$r->headers->get('Authorization',''),$m))return new JsonResponse(['error'=>'unauthorized'],401);
  $db=new PDO(getenv('DATABASE_DSN'),getenv('DATABASE_USER'),getenv('DATABASE_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
  $q=$db->prepare('SELECT a.tenant_id,a.role FROM accounts a JOIN access_tokens t ON t.account_id=a.id WHERE t.token_hash=? AND t.expires_at>UTC_TIMESTAMP() AND a.enabled=1');$q->execute([hash('sha256',$m[1])]);$a=$q->fetch(PDO::FETCH_ASSOC);
  if(!$a)return new JsonResponse(['error'=>'unauthorized'],401);
  if($a['role']!=='staff')return new JsonResponse(['error'=>'forbidden'],403);
  $q=$db->prepare('SELECT state,COUNT(*) AS total FROM email_jobs WHERE tenant_id=? GROUP BY state');$q->execute([$a['tenant_id']]);$states=$q->fetchAll(PDO::FETCH_ASSOC);
  $q=$db->prepare('SELECT kind,COUNT(*) AS events,COUNT(DISTINCT job_id) AS unique_jobs FROM email_events WHERE tenant_id=? GROUP BY kind');$q->execute([$a['tenant_id']]);
  return new JsonResponse(['states'=>$states,'signals'=>$q->fetchAll(PDO::FETCH_ASSOC)],200,['Cache-Control'=>'no-store']);
 }
}
