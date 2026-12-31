'use strict';
/* Same-origin HttpOnly cookie; no credentials in local/sessionStorage or URLs. */
window.MaliWorkspace=(()=>{
 const nav=[
 ['dashboard','ภาพรวม','/workspace.html','always'],['crm','ลูกค้าและการขาย','/crm.html','crm.read'],
 ['marketing','Marketing','/marketing.html','marketing.manage'],['inbox','Unified Inbox','/sandbox.html?scope=inbox','inbox.manage'],
 ['commerce','Commerce','/sandbox.html?scope=commerce','commerce.manage'],['ai','AI Studio','/ai.html','ai.use|ai.manage'],
 ['workflow','Workflow','/workflows.html','workflow.read'],['mail','Mail Monitoring','/mail-monitoring.html','mail.read'],
 ['admin','จัดการผู้ใช้','/admin.html','users.manage'],['billing','Billing','/saas.html?mode=tenant','billing.read'],
 ['platform','Super Admin','/saas.html?mode=platform','platform'],['enterprise','Privacy & Operations','/enterprise.html','privacy.manage|ops.read|customer'],
 ['portal','Customer Portal','/portal.html','portal'],['web','Web Chat','/sandbox.html?scope=web','chat']
 ];
 let profile=null;
 const element=(tag,text)=>{const e=document.createElement(tag);if(text!==undefined)e.textContent=text;return e;};
 function allowed(rule,p=profile){return !!p&&rule.split('|').some(k=>k==='always'||(k==='platform'&&p.platform_admin)||(k==='portal'&&p.customer_portal)||(k==='chat'&&p.customer_chat)||(k==='customer'&&p.role==='customer')||p.permissions.includes(k));}
 const params=new URLSearchParams(location.search);
 function choice(name,options,fallback){const v=params.get(name);return options.includes(v)?v:fallback;}
 function render(p){
  profile=p;document.querySelector('#globalWorkspaceNav')?.remove();document.body.classList.toggle('workspace-shell',!!p);
  if(!p)return;
  const aside=element('aside');aside.id='globalWorkspaceNav';aside.setAttribute('aria-label','เมนูหลัก');
  const brand=element('a','MALI CRM');brand.className='workspace-brand';brand.href='/workspace.html';aside.append(brand,element('small',p.tenant_name),element('small',p.email));
  const toggle=element('button','เมนู');toggle.className='workspace-toggle';toggle.type='button';toggle.setAttribute('aria-expanded','false');
  const list=element('nav');list.className='workspace-nav';
  toggle.onclick=()=>{const open=aside.classList.toggle('workspace-open');toggle.setAttribute('aria-expanded',String(open));};
  aside.append(toggle,list);
  const pathname=location.pathname;
  for(const [key,label,path,rule] of nav){if(!allowed(rule,p))continue;const a=element('a',label);a.href=path;const u=new URL(path,location.origin);if(pathname===u.pathname&&(!u.search||(u.searchParams.has('scope')&&u.searchParams.get('scope')===params.get('scope'))||(u.searchParams.has('mode')&&u.searchParams.get('mode')===params.get('mode'))))a.setAttribute('aria-current','page');list.append(a);}
  const settings=element('a','บัญชีและความปลอดภัย');settings.href='/workspace.html#account';list.append(settings);
  const out=element('button','ออกจากระบบ');out.type='button';out.className='workspace-logout';out.onclick=async()=>{try{const r=await request('/api/auth/logout',{method:'POST'});if(!r.ok)throw Error();location.replace('/workspace.html');}catch{out.textContent='ออกจากระบบไม่สำเร็จ — ลองอีกครั้ง';}};aside.append(out);
  document.body.prepend(aside);
 }
 async function request(path,opts={}){
  if(typeof path!=='string'||!path.startsWith('/api/')||path.startsWith('//'))throw Error('Invalid API path');
  const headers=new Headers(opts.headers||{});headers.set('X-Mali-Workspace','1');if(headers.get('Authorization')==='Bearer workspace')headers.delete('Authorization');
  const login=path==='/api/auth/login';const res=await fetch(login?'/api/auth/workspace/login':path,{...opts,headers,credentials:'same-origin',cache:'no-store',redirect:'error'});
  if(login&&res.ok){await session();return new Response(JSON.stringify({ok:true,token:'workspace'}),{status:200,headers:{'Content-Type':'application/json'}});}
  if(res.status===401&&path!=='/api/auth/session')render(null);
  if(path==='/api/auth/logout'&&res.ok)render(null);
  return res;
 }
 async function session(){const r=await request('/api/auth/session');if(!r.ok){render(null);return null;}const p=await r.json();render(p);return p;}
 function showAccessDenied(){const lp=document.getElementById('loginPanel');if(lp)lp.hidden=true;const work=document.getElementById('workspace');if(work)work.hidden=true;const s=(document.getElementById('workspaceStatus')||document.getElementById('status'));if(s)s.textContent='บัญชีนี้ไม่มีสิทธิ์ในโมดูลนี้ กรุณาเลือกเมนูที่ได้รับอนุญาต';}
 async function bootstrap(rule,init){try{const p=await session();if(!p)return;if(!allowed(rule,p)){showAccessDenied();return;}await init(p);}catch(e){const s=(document.getElementById('workspaceStatus')||document.getElementById('status'));if(s)s.textContent='ไม่สามารถเปิด Workspace: '+e.message;}}
 window.addEventListener('pageshow',e=>{if(e.persisted)location.reload();});
 return {request,session,bootstrap,allowed,choice,profile:()=>profile};
})();
