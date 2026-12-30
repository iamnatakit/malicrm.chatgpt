<?php
declare(strict_types=1);
namespace App\Controller;
use App\Database\Connection;
use App\Repository\AccountAdminRepository;
use App\Repository\CrmFailure;
use App\Security\AuthService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
final class AccountAdminController {
    private function run(Request $r,callable $fn,int $status=200):JsonResponse {
        $headers=['Cache-Control'=>'no-store'];
        try{
            $db=Connection::open();$auth=new AuthService($db);$a=$auth->actor($r->headers->get('Authorization',''));
            if(!$a)throw new CrmFailure(401,'Unauthorized');if(!$auth->permits($a,'users.manage'))throw new CrmFailure(403,'Forbidden');
            return new JsonResponse($fn(new AccountAdminRepository($db),(string)$a['tenant_id'],(string)$a['id']),$status,$headers);
        }catch(CrmFailure $e){return new JsonResponse(['error'=>$e->getMessage()],$e->status,$headers);}
    }
    private function body(Request $r):array {
        if(strlen($r->getContent())>16384)throw new CrmFailure(413,'Payload too large');
        try{$b=json_decode($r->getContent(),false,32,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new CrmFailure(400,'Invalid JSON');}
        if(!$b instanceof \stdClass)throw new CrmFailure(400,'Expected JSON object');return (array)$b;
    }
    #[Route('/api/admin/accounts',methods:['GET','POST'])]
    public function accounts(Request $r):JsonResponse {
        $write=$r->isMethod('POST');return $this->run($r,fn($repo,$tenant,$actor)=>$write?$repo->create($tenant,$actor,$this->body($r)):$repo->list($tenant,$r->query->get('after','0')),$write?201:200);
    }
    #[Route('/api/admin/accounts/{id}',methods:['PATCH'],requirements:['id'=>'[0-9]{1,20}'])]
    public function account(Request $r,string $id):JsonResponse {return $this->run($r,fn($repo,$tenant,$actor)=>$repo->update($tenant,$actor,$id,$this->body($r)));}
    #[Route('/api/admin/audit',methods:['GET'])]
    public function audit(Request $r):JsonResponse {return $this->run($r,fn($repo,$tenant)=>$repo->auditList($tenant,$r->query->get('after','0')));}
}
