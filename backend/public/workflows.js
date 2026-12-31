'use strict';

const el=id=>document.getElementById(id);
async function api(path,body){try{const r=await MaliWorkspace.request(path,{method:body===undefined?'GET':'POST',headers:{'Content-Type':'application/json'},body:body===undefined?undefined:JSON.stringify(body),cache:'no-store'});el('out').textContent=r.status+' '+JSON.stringify(await r.json(),null,2);}catch(e){el('out').textContent='Request failed';}}
el('refresh').onclick=()=>api('/api/workflow-admin/runs');
el('segments').onclick=()=>api('/api/workflow-admin/segments');
el('create').onclick=()=>{const criteria={};if(el('domain').value)criteria.email_domain=el('domain').value;if(el('won').value)criteria.has_won_deal=el('won').value==='true';api('/api/marketing/segments',{name:el('name').value,criteria});};
el('retry').onclick=()=>{if(confirm('Retry this dead run?'))api('/api/workflow-admin/retry',{run_id:el('run').value});};
el('cancel').onclick=()=>{if(confirm('Cancel future batches?'))api('/api/workflow-admin/cancel',{run_id:el('run').value});};

MaliWorkspace.bootstrap('workflow.read',async()=>{document.getElementById('loginPanel').hidden=true;document.getElementById('workspace').hidden=false;});
