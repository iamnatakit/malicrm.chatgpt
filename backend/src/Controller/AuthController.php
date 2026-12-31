<?php
declare(strict_types=1);
namespace App\Controller;
use App\Database\Connection;
use App\Security\AuthService;
use App\Security\WorkspaceSession;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
final class AuthController {
    #[Route('/api/auth/login', methods:['POST'])]
    public function login(Request $r): JsonResponse {
        if(strlen($r->getContent())>8192)return new JsonResponse(['error'=>'payload too large'],413,['Cache-Control'=>'no-store']);
        $b=json_decode($r->getContent(),true);
        if(!is_array($b)||!is_string($b['tenant_id']??null)||!is_string($b['email']??null)||!is_string($b['password']??null)||!is_string($b['otp']??'')) return new JsonResponse(['error'=>'invalid input'],400,['Cache-Control'=>'no-store']);
        $result=(new AuthService(Connection::open()))->login($b['tenant_id'],$b['email'],$b['password'],$r->getClientIp()??'unknown',$b['otp']??'');
        $status=$result['status'];unset($result['status']);
        return new JsonResponse($status===200?$result:['error'=>$status===429?'try later':'invalid credentials'],$status,['Cache-Control'=>'no-store']);
    }
    #[Route('/api/auth/workspace/login', methods:['POST'])]
    public function workspaceLogin(Request $r):JsonResponse {
        if(!WorkspaceSession::allowed($r))return new JsonResponse(['error'=>'Same-origin HTTPS workspace required'],403,['Cache-Control'=>'no-store']);
        $response=$this->login($r);
        if($response->getStatusCode()!==200)return $response;
        $data=json_decode($response->getContent(),true);
        $previous=$r->cookies->get(WorkspaceSession::NAME);
        if(is_string($previous)&&preg_match('/^[a-f0-9]{64}$/D',$previous))(new AuthService(Connection::open()))->logout('Bearer '.$previous);
        $result=new JsonResponse(['ok'=>true,'expires_in'=>$data['expires_in']],200,['Cache-Control'=>'no-store']);
        $result->headers->setCookie(WorkspaceSession::cookie($r,$data['token'],time()+$data['expires_in']));
        return $result;
    }
    #[Route('/api/auth/session', methods:['GET'])]
    public function session(Request $r):JsonResponse {
        $db=Connection::open();$auth=new AuthService($db);
        // Privacy remains available for suspended customer accounts; all other APIs enforce their existing policy.
        $actor=$auth->actor($r->headers->get('Authorization',''),true);
        if(!$actor)return new JsonResponse(['error'=>'Unauthorized'],401,['Cache-Control'=>'no-store']);
        $q=$db->prepare('SELECT a.email,t.name AS tenant_name,EXISTS(SELECT 1 FROM account_mfa m WHERE m.account_id=a.id) AS mfa_enrolled FROM accounts a JOIN tenants t ON t.id=a.tenant_id WHERE a.id=? AND a.tenant_id=?');$q->execute([$actor['id'],$actor['tenant_id']]);$profile=$q->fetch(\PDO::FETCH_ASSOC);
        $permissions=array_values(array_filter(AuthService::PERMISSIONS,fn($p)=>$auth->permits($actor,$p)));
        $policy=new \App\Saas\Policy($db);
        return new JsonResponse(['role'=>$actor['role'],'account_id'=>(string)$actor['id'],'tenant_id'=>(string)$actor['tenant_id'],'customer_id'=>$actor['customer_id']===null?null:(string)$actor['customer_id'],'email'=>$profile['email'],'tenant_name'=>$profile['tenant_name'],'mfa_enrolled'=>(bool)$profile['mfa_enrolled'],'permissions'=>$permissions,'platform_admin'=>(new \App\Repository\SaasRepository($db))->isAdmin((string)$actor['id']),'customer_portal'=>$actor['role']==='customer'&&$policy->allowed((string)$actor['tenant_id']),'customer_chat'=>$actor['role']==='customer'&&$policy->allowed((string)$actor['tenant_id'],'inbox')],200,['Cache-Control'=>'no-store']);
    }
    #[Route('/api/auth/logout', methods:['POST'])]
    public function logout(Request $r): JsonResponse {
        (new AuthService(Connection::open()))->logout($r->headers->get('Authorization',''));
        $response=new JsonResponse(['ok'=>true],200,['Cache-Control'=>'no-store']);
        if(WorkspaceSession::allowed($r))$response->headers->setCookie(WorkspaceSession::cookie($r,'',1));
        return $response;
    }
}
