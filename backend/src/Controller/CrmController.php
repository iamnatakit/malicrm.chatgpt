<?php
declare(strict_types=1);
namespace App\Controller;
use PDO;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use App\Repository\CustomerProfileRepository;
use App\Repository\LeadRepository;
final class CrmController {
 private function db(): PDO {
  return new PDO(getenv('DATABASE_DSN'),getenv('DATABASE_USER'),getenv('DATABASE_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
 }
 private function actor(PDO $db, Request $r): ?array {
  if (!preg_match('/^Bearer ([a-f0-9]{64})$/D',$r->headers->get('Authorization',''),$m)) return null;
  $q=$db->prepare('SELECT a.id,a.tenant_id,a.customer_id,a.role FROM accounts a JOIN access_tokens t ON t.account_id=a.id WHERE t.token_hash=? AND t.expires_at>UTC_TIMESTAMP() AND a.enabled=1');
  $q->execute([hash('sha256',$m[1])]);
  return $q->fetch(PDO::FETCH_ASSOC) ?: null;
 }
 #[Route('/api/me/profile',methods:['GET','PATCH'])]
 public function profile(Request $r): JsonResponse {
  $db=$this->db(); $a=$this->actor($db,$r);
  if (!$a) return new JsonResponse(['error'=>'unauthorized'],401);
  if ($a['role']!=='customer') return new JsonResponse(['error'=>'forbidden'],403);
  $repo=new CustomerProfileRepository($db);
  $tenant=(string)$a['tenant_id']; $customer=(string)$a['customer_id'];
  if ($r->isMethod('PATCH')) {
   $body=json_decode($r->getContent(),true);
   if (!is_array($body) || !is_string($body['full_name']??null) || array_diff(array_keys($body),['full_name'])) return new JsonResponse(['error'=>'invalid input'],400);
   try {$repo->renameOwn($tenant,$customer,$body['full_name']);} catch (\InvalidArgumentException) {return new JsonResponse(['error'=>'invalid input'],400);}
  }
  $row=$repo->findOwn($tenant,$customer);
  return new JsonResponse($row??['error'=>'not found'],$row?200:404,['Cache-Control'=>'no-store']);
 }
 #[Route('/api/leads',methods:['GET','POST'])]
 public function leads(Request $r): JsonResponse {
  $db=$this->db(); $a=$this->actor($db,$r);
  if (!$a) return new JsonResponse(['error'=>'unauthorized'],401);
  if ($a['role']!=='staff') return new JsonResponse(['error'=>'forbidden'],403);
  $repo=new LeadRepository($db); $tenant=(string)$a['tenant_id'];
  if ($r->isMethod('GET')) return new JsonResponse($repo->list($tenant),200,['Cache-Control'=>'no-store']);
  $b=json_decode($r->getContent(),true);
  if (!is_array($b)||!is_string($b['name']??null)|| (isset($b['email'])&&!is_string($b['email'])) || array_diff(array_keys($b),['name','email'])) return new JsonResponse(['error'=>'invalid input'],400);
  try {return new JsonResponse(['id'=>$repo->create($tenant,$b['name'],$b['email']??null)],201);} catch (\InvalidArgumentException) {return new JsonResponse(['error'=>'invalid input'],400);}
 }
}
