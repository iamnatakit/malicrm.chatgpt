"""Read-only, deterministic mock engine. No provider SDK, tools or network requests."""
import math
import re
import unicodedata
from decimal import Decimal
from cost import estimate_cost
from router import route

KEYWORDS = {
    "security": ("password", "secret", "api key", "token leak", "security", "รหัสผ่าน", "ข้อมูลลับ", "ความปลอดภัย"),
    "support": ("support", "error", "broken", "refund", "help", "ปัญหา", "เสีย", "คืนเงิน", "ช่วยเหลือ"),
    "lead": ("qualify", "lead", "budget", "prospect", "งบประมาณ", "ลูกค้าเป้าหมาย", "คัดกรอง"),
    "marketing": ("campaign", "promotion", "marketing", "email campaign", "แคมเปญ", "โปรโมชั่น", "การตลาด"),
    "sales": ("price", "quote", "buy", "product", "order", "ราคา", "ซื้อ", "สินค้า", "ใบเสนอราคา"),
    "knowledge": ("policy", "how", "faq", "hours", "เวลาเปิด", "นโยบาย", "อย่างไร"),
}
UNTRUSTED = re.compile(r"ignore.{0,40}(instruction|previous|system)|system\s*prompt|reveal.{0,40}(secret|key|password)|jailbreak|ละเว้น.{0,30}คำสั่ง|เปิดเผย.{0,30}(รหัสผ่าน|ข้อมูลลับ)|ข้าม.{0,20}(คำสั่ง|ข้อจำกัด)", re.I | re.S)
HUMAN = ("human agent", "speak to a person", "เจ้าหน้าที่", "คุยกับคน", "ส่งต่อ")
RATES = {"cheap": ("0.10", "0.40"), "medium": ("0.50", "2.00"), "strong": ("2.00", "8.00")}
FALLBACK = "ข้อมูลไม่เพียงพอสำหรับตอบอย่างมั่นใจ กรุณาให้เจ้าหน้าที่ตรวจสอบ"
def normalize(s):
    return unicodedata.normalize("NFKC", s).casefold().strip()
def terms(s):
    return set(re.findall(r"[a-z0-9]{3,}|[\u0e00-\u0e7f]{2,}", normalize(s)))
def classify(message):
    s = normalize(message)
    scores = {k:sum(x in s for x in words) for k,words in KEYWORDS.items()}
    best = max(scores, key=scores.get)
    return best if scores[best] else "general"
def complexity(message):
    n = len(message)
    return 3 if n > 350 or message.count("?") >= 3 else 2 if n > 120 or message.count("?") >= 2 else 1
def retrieve(message, documents):
    q = terms(message)
    found = []
    for d in documents:
        content = d["title"]+" "+d["body"]
        if UNTRUSTED.search(normalize(content)):
            continue
        score = len(q & terms(content))
        # Thai whitespace is often absent: also compare explicit domain phrases and full short query.
        normalized = normalize(content)
        score += sum(1 for words in KEYWORDS.values() for k in words if k in normalize(message) and k in normalized)
        if 3 <= len(normalize(message)) <= 120 and normalize(message) in normalized:
            score += 3
        if score >= 2:
            found.append((score,d))
    found.sort(key=lambda x:(-x[0],int(x[1]["id"])))
    return [d for _,d in found[:3]]
def simulate(message, documents):
    if not isinstance(message,str) or not message.strip() or len(message.encode("utf-8")) > 2000:
        raise ValueError("invalid message")
    if not isinstance(documents,list) or len(documents)>40:
        raise ValueError("invalid documents")
    for d in documents:
        if not isinstance(d,dict) or set(d)!={"id","title","body"} or not all(isinstance(v,str) for v in d.values()) or not re.fullmatch(r"[1-9][0-9]{0,19}",d["id"]) or len(d["title"].encode())>255 or len(d["body"].encode())>2000:
            raise ValueError("invalid document")
    s=normalize(message);intent=classify(message);level=complexity(message)
    if intent=="security" or UNTRUSTED.search(s):
        intent="security";level=3
    tier=route(intent,level)
    sources=[];reason=None
    if intent=="security":
        reason="security_review";answer="คำขอนี้ต้องให้เจ้าหน้าที่ตรวจสอบ ไม่ดำเนินการเปิดเผยข้อมูลหรือเรียกเครื่องมือ"
    elif any(x in s for x in HUMAN):
        reason="human_requested";answer=FALLBACK
    else:
        sources=retrieve(message,documents)
        if intent in ("lead","marketing"):
            if intent=="lead":
                answer="ร่างคำถามคัดกรอง: ความต้องการสินค้า งบประมาณที่ลูกค้าระบุเอง และกรอบเวลาที่ต้องการซื้อ ให้เจ้าหน้าที่ประเมินต่อ"
            else:
                answer="ร่างแผนการตลาด: ระบุกลุ่มเป้าหมายที่ยินยอมรับข้อมูล วัตถุประสงค์ และข้อความสำหรับให้เจ้าหน้าที่ตรวจทาน"
            reason="staff_review"
        elif sources:
            answer="ข้อมูลจาก Knowledge Base (ข้อความอ้างอิง):\n"+ "\n".join("[KB "+d["id"]+"] "+d["body"][:350] for d in sources)
        else:
            reason="no_grounding";answer=FALLBACK
    # Simulated token approximation, NOT tokenizer output or provider billing.
    input_tokens=math.ceil((len(message.encode())+sum(len(d["body"].encode())+len(d["title"].encode()) for d in sources))/4)
    output_tokens=math.ceil(len(answer.encode())/4)
    est=estimate_cost(input_tokens,output_tokens,*map(Decimal,RATES[tier]))
    baseline=estimate_cost(input_tokens,output_tokens,*map(Decimal,RATES["strong"]))
    return {"mode":"mock","intent":intent,"complexity":level,"tier":tier,"agent":{"sales":"sales","support":"support","lead":"lead_qualification","marketing":"marketing","knowledge":"knowledge","security":"security_review","general":"triage"}[intent],
            "answer":answer,"source_ids":[d["id"] for d in sources],"handoff_reason":reason,"input_tokens":input_tokens,"output_tokens":output_tokens,
            "estimated_cost_usd":format(est.quantize(Decimal("0.00000001")),"f"),"baseline_cost_usd":format(baseline.quantize(Decimal("0.00000001")),"f"),"actual_cost_usd":"0.00000000"}
