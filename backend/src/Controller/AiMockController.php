<?php
declare(strict_types=1);
namespace App\Controller;
use App\Database\Connection;
use App\Repository\AiMockRepository;
use App\Repository\CrmFailure;
use App\Security\AuthService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
final class AiMockController {
    private function body(Request $r):array {
        if(strlen($r->getContent())>16384)throw new CrmFailure(413,'Payload too large');
        try{$b=json_decode($r->getContent(),false,16,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new CrmFailure(400,'Invalid JSON');}
        if(!$b instanceof \stdClass)throw new CrmFailure(400,'Expected JSON object');return (array)$b;
    }
    private function run(Request $r,string $permission,callable $f,int $status=200):JsonResponse {
        $headers=['Cache-Control'=>'no-store'];
        try{
            $db=Connection::open();$auth=new AuthService($db);$a=$auth->actor($r->headers->get('Authorization',''));
            if(!$a)throw new CrmFailure(401,'Unauthorized');
            if(!$auth->permits($a,$permission))throw new CrmFailure(403,'Forbidden');
            return new JsonResponse($f(new AiMockRepository($db),(string)$a['tenant_id'],(string)$a['id']),$status,$headers);
        }catch(CrmFailure $e){return new JsonResponse(['error'=>$e->getMessage()],$e->status,$headers);}
    }
    #[Route('/api/ai-mock/simulate',methods:['POST'])]
    public function simulate(Request $r):JsonResponse{return $this->run($r,'ai.use',fn($s,$t,$a)=>$s->simulate($t,$a,$this->body($r)),201);}
    #[Route('/api/ai-mock/{kind}',methods:['GET','POST'],requirements:['kind'=>'knowledge|runs|analytics|handoffs'])]
    public function collection(Request $r,string $kind):JsonResponse {
        $write=$r->isMethod('POST');
        return $this->run($r,'ai.manage',function($s,$t)use($r,$kind,$write){
            if($write){if($kind!=='knowledge')throw new CrmFailure(405,'Read only');return $s->create($t,$this->body($r));}
            return match($kind){'knowledge'=>['items'=>$s->knowledge($t)],'runs'=>['items'=>$s->runs($t)],'analytics'=>$s->analytics($t),'handoffs'=>['items'=>$s->handoffs($t)]};
        },$write?201:200);
    }
    #[Route('/api/ai-mock/knowledge/{id}',methods:['PATCH'],requirements:['id'=>'[0-9]{1,20}'])]
    public function publish(Request $r,string $id):JsonResponse{return $this->run($r,'ai.manage',fn($s,$t)=>$s->publish($t,$id,$this->body($r)));}
    #[Route('/api/ai-mock/handoffs/{id}/resolve',methods:['POST'],requirements:['id'=>'[0-9]{1,20}'])]
    public function resolve(Request $r,string $id):JsonResponse{return $this->run($r,'ai.manage',function($s,$t,$a)use($r,$id){if($this->body($r)!==[])throw new CrmFailure(400,'Empty object expected');return $s->resolve($t,$a,$id);});}
}
