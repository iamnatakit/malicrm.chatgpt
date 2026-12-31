'use strict';
const $=id=>document.getElementById(id);let token='';
async function api(path,method='GET',body){
 const headers={'Accept':'application/json'};if(token)headers.Authorization='Bearer '+token;if(body!==undefined)headers['Content-Type']='application/json';
 const response=await MaliWorkspace.request(path,{method,headers,body:body===undefined?undefined:JSON.stringify(body),cache:'no-store'});
 const data=await response.json();if(!response.ok)throw Error(data.error||'Request failed');return data;
}
async function work(fn){try{$('status').textContent='';$('result').textContent=JSON.stringify(await fn(),null,2);}catch(e){$('status').textContent=e.message;$('result').textContent='';}}
function customer(){const id=$('customer').value;if(!/^[1-9][0-9]{0,19}$/.test(id))throw Error('กรอก Customer ID');return '/api/privacy/customers/'+id;}
$('login').onsubmit=async e=>{e.preventDefault();const form=e.currentTarget;try{token=(await api('/api/auth/login','POST',Object.fromEntries(new FormData(form)))).token;form.reset();$('loginPanel').hidden=true;$('workspace').hidden=false;$('logout').hidden=false;$('status').textContent='';}catch(err){$('status').textContent=err.message;}};
$('logout').onclick=async()=>{try{await api('/api/auth/logout','POST');}finally{token='';$('workspace').hidden=true;$('logout').hidden=true;$('loginPanel').hidden=false;$('result').textContent='';$('status').textContent='';}};
$('consent').onclick=()=>work(()=>api(customer()+'/consent'));
$('grant').onclick=()=>work(()=>api(customer()+'/consent','POST',{granted:true}));
$('withdraw').onclick=()=>work(()=>api(customer()+'/consent','POST',{granted:false}));
$('requests').onclick=()=>work(()=>api(customer()+'/requests'));
$('request').onsubmit=e=>{e.preventDefault();const b=Object.fromEntries(new FormData(e.currentTarget));work(()=>api(customer()+'/requests','POST',b));};
$('review').onsubmit=e=>{e.preventDefault();const b=Object.fromEntries(new FormData(e.currentTarget));work(()=>api('/api/privacy/requests/'+encodeURIComponent(b.id),'PATCH',{status:b.status}));};
$('ops').onclick=()=>work(()=>api('/api/ops/overview'));

MaliWorkspace.bootstrap('privacy.manage|ops.read|customer',async p=>{token='workspace';$('loginPanel').hidden=true;$('workspace').hidden=false;$('logout').hidden=false;if(p.customer_id)$('customer').value=p.customer_id;});
