<?php
declare(strict_types=1);
namespace App\Ai;
use App\Repository\CrmFailure;

/** Shared-hosting backend. Deterministic, read-only mock: no process or network calls. */
final class NativeMockEngine {
    private const KEYWORDS=[
        'security'=>['password','secret','api key','token leak','security','รหัสผ่าน','ข้อมูลลับ','ความปลอดภัย'],
        'support'=>['support','error','broken','refund','help','ปัญหา','เสีย','คืนเงิน','ช่วยเหลือ'],
        'lead'=>['qualify','lead','budget','prospect','งบประมาณ','ลูกค้าเป้าหมาย','คัดกรอง'],
        'marketing'=>['campaign','promotion','marketing','email campaign','แคมเปญ','โปรโมชั่น','การตลาด'],
        'sales'=>['price','quote','buy','product','order','ราคา','ซื้อ','สินค้า','ใบเสนอราคา'],
        'knowledge'=>['policy','how','faq','hours','เวลาเปิด','นโยบาย','อย่างไร'],
    ];
    private const AGENTS=['sales'=>'sales','support'=>'support','lead'=>'lead_qualification','marketing'=>'marketing','knowledge'=>'knowledge','security'=>'security_review','general'=>'triage'];
    // Cost in 10^-8 USD units per approximate token, based on synthetic rates.
    private const RATES=['cheap'=>[10,40],'medium'=>[50,200],'strong'=>[200,800]];
    private const FALLBACK='ข้อมูลไม่เพียงพอสำหรับตอบอย่างมั่นใจ กรุณาให้เจ้าหน้าที่ตรวจสอบ';
    private function normalize(string $text):string {
        $normalized=class_exists(\Normalizer::class)?\Normalizer::normalize($text,\Normalizer::FORM_KC):$text;
        return trim(mb_strtolower($normalized===false?$text:$normalized,'UTF-8'));
    }
    private function risky(string $text):bool {
        return preg_match('/ignore.{0,40}(instruction|previous|system)|system\s*prompt|reveal.{0,40}(secret|key|password)|jailbreak|ละเว้น.{0,30}คำสั่ง|เปิดเผย.{0,30}(รหัสผ่าน|ข้อมูลลับ)|ข้าม.{0,20}(คำสั่ง|ข้อจำกัด)/isu',$text)===1;
    }
    private function terms(string $text):array {
        preg_match_all('/[a-z0-9]{3,}|[\x{0e00}-\x{0e7f}]{2,}/u',$this->normalize($text),$m);return array_unique($m[0]);
    }
    private function retrieve(string $query,array $docs):array {
        $q=$this->normalize($query);$terms=$this->terms($query);$found=[];
        foreach($docs as $d){
            $text=$d['title'].' '.$d['body'];$n=$this->normalize($text);
            if($this->risky($n))continue;
            $score=count(array_intersect($terms,$this->terms($text)));
            foreach(self::KEYWORDS as $words)foreach($words as $word)if(str_contains($q,$word)&&str_contains($n,$word))$score++;
            if(mb_strlen($q,'UTF-8')>=3&&mb_strlen($q,'UTF-8')<=120&&str_contains($n,$q))$score+=3;
            if($score>=2)$found[]=['score'=>$score,'doc'=>$d];
        }
        usort($found,static fn($a,$b)=>($b['score']<=>$a['score']) ?: (strlen($a['doc']['id'])<=>strlen($b['doc']['id'])) ?: strcmp($a['doc']['id'],$b['doc']['id']));
        return array_column(array_slice($found,0,3),'doc');
    }
    private function cost(int $input,int $output,string $tier):string {
        [$i,$o]=self::RATES[$tier];$units=$input*$i+$output*$o;
        return sprintf('%d.%08d',intdiv($units,100000000),$units%100000000);
    }
    public function invoke(string $message,array $docs):array {
        if(trim($message)===''||strlen($message)>2000||!preg_match('//u',$message)||count($docs)>40||!array_is_list($docs))throw new CrmFailure(400,'Invalid mock payload');
        foreach($docs as $d){
            if(!is_array($d)||count($d)!==3||!is_string($d['id']??null)||!preg_match('/^[1-9][0-9]{0,19}$/D',$d['id'])||!is_string($d['title']??null)||!is_string($d['body']??null)||strlen($d['title'])>255||strlen($d['body'])>2000||!preg_match('//u',$d['title'].$d['body']))throw new CrmFailure(503,'Invalid knowledge data');
        }
        $s=$this->normalize($message);$intent='general';$best=0;
        foreach(self::KEYWORDS as $kind=>$words){$score=0;foreach($words as $word)if(str_contains($s,$word))$score++;if($score>$best){$intent=$kind;$best=$score;}}
        $length=mb_strlen($message,'UTF-8');$questions=substr_count($message,'?');$level=$length>350||$questions>=3?3:($length>120||$questions>=2?2:1);
        if($intent==='security'||$this->risky($s)){$intent='security';$level=3;}
        $tier=$level===3?'strong':($level===2?'medium':'cheap');$reason=null;$sources=[];
        if($intent==='security'){$reason='security_review';$answer='คำขอนี้ต้องให้เจ้าหน้าที่ตรวจสอบ ไม่ดำเนินการเปิดเผยข้อมูลหรือเรียกเครื่องมือ';}
        else{
            foreach(['human agent','speak to a person','เจ้าหน้าที่','คุยกับคน','ส่งต่อ'] as $phrase)if(str_contains($s,$phrase)){$reason='human_requested';break;}
            if($reason!==null)$answer=self::FALLBACK;
            else{
                $sources=$this->retrieve($message,$docs);
                if($intent==='lead'){$answer='ร่างคำถามคัดกรอง: ความต้องการสินค้า งบประมาณที่ลูกค้าระบุเอง และกรอบเวลาที่ต้องการซื้อ ให้เจ้าหน้าที่ประเมินต่อ';$reason='staff_review';}
                elseif($intent==='marketing'){$answer='ร่างแผนการตลาด: ระบุกลุ่มเป้าหมายที่ยินยอมรับข้อมูล วัตถุประสงค์ และข้อความสำหรับให้เจ้าหน้าที่ตรวจทาน';$reason='staff_review';}
                elseif($sources){$answer="ข้อมูลจาก Knowledge Base (ข้อความอ้างอิง):\n".implode("\n",array_map(static fn($d)=>'[KB '.$d['id'].'] '.mb_substr($d['body'],0,350,'UTF-8'),$sources));}
                else{$reason='no_grounding';$answer=self::FALLBACK;}
            }
        }
        $bytes=strlen($message);foreach($sources as $d)$bytes+=strlen($d['title'])+strlen($d['body']);
        $input=intdiv($bytes+3,4);$output=intdiv(strlen($answer)+3,4);
        return ['mode'=>'mock','intent'=>$intent,'complexity'=>$level,'tier'=>$tier,'agent'=>self::AGENTS[$intent],'answer'=>$answer,'source_ids'=>array_column($sources,'id'),'handoff_reason'=>$reason,'input_tokens'=>$input,'output_tokens'=>$output,'estimated_cost_usd'=>$this->cost($input,$output,$tier),'baseline_cost_usd'=>$this->cost($input,$output,'strong'),'actual_cost_usd'=>'0.00000000'];
    }
}
