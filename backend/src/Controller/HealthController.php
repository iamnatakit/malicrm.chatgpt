<?php
namespace App\Controller;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
final class HealthController {
    #[Route('/health', methods: ['GET'])]
    public function health(): JsonResponse {
        return new JsonResponse(['service'=>'malicrm','status'=>'alive','stage'=>'foundation']);
    }
}
