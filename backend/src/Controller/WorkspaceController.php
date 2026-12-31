<?php
declare(strict_types=1);
namespace App\Controller;
use App\Database\Connection;
use App\Security\AuthService;
use App\Repository\CrmCoreRepository;
use App\Repository\CrmFailure;
use PDO;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
final class WorkspaceController {
    #[Route('/',methods:['GET'])]
    public function home():\Symfony\Component\HttpFoundation\RedirectResponse { return new \Symfony\Component\HttpFoundation\RedirectResponse('/workspace.html'); }
    private function run(Request $r,callable $fn):JsonResponse {
        try{
            $db=Connection::open();$auth=new AuthService($db);$a=$auth->actor($r->headers->get('Authorization',''));
            if(!$a)throw new CrmFailure(401,'Unauthorized');
            if($a['role']!=='staff')throw new CrmFailure(403,'Forbidden');
            return new JsonResponse($fn($db,$auth,$a),200,['Cache-Control'=>'no-store']);
        }catch(CrmFailure $e){return new JsonResponse(['error'=>$e->getMessage()],$e->status,['Cache-Control'=>'no-store']);}
    }
    private function rows(PDO $db,string $sql,array $params):array {
        $q=$db->prepare($sql);$q->execute($params);
        return array_map(function($r){foreach(['id','customer_id','campaign_id','resource_id'] as $key)if(isset($r[$key]))$r[$key]=(string)$r[$key];return $r;},$q->fetchAll(PDO::FETCH_ASSOC));
    }
    #[Route('/api/workspace/customer/{id}',methods:['GET'],requirements:['id'=>'[1-9][0-9]{0,19}'])]
    public function customer(Request $r,string $id):JsonResponse {
        return $this->run($r,function($db,$auth,$a)use($id){
            if(!$auth->permits($a,'crm.read'))throw new CrmFailure(403,'Forbidden');
            $t=(string)$a['tenant_id'];$result=(new CrmCoreRepository($db))->customer360($t,$id);
            if($auth->permits($a,'inbox.manage'))$result['inbox']=$this->rows($db,'SELECT c.id,s.channel,s.status FROM conversations c JOIN sandbox_threads s ON s.tenant_id=c.tenant_id AND s.conversation_id=c.id WHERE c.tenant_id=? AND c.customer_id=? ORDER BY c.id DESC LIMIT 50',[$t,$id]);
            if($auth->permits($a,'commerce.manage'))$result['orders']=$this->rows($db,'SELECT o.id,o.total,o.status FROM sales_orders o JOIN sandbox_orders s ON s.tenant_id=o.tenant_id AND s.order_id=o.id WHERE o.tenant_id=? AND o.customer_id=? ORDER BY o.id DESC LIMIT 50',[$t,$id]);
            if($auth->permits($a,'marketing.manage'))$result['journeys']=$this->rows($db,'SELECT j.id,j.campaign_id,c.name,j.state,j.due_at FROM marketing_journeys j JOIN campaigns c ON c.tenant_id=j.tenant_id AND c.id=j.campaign_id WHERE j.tenant_id=? AND j.customer_id=? ORDER BY j.id DESC LIMIT 50',[$t,$id]);
            return $result;
        });
    }
    #[Route('/api/workspace/search',methods:['GET'])]
    public function search(Request $r):JsonResponse {
        return $this->run($r,function($db,$auth,$a)use($r){
            if(!$auth->permits($a,'crm.read'))throw new CrmFailure(403,'Forbidden');
            $term=trim($r->query->get('q',''));if(strlen($term)<2||strlen($term)>120)throw new CrmFailure(400,'Search requires 2–120 bytes');
            $like='%'.strtr($term,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';$t=(string)$a['tenant_id'];
            return ['customers'=>$this->rows($db,"SELECT c.id,p.full_name,c.email FROM customers c LEFT JOIN customer_profiles p ON p.tenant_id=c.tenant_id AND p.customer_id=c.id WHERE c.tenant_id=? AND (p.full_name LIKE ? ESCAPE '!' OR c.email LIKE ? ESCAPE '!') ORDER BY c.id DESC LIMIT 20",[$t,$like,$like]),
                'leads'=>$this->rows($db,"SELECT id,name,status,customer_id FROM leads WHERE tenant_id=? AND name LIKE ? ESCAPE '!' ORDER BY id DESC LIMIT 20",[$t,$like])];
        });
    }
    #[Route('/api/workspace/dashboard',methods:['GET'])]
    public function dashboard(Request $r):JsonResponse {
        return $this->run($r,function($db,$auth,$a){
            $t=(string)$a['tenant_id'];$result=[];
            if($auth->permits($a,'crm.read'))$result['crm']=(new CrmCoreRepository($db))->dashboard($t);
            $queries=['inbox.manage'=>['open_threads',"SELECT COUNT(*) AS total FROM sandbox_threads WHERE tenant_id=? AND status='open'"],'commerce.manage'=>['sandbox_orders',"SELECT COUNT(*) AS total FROM sandbox_orders WHERE tenant_id=?"],'marketing.manage'=>['pending_journeys',"SELECT COUNT(*) AS total FROM marketing_journeys WHERE tenant_id=? AND state='pending'"],'ai.manage'=>['ai_handoffs',"SELECT COUNT(*) AS total FROM ai_handoffs WHERE tenant_id=? AND status='pending'"],'privacy.manage'=>['privacy_requests',"SELECT COUNT(*) AS total FROM privacy_requests WHERE tenant_id=? AND status<>'closed'"]];
            foreach($queries as $permission=>[$key,$sql])if($auth->permits($a,$permission))$result[$key]=(int)$this->rows($db,$sql,[$t])[0]['total'];
            return $result;
        });
    }
}
