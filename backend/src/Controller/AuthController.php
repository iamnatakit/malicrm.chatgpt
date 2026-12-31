<?php
declare(strict_types=1);
namespace App\Controller;
use App\Database\Connection;
use App\Security\AuthService;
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
    #[Route('/api/auth/logout', methods:['POST'])]
    public function logout(Request $r): JsonResponse {
        (new AuthService(Connection::open()))->logout($r->headers->get('Authorization',''));
        return new JsonResponse(['ok'=>true],200,['Cache-Control'=>'no-store']);
    }
}
