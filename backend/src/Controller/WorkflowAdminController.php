<?php
declare(strict_types=1);
namespace App\Controller;
use PDO;
use App\Marketing\WorkflowAdmin;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
final class WorkflowAdminController {
 #[Route('/api/workflow-admin/{action}',methods:['GET','POST'])]
 public function handle(Request $r,string $action):JsonResponse {
  if(!preg_match('/^Bearer ([a-f0-9]{64})$/D',$r->headers->get('Authorization',''),$m))return new JsonResponse(['error'=>'unauthorized'],401);
  $db=new PDO(getenv('DATABASE_DSN'),getenv('DATABASE_USER'),getenv('DATABASE_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
  $q=$db->prepare('SELECT a.id,a.tenant_id,a.role FROM accounts a JOIN access_tokens t ON t.account_id=a.id WHERE t.token_hash=? AND t.expires_at>UTC_TIMESTAMP() AND a.enabled=1');$q->execute([hash('sha256',$m[1])]);$a=$q->fetch(PDO::FETCH_ASSOC);
  if(!$a)return new JsonResponse(['error'=>'unauthorized'],401);
  if($a['role']!=='staff')return new JsonResponse(['error'=>'forbidden'],403);
  $admin=new WorkflowAdmin($db);$tenant=(string)$a['tenant_id'];
  if($r->isMethod('GET')&&in_array($action,['runs','segments'],true))return new JsonResponse($action==='runs'?$admin->runs($tenant):$admin->segments($tenant),200,['Cache-Control'=>'no-store']);
  if($r->isMethod('POST')&&in_array($action,['retry','cancel'],true)){
   $b=json_decode($r->getContent(),true);if(!is_string($b['run_id']??null)||!ctype_digit($b['run_id']))return new JsonResponse(['error'=>'invalid id'],400);
   $ok=$admin->change($tenant,(string)$a['id'],$b['run_id'],$action);return new JsonResponse(['ok'=>$ok],$ok?200:409);
  }
  return new JsonResponse(['error'=>'not found'],404);
 }
}
