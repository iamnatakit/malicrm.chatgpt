"""Private HTTP adapter; never expose outside the trusted backend network."""
import hmac
import json
import os
from http.server import BaseHTTPRequestHandler, HTTPServer
from agent_engine import simulate
class Handler(BaseHTTPRequestHandler):
    def log_message(self,*args):
        pass  # Do not log prompts, authorization or tenant knowledge.
    def result(self,status,data):
        payload=json.dumps(data,ensure_ascii=False).encode()
        self.send_response(status);self.send_header("Content-Type","application/json");self.send_header("Cache-Control","no-store");self.send_header("Content-Length",str(len(payload)));self.end_headers();self.wfile.write(payload)
    def do_POST(self):
        if self.path!="/simulate":return self.result(404,{"error":"not found"})
        key=os.environ.get("AI_MOCK_INTERNAL_KEY","")
        if len(key)<32:return self.result(503,{"error":"mock disabled"})
        if not hmac.compare_digest(self.headers.get("Authorization","").encode(),("Bearer "+key).encode()):return self.result(401,{"error":"unauthorized"})
        try:
            n=int(self.headers.get("Content-Length","0"))
            if not 1<=n<=262144:return self.result(413,{"error":"invalid size"})
            self.connection.settimeout(3)
            p=json.loads(self.rfile.read(n))
            if not isinstance(p,dict) or set(p)!={"message","documents"}:raise ValueError()
            data=simulate(p["message"],p["documents"])
        except (ValueError,UnicodeError,TimeoutError,TypeError,KeyError):
            return self.result(400,{"error":"invalid payload"})
        return self.result(200,data)
if __name__=="__main__":
    HTTPServer((os.environ.get("AI_MOCK_BIND","127.0.0.1"),int(os.environ.get("AI_MOCK_PORT","8090"))),Handler).serve_forever()
