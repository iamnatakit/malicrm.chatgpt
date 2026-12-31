<?php
declare(strict_types=1);
namespace App\Controller;
use App\Database\Connection;
use App\Repository\CrmCoreRepository;
use App\Repository\CrmFailure;
use App\Security\AuthService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
final class CrmCoreController {
    private function run(Request $request,bool $write,callable $fn,int $status=200):JsonResponse {
        $headers=['Cache-Control'=>'no-store'];
        try {
            $db=Connection::open();$auth=new AuthService($db);$a=$auth->actor($request->headers->get('Authorization',''));
            if(!$a)throw new CrmFailure(401,'Unauthorized');
            if(!$auth->permits($a,$write?'crm.write':'crm.read'))throw new CrmFailure(403,'Forbidden');
            return new JsonResponse($fn(new CrmCoreRepository($db),(string)$a['tenant_id'],(string)$a['id']),$status,$headers);
        }catch(CrmFailure $e){return new JsonResponse(['error'=>$e->getMessage()],$e->status,$headers);}
    }
    private function body(Request $r):array {
        if(strlen($r->getContent())>16384)throw new CrmFailure(413,'Payload too large');
        try{$b=json_decode($r->getContent(),false,32,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new CrmFailure(400,'Invalid JSON');}
        if(!$b instanceof \stdClass)throw new CrmFailure(400,'Expected JSON object');
        return (array)$b;
    }
    #[Route('/api/crm/{kind}',methods:['GET','POST'],requirements:['kind'=>'leads|deals|tasks|tickets'])]
    public function collection(Request $r,string $kind):JsonResponse {
        $write=$r->isMethod('POST');
        return $this->run($r,$write,fn($repo,$tenant,$actor)=>$write?$repo->create($tenant,$actor,$kind,$this->body($r)):$repo->list($tenant,$kind,$r->query->get('after','0'),$r->query->get('customer_id')),$write?201:200);
    }
    #[Route('/api/crm/{kind}/{id}',methods:['GET','PATCH'],requirements:['kind'=>'leads|deals|tasks|tickets','id'=>'[0-9]{1,20}'])]
    public function resource(Request $r,string $kind,string $id):JsonResponse {
        $write=$r->isMethod('PATCH');
        return $this->run($r,$write,fn($repo,$tenant,$actor)=>$write?$repo->update($tenant,$actor,$kind,$id,$this->body($r)):$repo->get($tenant,$kind,$id));
    }
    #[Route('/api/crm/leads/{id}/convert',methods:['POST'],requirements:['id'=>'[0-9]{1,20}'])]
    public function convert(Request $r,string $id):JsonResponse {return $this->run($r,true,fn($repo,$tenant,$actor)=>$repo->convert($tenant,$actor,$id));}
    #[Route('/api/crm/customers/{id}/360',methods:['GET'],requirements:['id'=>'[0-9]{1,20}'])]
    public function customer360(Request $r,string $id):JsonResponse {return $this->run($r,false,fn($repo,$tenant)=>$repo->customer360($tenant,$id));}
    #[Route('/api/crm/dashboard',methods:['GET'])]
    public function dashboard(Request $r):JsonResponse {return $this->run($r,false,fn($repo,$tenant)=>$repo->dashboard($tenant));}
}
