// Native browser controls with synthetic templates/classes only; no Moodle credentials or grade traffic.
const fs=require('node:fs');const path=require('node:path');const http=require('node:http');
const {spawn}=require('node:child_process');const assert=require('node:assert/strict');
const browser=process.argv[2];assert.ok(browser&&fs.existsSync(browser));
const parent=path.resolve(__dirname);const profile=fs.mkdtempSync(path.join(parent,'.tpl-browser-'));
const row='<tr class="dqt-part"><td><input name="partlabel[]"></td><td><input name="weight[]"></td><td><button type="button" class="dqt-remove">Xóa</button></td></tr>';
const html=`<!doctype html><html lang="vi"><meta charset="utf-8"><body>
<form id="dqt-form" data-template-only="1"><table><tbody id="dqt-parts">${row}${row}</tbody></table><template id="dqt-template">${row}</template>
<button type="button" id="dqt-add">Thêm</button><div id="dqt-total"></div><p id="dqt-expression"></p><button type="submit" class="dqt-submit">Lưu</button></form>
<form id="tpl-apply-form"><input type="checkbox" id="tpl-select-all"><input type="checkbox" class="tpl-course" value="1"><input type="checkbox" class="tpl-course" value="2"><p id="tpl-selected-count"></p></form>
<pre id="result"></pre><script src="/formula.js"></script><script src="/template_apply.js"></script><script>
document.addEventListener('DOMContentLoaded',()=>{try{
 const check=(ok,label)=>{if(!ok)throw Error(label);};
 const form=document.getElementById('dqt-form');form.addEventListener('submit',e=>e.preventDefault());
 const rows=()=>Array.from(document.querySelectorAll('.dqt-part'));
 const fill=(i,label,weight)=>{rows()[i].querySelector('[name="partlabel[]"]').value=label;rows()[i].querySelector('[name="weight[]"]').value=weight;form.dispatchEvent(new Event('input'));};
 const button=form.querySelector('.dqt-submit');check(button.disabled,'blank template disabled');
 fill(0,'Chuyên cần','30');fill(1,'Kiểm tra','70');check(!button.disabled,'template valid without item IDs');
 fill(1,'chuyên cần','70');check(button.disabled,'duplicate component names disabled');
 fill(0,'A','33,33');fill(1,'B','66,67');check(!button.disabled,'exact decimal sum accepted');
 document.getElementById('dqt-add').click();check(rows().length===3&&button.disabled,'new component requires completion');
 rows()[2].querySelector('.dqt-remove').click();check(!button.disabled,'remove restores validity');
 const all=document.getElementById('tpl-select-all');const boxes=Array.from(document.querySelectorAll('.tpl-course'));
 all.click();check(boxes.every(b=>b.checked)&&document.getElementById('tpl-selected-count').textContent.includes('2'),'select entire page');
 boxes[0].click();check(all.indeterminate&&document.getElementById('tpl-selected-count').textContent.includes('1'),'partial selection count');
 all.click();all.click();check(boxes.every(b=>!b.checked),'clear selection');
 document.getElementById('result').textContent=JSON.stringify({passed:true,checks:9});
}catch(e){document.getElementById('result').textContent=JSON.stringify({passed:false,error:e.message});}});
</script></body></html>`;
const server=http.createServer((req,res)=>{
 if(['/formula.js','/template_apply.js'].includes(req.url)){res.setHeader('Content-Type','application/javascript');res.end(fs.readFileSync(path.join(parent,'..',req.url.slice(1))));}
 else{res.setHeader('Content-Type','text/html; charset=utf-8');res.end(html);}});
(async()=>{
 await new Promise(r=>server.listen(0,'127.0.0.1',r));
 const args=['--headless=new','--disable-gpu','--no-first-run','--no-default-browser-check','--disable-background-networking','--disable-extensions','--disable-sync',
 '--disable-component-update','--virtual-time-budget=3000','--dump-dom','--user-data-dir='+profile,'http://127.0.0.1:'+server.address().port+'/'];
 const output=await new Promise((resolve,reject)=>{const child=spawn(browser,args,{windowsHide:true});let out='';let err='';
 const timeout=setTimeout(()=>{child.kill();reject(Error('Browser test timed out'));},45000);
 child.stdout.on('data',d=>out+=d);child.stderr.on('data',d=>err+=d);child.on('error',e=>{clearTimeout(timeout);reject(e);});
 child.on('close',code=>{clearTimeout(timeout);code===0?resolve(out):reject(Error('Browser exit '+code+' '+err.slice(-200)));});});
 const m=output.match(/<pre id="result">([^<]+)<\/pre>/);assert.ok(m);const result=JSON.parse(m[1]);assert.equal(result.passed,true,result.error);
 console.log('PASS 9 native browser template editor and batch selection checks');
})().catch(e=>{console.error(e);process.exitCode=1;}).finally(()=>{server.close();const resolved=path.resolve(profile);
 if(resolved.startsWith(parent+path.sep)&&path.basename(resolved).startsWith('.tpl-browser-')){
 try{fs.rmSync(resolved,{recursive:true,force:true,maxRetries:5,retryDelay:200});}catch{ /* Temporary browser lock. */ }} });
