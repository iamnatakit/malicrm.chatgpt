<?php
declare(strict_types=1);
namespace App\Controller;
use App\Database\Connection;
use App\Repository\PortalRepository;
use App\Repository\CrmFailure;
use App\Security\AuthService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
final class PortalController {
    private function run(Request $r,callable $fn,int $status=200,bool $staff=false):JsonResponse {
        $headers=['Cache-Control'=>'no-store'];
        try{
            $db=Connection::open();$auth=new AuthService($db);$a=$auth->actor($r->headers->get('Authorization',''));
            if(!$a)throw new CrmFailure(401,'Unauthorized');
            if($staff){if(!$auth->permits($a,$r->isMethod('GET')?'crm.read':'crm.write'))throw new CrmFailure(403,'Forbidden');}
            elseif($a['role']!=='customer'||$a['customer_id']===null)throw new CrmFailure(403,'Forbidden');
            return new JsonResponse($fn(new PortalRepository($db),(string)$a['tenant_id'],$staff?null:(string)$a['customer_id'],(string)$a['id']),$status,$headers);
        }catch(CrmFailure $e){return new JsonResponse(['error'=>$e->getMessage()],$e->status,$headers);}
    }
    private function body(Request $r):array {
        if(strlen($r->getContent())>65536)throw new CrmFailure(413,'Payload too large');
        try{$b=json_decode($r->getContent(),false,32,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new CrmFailure(400,'Invalid JSON');}
        if(!$b instanceof \stdClass)throw new CrmFailure(400,'Expected JSON object');return (array)$b;
    }
    #[Route('/api/portal/overview',methods:['GET'])]
    public function overview(Request $r):JsonResponse {return $this->run($r,fn($repo,$tenant,$customer)=>$repo->overview($tenant,$customer));}
    #[Route('/api/portal/{kind}',methods:['GET'],requirements:['kind'=>'deals|tasks|tickets'])]
    public function collection(Request $r,string $kind):JsonResponse {return $this->run($r,fn($repo,$tenant,$customer)=>$repo->list($tenant,$customer,$kind,$r->query->get('after','0')));}
    #[Route('/api/portal/tickets',methods:['POST'])]
    public function createTicket(Request $r):JsonResponse {return $this->run($r,fn($repo,$tenant,$customer,$actor)=>$repo->createTicket($tenant,$customer,$actor,$this->body($r)),201);}
    #[Route('/api/portal/tickets/{id}/replies',methods:['GET','POST'],requirements:['id'=>'[0-9]{1,20}'])]
    public function replies(Request $r,string $id):JsonResponse {
        $write=$r->isMethod('POST');return $this->run($r,fn($repo,$tenant,$customer)=>$write?$repo->reply($tenant,$customer,$id,$this->body($r)):$repo->replies($tenant,$customer,$id,$r->query->get('after','0')),$write?201:200);
    }
    #[Route('/api/crm/tickets/{id}/replies',methods:['GET','POST'],requirements:['id'=>'[0-9]{1,20}'])]
    public function staffReplies(Request $r,string $id):JsonResponse {
        $write=$r->isMethod('POST');return $this->run($r,fn($repo,$tenant)=>$write?$repo->reply($tenant,null,$id,$this->body($r)):$repo->replies($tenant,null,$id,$r->query->get('after','0')),$write?201:200,true);
    }
}
