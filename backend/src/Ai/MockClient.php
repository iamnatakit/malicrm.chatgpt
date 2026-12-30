<?php
declare(strict_types=1);
namespace App\Ai;
use App\Repository\CrmFailure;
final class MockClient {
    public function invoke(string $message,array $docs):array {
        // PHP is the deployable default. Python is an explicit research-only adapter.
        $driver=getenv('AI_MOCK_DRIVER') ?: 'php';
        if($driver==='php')return (new NativeMockEngine())->invoke($message,$docs);
        if($driver!=='python-http')throw new CrmFailure(503,'Unsupported mock driver');
        $url=(string)getenv('AI_MOCK_URL');$key=(string)getenv('AI_MOCK_INTERNAL_KEY');
        // Operator-only endpoint. Never accept a URL or authorization from the request.
        if(!preg_match('#^http://(?:ai-service|127\.0\.0\.1):[0-9]{1,5}/simulate$#D',$url)||strlen($key)<32||preg_match('/[\r\n]/',$key))throw new CrmFailure(503,'Mock AI unavailable');
        $raw=json_encode(['message'=>$message,'documents'=>$docs],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        $ctx=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/json\r\nAuthorization: Bearer ".$key."\r\nConnection: close\r\n",'content'=>$raw,'timeout'=>4,'follow_location'=>0,'max_redirects'=>0,'ignore_errors'=>true]]);
        $f=@fopen($url,'rb',false,$ctx);if(!$f)throw new CrmFailure(503,'Mock AI unavailable');
        try{$meta=stream_get_meta_data($f);$data=stream_get_contents($f,32769);$end=stream_get_meta_data($f);}finally{fclose($f);}
        if(!str_contains($meta['wrapper_data'][0]??'',' 200 ')||!is_string($data)||strlen($data)>32768||($end['timed_out']??false))throw new CrmFailure(503,'Mock AI unavailable');
        try{$r=json_decode($data,true,16,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new CrmFailure(503,'Invalid mock response');}
        if(!is_array($r)||($r['mode']??null)!=='mock'||($r['actual_cost_usd']??null)!=='0.00000000'||!in_array($r['tier']??null,['cheap','medium','strong'],true)||!in_array($r['intent']??null,['sales','support','lead','marketing','knowledge','security','general'],true)||!in_array($r['agent']??null,['sales','support','lead_qualification','marketing','knowledge','security_review','triage'],true)||!in_array($r['complexity']??null,[1,2,3],true)||!is_string($r['answer']??null)||!is_array($r['source_ids']??null)||!array_key_exists('handoff_reason',$r)||!in_array($r['handoff_reason'],[null,'security_review','human_requested','staff_review','no_grounding'],true))throw new CrmFailure(503,'Invalid mock response');
        foreach(['input_tokens','output_tokens'] as $k)if(!is_int($r[$k]??null)||$r[$k]<0||$r[$k]>100000)throw new CrmFailure(503,'Invalid mock usage');
        foreach(['estimated_cost_usd','baseline_cost_usd'] as $k)if(!is_string($r[$k]??null)||!preg_match('/^[0-9]{1,8}\.[0-9]{8}$/D',$r[$k]))throw new CrmFailure(503,'Invalid mock cost');
        $allowed=array_column($docs,'id');foreach($r['source_ids'] as $id)if(!is_string($id)||!in_array($id,$allowed,true))throw new CrmFailure(503,'Invalid mock citations');
        return array_intersect_key($r,array_flip(['mode','intent','agent','complexity','tier','answer','source_ids','handoff_reason','input_tokens','output_tokens','estimated_cost_usd','baseline_cost_usd','actual_cost_usd']));
    }
}
