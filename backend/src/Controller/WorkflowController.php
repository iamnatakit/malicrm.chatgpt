<?php
declare(strict_types=1);
namespace App\Controller;
use PDO;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use App\Marketing\WorkflowScheduler;
use App\Marketing\RecurringScheduler;
final class WorkflowController {
 #[Route('/api/marketing/{action}',methods:['POST'])]
 public function execute(Request $r,string $action): JsonResponse {
  $db=new PDO(getenv('DATABASE_DSN'),getenv('DATABASE_USER'),getenv('DATABASE_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
  if(!preg_match('/^Bearer ([a-f0-9]{64})$/D',$r->headers->get('Authorization',''),$m))return new JsonResponse(['error'=>'unauthorized'],401);
  $q=$db->prepare('SELECT a.tenant_id,a.role FROM accounts a JOIN access_tokens t ON t.account_id=a.id WHERE t.token_hash=? AND t.expires_at>UTC_TIMESTAMP() AND a.enabled=1');$q->execute([hash('sha256',$m[1])]);$a=$q->fetch(PDO::FETCH_ASSOC);
  if(!$a)return new JsonResponse(['error'=>'unauthorized'],401);
  if($a['role']!=='staff')return new JsonResponse(['error'=>'forbidden'],403);
  $b=json_decode($r->getContent(),true);if(!is_array($b))return new JsonResponse(['error'=>'invalid input'],400);
  $tenant=(string)$a['tenant_id'];$s=new WorkflowScheduler($db);
  $str=static function(string $k)use($b):string{if(!is_string($b[$k]??null))throw new \InvalidArgumentException();return $b[$k];};
  try {
   $result=match($action){
    'segments'=>['id'=>$s->saveSegment($tenant,$str('name'),is_array($b['criteria']??null)?$b['criteria']:throw new \InvalidArgumentException())],
    'preview'=>['customers'=>$s->preview($tenant,$str('segment_id'))],
    'schedule'=>['id'=>$s->schedule($tenant,$str('segment_id'),$str('run_key'),$str('due_at'),$str('subject'),$str('body'))],
    'recurring'=>['id'=>(new RecurringScheduler($db))->create($tenant,$str('segment_id'),is_int($b['interval_minutes']??null)?$b['interval_minutes']:throw new \InvalidArgumentException(),$str('next_at'),$str('subject'),$str('body'))],
    default=>null};
   return new JsonResponse($result??['error'=>'not found'],$result===null?404:($action==='preview'?200:201),['Cache-Control'=>'no-store']);
  }catch(\InvalidArgumentException){return new JsonResponse(['error'=>'invalid input'],400);}
 }
}
