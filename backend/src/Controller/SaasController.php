<?php
declare(strict_types=1);
namespace App\Controller;
use App\Database\Connection;
use App\Repository\CrmFailure;
use App\Repository\SaasRepository;
use App\Security\AuthService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
final class SaasController {
    private function body(Request $r):array {
        if(strlen($r->getContent())>16384)throw new CrmFailure(413,'Payload too large');
        try{$b=json_decode($r->getContent(),false,16,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new CrmFailure(400,'Invalid JSON');}
        if(!$b instanceof \stdClass)throw new CrmFailure(400,'Expected JSON object');return (array)$b;
    }
    private function run(Request $r,bool $platform,callable $f,int $status=200):JsonResponse{
        $h=['Cache-Control'=>'no-store'];
        try{$db=Connection::open();$auth=new AuthService($db);$a=$auth->actor($r->headers->get('Authorization',''));if(!$a)throw new CrmFailure(401,'Unauthorized');$s=new SaasRepository($db);
            if($platform?!$s->isAdmin((string)$a['id']):!$auth->permits($a,'billing.read'))throw new CrmFailure(403,'Forbidden');
            return new JsonResponse($f($s,(string)$a['id'],(string)$a['tenant_id']),$status,$h);
        }catch(CrmFailure $e){return new JsonResponse(['error'=>$e->getMessage()],$e->status,$h);}
    }
    #[Route('/api/saas/platform/{kind}',methods:['GET','POST'],requirements:['kind'=>'plans|tenants|invoices|dashboard'])]
    public function platform(Request $r,string $kind):JsonResponse{
        $write=$r->isMethod('POST');return $this->run($r,true,function($s,$a)use($r,$kind,$write){
            if($write){$b=$this->body($r);return match($kind){'plans'=>$s->createPlan($a,$b),'tenants'=>$s->createTenant($a,$b),default=>throw new CrmFailure(405,'Read only')};}
            return match($kind){'plans'=>['items'=>$s->plans()],'tenants'=>['items'=>$s->tenants()],'invoices'=>['items'=>$s->invoices()],'dashboard'=>$s->dashboard()};
        },$write?201:200);
    }
    #[Route('/api/saas/platform/tenants/{id}/subscription',methods:['PATCH'],requirements:['id'=>'[0-9]{1,20}'])]
    public function subscription(Request $r,string $id):JsonResponse{return $this->run($r,true,fn($s,$a)=>$s->subscribe($a,$id,$this->body($r)));}
    #[Route('/api/saas/platform/tenants/{id}/invoice',methods:['POST'],requirements:['id'=>'[0-9]{1,20}'])]
    public function invoice(Request $r,string $id):JsonResponse{return $this->run($r,true,function($s,$a)use($r,$id){if($this->body($r)!==[])throw new CrmFailure(400,'Expected empty object');return $s->invoice($a,$id);},201);}
    #[Route('/api/saas/platform/tenants/{tenant}/invoices/{id}/simulate-payment',methods:['POST'],requirements:['tenant'=>'[0-9]{1,20}','id'=>'[0-9]{1,20}'])]
    public function payment(Request $r,string $tenant,string $id):JsonResponse{return $this->run($r,true,fn($s,$a)=>$s->payment($a,$tenant,$id,$this->body($r)));}
    #[Route('/api/saas/tenant/overview',methods:['GET'])]
    public function overview(Request $r):JsonResponse{return $this->run($r,false,fn($s,$a,$t)=>$s->overview($t));}
}
