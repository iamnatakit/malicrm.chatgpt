<?php
declare(strict_types=1);
namespace App\Controller;
use App\Database\Connection;
use App\Repository\CrmCoreRepository;
use App\Repository\CrmFailure;
use App\Repository\SandboxRepository;
use App\Security\AuthService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class SandboxController {
    private function body(Request $r):array {
        if(strlen($r->getContent())>65536)throw new CrmFailure(413,'Payload too large');
        try{$obj=json_decode($r->getContent(),false,32,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new CrmFailure(400,'Invalid JSON');}
        if(!$obj instanceof \stdClass)throw new CrmFailure(400,'Expected JSON object');
        return json_decode($r->getContent(),true,32,JSON_THROW_ON_ERROR);
    }
    private function response(callable $f,int $status=200):JsonResponse {
        $h=['Cache-Control'=>'no-store'];try{return new JsonResponse($f(),$status,$h);}catch(CrmFailure $e){return new JsonResponse(['error'=>$e->getMessage()],$e->status,$h);}
    }
    private function run(Request $r,string $permission,callable $f,int $status=200):JsonResponse {
        return $this->response(function()use($r,$permission,$f){
            $db=Connection::open();$auth=new AuthService($db);$a=$auth->actor($r->headers->get('Authorization',''));
            if(!$a)throw new CrmFailure(401,'Unauthorized');
            if($permission==='customer'){if($a['role']!=='customer'||$a['customer_id']===null||!(new \App\Saas\Policy($db))->allowed((string)$a['tenant_id'],'inbox'))throw new CrmFailure(403,'Forbidden');}
            elseif(!$auth->permits($a,$permission))throw new CrmFailure(403,'Forbidden');
            return $f(new SandboxRepository($db),(string)$a['tenant_id'],(string)$a['id'],$permission==='customer'?(string)$a['customer_id']:null);
        },$status);
    }
    #[Route('/api/sandbox/{scope}/threads',methods:['GET','POST'],requirements:['scope'=>'inbox|web'])]
    public function threads(Request $r,string $scope):JsonResponse {
        $write=$r->isMethod('POST');return $this->run($r,$scope==='web'?'customer':'inbox.manage',fn($s,$t,$a,$own)=>$write?$s->open($t,$a,$own,$this->body($r)):['items'=>$s->threads($t,$own)],$write?201:200);
    }
    #[Route('/api/sandbox/{scope}/threads/{id}/messages',methods:['GET','POST'],requirements:['scope'=>'inbox|web','id'=>'[0-9]{1,20}'])]
    public function messages(Request $r,string $scope,string $id):JsonResponse {
        $write=$r->isMethod('POST');return $this->run($r,$scope==='web'?'customer':'inbox.manage',fn($s,$t,$a,$own)=>$write?$s->message($t,$a,$id,$own,$this->body($r)):$s->messages($t,$id,$own,$r->query->get('after','0')),$write?201:200);
    }
    #[Route('/api/sandbox/inbox/threads/{id}',methods:['PATCH'],requirements:['id'=>'[0-9]{1,20}'])]
    public function thread(Request $r,string $id):JsonResponse {return $this->run($r,'inbox.manage',fn($s,$t,$a)=>$s->changeThread($t,$a,$id,$this->body($r)));}
    #[Route('/api/sandbox/inbox/simulate/{channel}',methods:['POST'],requirements:['channel'=>'line|facebook'])]
    public function simulate(Request $r,string $channel):JsonResponse {return $this->run($r,'inbox.manage',fn($s,$t)=>$s->ingest($t,$channel,$this->body($r)));}
    #[Route('/api/sandbox/webhooks/{tenant}/{channel}',methods:['POST'],requirements:['tenant'=>'[0-9]{1,20}','channel'=>'line|facebook'])]
    public function webhook(Request $r,string $tenant,string $channel):JsonResponse {
        return $this->response(function()use($r,$tenant,$channel){
            if(getenv('MALI_SANDBOX_WEBHOOK_ENABLED')!=='1')throw new CrmFailure(404,'Webhook disabled');
            CrmCoreRepository::id($tenant);if(!in_array($channel,['line','facebook'],true))throw new CrmFailure(404,'Unknown channel');
            $raw=$r->getContent();if(strlen($raw)>65536)throw new CrmFailure(413,'Payload too large');
            $keys=json_decode((string)getenv('MALI_SANDBOX_WEBHOOK_KEYS'),true);$key=$keys[$tenant.':'.$channel]??null;
            $ts=$r->headers->get('X-Mali-Timestamp','');$sig=$r->headers->get('X-Mali-Signature','');
            if(!is_string($key)||strlen($key)<32||!preg_match('/^[0-9]{10}$/D',$ts)||abs(time()-(int)$ts)>300||!preg_match('/^[a-f0-9]{64}$/D',$sig)||!hash_equals(hash_hmac('sha256',$tenant."\n".$channel."\n".$ts."\n".$raw,$key),$sig))throw new CrmFailure(401,'Invalid signature');
            $db=Connection::open();(new \App\Saas\Policy($db))->requireFeature($tenant,'inbox');return (new SandboxRepository($db))->ingest($tenant,$channel,$this->body($r));
        });
    }
    #[Route('/api/sandbox/commerce/{kind}',methods:['GET','POST'],requirements:['kind'=>'products|orders|analytics'])]
    public function commerce(Request $r,string $kind):JsonResponse {
        $write=$r->isMethod('POST');return $this->run($r,'commerce.manage',function($s,$t,$a)use($r,$kind,$write){
            if(!$write)return ['items'=>match($kind){'products'=>$s->products($t),'orders'=>$s->orders($t),'analytics'=>$s->analytics($t)},'mode'=>'sandbox'];
            return match($kind){'products'=>$s->product($t,$a,null,$this->body($r)),'orders'=>$s->order($t,$a,$this->body($r)),default=>throw new CrmFailure(405,'Read only')};
        },$write?201:200);
    }
    #[Route('/api/sandbox/commerce/{kind}/{id}',methods:['PATCH'],requirements:['kind'=>'products|orders','id'=>'[0-9]{1,20}'])]
    public function change(Request $r,string $kind,string $id):JsonResponse {return $this->run($r,'commerce.manage',fn($s,$t,$a)=>$kind==='products'?$s->product($t,$a,$id,$this->body($r)):$s->changeOrder($t,$a,$id,$this->body($r)));}
    #[Route('/api/sandbox/commerce/orders/{id}',methods:['GET'],requirements:['id'=>'[0-9]{1,20}'])]
    public function orderDetail(Request $r,string $id):JsonResponse {return $this->run($r,'commerce.manage',fn($s,$t)=>$s->orderDetail($t,$id));}
}
