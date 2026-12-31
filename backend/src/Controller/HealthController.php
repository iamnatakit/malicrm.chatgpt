<?php
namespace App\Controller;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
final class HealthController {
    #[Route('/ready', methods: ['GET'])]
    public function ready(): JsonResponse {
        try {
            $db=\App\Database\Connection::open();
            $q=$db->query("SELECT COUNT(*) FROM schema_migrations WHERE version='019_enterprise_readiness.sql' AND state='applied'");
            if((int)$q->fetchColumn()!==1) throw new \RuntimeException('schema not ready');
            return new JsonResponse(['status'=>'ready','database'=>'ready'],200,['Cache-Control'=>'no-store']);
        }catch(\Throwable){return new JsonResponse(['status'=>'not ready'],503,['Cache-Control'=>'no-store']);}
    }
    #[Route('/health', methods: ['GET'])]
    public function health(): JsonResponse {
        return new JsonResponse(['service'=>'malicrm','status'=>'alive','stage'=>'enterprise-readiness']);
    }
}
