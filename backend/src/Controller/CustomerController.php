<?php
declare(strict_types=1);
namespace App\Controller;
use App\Database\Connection;
use App\Security\AuthService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use PDO;
final class CustomerController {
    private function response(array $data,int $status=200):JsonResponse {return new JsonResponse($data,$status,['Cache-Control'=>'no-store']);}
    #[Route('/api/customers',methods:['GET','POST'])]
    public function customers(Request $r):JsonResponse {
        $db=Connection::open();$auth=new AuthService($db);$actor=$auth->actor($r->headers->get('Authorization',''));
        if(!$actor)return $this->response(['error'=>'unauthorized'],401);
        if(!$auth->permits($actor,$r->isMethod('GET')?'crm.read':'crm.write'))return $this->response(['error'=>'forbidden'],403);
        $tenant=$actor['tenant_id'];
        if($r->isMethod('GET')) {
            $after=$r->query->get('after','0');
            if(!is_string($after)||!preg_match('/^[0-9]{1,20}$/D',$after))return $this->response(['error'=>'invalid cursor'],400);
            $q=$db->prepare('SELECT c.id,c.email,p.full_name FROM customers c LEFT JOIN customer_profiles p ON p.tenant_id=c.tenant_id AND p.customer_id=c.id WHERE c.tenant_id=? AND c.id>? ORDER BY c.id LIMIT 100');
            $q->execute([$tenant,$after]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
            foreach($rows as &$row)$row['id']=(string)$row['id'];unset($row);
            return $this->response(['items'=>$rows,'next_cursor'=>count($rows)===100?(string)end($rows)['id']:null]);
        }
        $b=json_decode($r->getContent(),true);
        if(!is_array($b)||array_diff(array_keys($b),['email','full_name'])||!is_string($b['email']??null)||strlen($b['email'])>255||!filter_var($b['email'],FILTER_VALIDATE_EMAIL)||!is_string($b['full_name']??null)||trim($b['full_name'])===''||strlen($b['full_name'])>255)return $this->response(['error'=>'invalid input'],400);
        $db->beginTransaction();
        try {
            (new \App\Saas\Policy($db))->capacity((string)$tenant,'customer');
            $q=$db->prepare('INSERT INTO customers(tenant_id,email) VALUES (?,?)');$q->execute([$tenant,$b['email']]);$id=$db->lastInsertId();
            $q=$db->prepare('INSERT INTO customer_profiles(tenant_id,customer_id,full_name) VALUES (?,?,?)');$q->execute([$tenant,$id,$b['full_name']]);
            $db->commit();return $this->response(['id'=>$id],201);
        }catch(\PDOException $e){$db->rollBack();if(($e->errorInfo[1]??null)===1062)return $this->response(['error'=>'duplicate customer'],409);throw $e;}
        catch(\App\Repository\CrmFailure $e){$db->rollBack();return $this->response(['error'=>$e->getMessage()],$e->status);}
        catch(\Throwable $e){$db->rollBack();throw $e;}
    }
    #[Route('/api/customers/{id}',methods:['GET','PATCH'],requirements:['id'=>'[0-9]{1,20}'])]
    public function customer(Request $r,string $id):JsonResponse {
        $db=Connection::open();$auth=new AuthService($db);$actor=$auth->actor($r->headers->get('Authorization',''));
        if(!$actor)return $this->response(['error'=>'unauthorized'],401);
        if(!$auth->permits($actor,$r->isMethod('GET')?'crm.read':'crm.write'))return $this->response(['error'=>'forbidden'],403);
        $tenant=$actor['tenant_id'];
        if($r->isMethod('PATCH')){
            $b=json_decode($r->getContent(),true);
            if(!is_array($b)||array_diff(array_keys($b),['full_name'])||!is_string($b['full_name']??null)||trim($b['full_name'])===''||strlen($b['full_name'])>255)return $this->response(['error'=>'invalid input'],400);
            $q=$db->prepare('UPDATE customer_profiles SET full_name=? WHERE tenant_id=? AND customer_id=?');$q->execute([$b['full_name'],$tenant,$id]);
        }
        $q=$db->prepare('SELECT c.id,c.email,p.full_name FROM customers c JOIN customer_profiles p ON p.tenant_id=c.tenant_id AND p.customer_id=c.id WHERE c.tenant_id=? AND c.id=?');$q->execute([$tenant,$id]);
        $row=$q->fetch(PDO::FETCH_ASSOC);if($row)$row['id']=(string)$row['id'];return $this->response($row?:['error'=>'not found'],$row?200:404);
    }
}
