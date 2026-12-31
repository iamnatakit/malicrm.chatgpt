<?php
declare(strict_types=1);
namespace App\Controller;
use App\Database\Connection;
use App\Marketing\Simulation;
use App\Marketing\WorkflowScheduler;
use App\Repository\CrmFailure;
use App\Security\AuthService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class MarketingStudioController {
    private function body(Request $r):array {
        if(strlen($r->getContent())>32768)throw new CrmFailure(413,'Payload too large');
        try{$b=json_decode($r->getContent(),false,32,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new CrmFailure(400,'Invalid JSON');}
        if(!$b instanceof \stdClass)throw new CrmFailure(400,'Expected JSON object');
        return json_decode($r->getContent(),true,32,JSON_THROW_ON_ERROR);
    }
    private function run(Request $r,callable $f,int $status=200):JsonResponse {
        $h=['Cache-Control'=>'no-store'];
        try{
            $db=Connection::open();$auth=new AuthService($db);$a=$auth->actor($r->headers->get('Authorization',''));
            if(!$a)throw new CrmFailure(401,'Unauthorized');
            if(!$auth->permits($a,'marketing.manage'))throw new CrmFailure(403,'Forbidden');
            return new JsonResponse($f(new Simulation($db),(string)$a['tenant_id'],(string)$a['id'],$db),$status,$h);
        }catch(CrmFailure $e){return new JsonResponse(['error'=>$e->getMessage()],$e->status,$h);}
        catch(\InvalidArgumentException){return new JsonResponse(['error'=>'Invalid input'],400,$h);}
    }
    #[Route('/api/marketing-studio/{kind}',methods:['GET','POST'],requirements:['kind'=>'templates|segments|campaigns|analytics'])]
    public function collection(Request $r,string $kind):JsonResponse {
        $write=$r->isMethod('POST');
        return $this->run($r,function($s,$t,$a,$db)use($r,$kind,$write){
            if(!$write)return match($kind){'templates'=>['items'=>$s->templates($t)],'segments'=>['items'=>$s->segments($t)],'campaigns'=>['items'=>$s->campaigns($t)],'analytics'=>$s->analytics($t)};
            $b=$this->body($r);
            return match($kind){
                'templates'=>$s->template($t,$b),
                'campaigns'=>$s->create($t,$a,$b),
                'segments'=>$this->segment($db,$t,$b),
                default=>throw new CrmFailure(405,'Read only')
            };
        },$write?201:200);
    }
    private function segment(\PDO $db,string $t,array $b):array {
        if(array_diff(array_keys($b),['name','criteria'])||!is_string($b['name']??null)||!is_array($b['criteria']??null))throw new CrmFailure(400,'Invalid segment');
        return ['id'=>(new WorkflowScheduler($db))->saveSegment($t,$b['name'],$b['criteria'])];
    }
    #[Route('/api/marketing-studio/campaigns/{id}',methods:['GET','PATCH'],requirements:['id'=>'[0-9]{1,20}'])]
    public function resource(Request $r,string $id):JsonResponse {
        return $this->run($r,fn($s,$t,$a)=>$r->isMethod('GET')?$s->detail($t,$id):$s->status($t,$a,$id,$this->body($r)));
    }
    #[Route('/api/marketing-studio/campaigns/{id}/{action}',methods:['POST'],requirements:['id'=>'[0-9]{1,20}','action'=>'preview|enroll|tick|cancel'])]
    public function action(Request $r,string $id,string $action):JsonResponse {
        return $this->run($r,function($s,$t,$a)use($r,$id,$action){
            $b=$this->body($r);
            if($action==='cancel'){
                if(array_keys($b)!==['journey_id']||!is_string($b['journey_id']))throw new CrmFailure(400,'Journey ID required');
                return $s->cancel($t,$a,$id,$b['journey_id']);
            }
            if($b!==[])throw new CrmFailure(400,'Unexpected field');
            return match($action){'preview'=>$s->preview($t,$id),'enroll'=>$s->enroll($t,$a,$id),'tick'=>$s->tick($t,$a,$id)};
        });
    }
}
