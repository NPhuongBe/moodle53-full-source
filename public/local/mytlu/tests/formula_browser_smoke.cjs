// Synthetic local DOM only: no Moodle login, real users, grades or API traffic.
const fs = require('node:fs');
const http = require('node:http');
const path = require('node:path');
const {spawn} = require('node:child_process');
const assert = require('node:assert/strict');
const browser = process.argv[2];
assert.ok(browser && fs.existsSync(browser), 'Pass installed Chromium executable');
const parent = path.resolve(__dirname);
const profile = fs.mkdtempSync(path.join(parent, '.dqt-browser-'));
const row = `<tr class="dqt-part"><td><input name="partlabel[]"></td><td><select name="itemid[]"><option value="0">Chọn</option><option value="1">A</option><option value="2">B</option><option value="3">C</option></select></td><td><input name="weight[]"></td><td><button type="button" class="dqt-remove">Xóa</button></td></tr>`;
const html = `<!doctype html><html lang="vi"><meta charset="utf-8"><body><form id="dqt-form"><table><tbody id="dqt-parts">${row}${row}</tbody></table><button id="dqt-add" type="button">Thêm</button><template id="dqt-template">${row}</template><div id="dqt-total"></div><p id="dqt-expression"></p><button class="dqt-submit" type="submit">Xem</button><button class="dqt-submit" type="submit">Lưu</button></form><pre id="result"></pre><script src="/formula.js"></script><script>
document.addEventListener('DOMContentLoaded',()=>{try{
 const check=(ok,label)=>{if(!ok)throw Error(label);};
 const form=document.getElementById('dqt-form');form.addEventListener('submit',e=>e.preventDefault());
 const rows=()=>Array.from(document.querySelectorAll('.dqt-part'));
 const disabled=()=>Array.from(document.querySelectorAll('.dqt-submit')).every(b=>b.disabled);
 const fill=(r,n,id,w)=>{r.querySelector('[name="partlabel[]"]').value=n;r.querySelector('select').value=id;r.querySelector('[name="weight[]"]').value=w;form.dispatchEvent(new Event('input'));};
 check(disabled(),'blank formula disabled');
 fill(rows()[0],'A','1','30');fill(rows()[1],'B','2','70');check(!disabled(),'valid formula enabled');
 fill(rows()[1],'B','1','70');check(disabled(),'duplicate source disabled');
 fill(rows()[0],'A','1','33,33');fill(rows()[1],'B','2','66,67');check(!disabled(),'decimal comma accepted exactly');
 document.getElementById('dqt-add').click();check(rows().length===3 && disabled(),'add component updates validation');
 rows()[2].querySelector('.dqt-remove').click();check(rows().length===2&&!disabled(),'remove restores valid formula');
 fill(rows()[0],'<img src=x onerror=alert(1)>','1','33.33');check(!document.getElementById('dqt-expression').querySelector('img'),'expression uses plain text');
 fill(rows()[0],'A','1','33.333');check(disabled(),'precision rejected');
 fill(rows()[0],'A','1','33.33');for(let i=0;i<30;i++){document.getElementById('dqt-add').click();}
 check(rows().length===20&&document.getElementById('dqt-add').disabled,'maximum 20 components');
 document.getElementById('result').textContent=JSON.stringify({passed:true,checks:9});
}catch(e){document.getElementById('result').textContent=JSON.stringify({passed:false,error:e.message});}});
</script></body></html>`;
const server=http.createServer((req,res)=>{if(req.url==='/formula.js'){res.setHeader('Content-Type','application/javascript');res.end(fs.readFileSync(path.join(parent,'../formula.js')));}else{res.setHeader('Content-Type','text/html; charset=utf-8');res.end(html);}});
(async()=>{
 await new Promise(r=>server.listen(0,'127.0.0.1',r));
 const args=['--headless=new','--disable-gpu','--no-first-run','--no-default-browser-check','--disable-background-networking',
 '--disable-extensions','--disable-sync','--disable-component-update','--virtual-time-budget=3000','--dump-dom','--user-data-dir='+profile,'http://127.0.0.1:'+server.address().port+'/'];
 const output=await new Promise((resolve,reject)=>{const p=spawn(browser,args,{windowsHide:true});let out='';let err='';
 const timeout=setTimeout(()=>{p.kill();reject(Error('Headless test timeout'));},45000);
 p.stdout.on('data',d=>out+=d);p.stderr.on('data',d=>err+=d);p.on('error',e=>{clearTimeout(timeout);reject(e);});
 p.on('close',code=>{clearTimeout(timeout);code===0?resolve(out):reject(Error('Browser exit '+code+' '+err.slice(-400)));});});
 const m=output.match(/<pre id="result">([^<]+)<\/pre>/);assert.ok(m,'Browser returned result');const result=JSON.parse(m[1]);assert.equal(result.passed,true,result.error);
 console.log('PASS 9 native browser formula controls checks; synthetic data only');
})().catch(e=>{console.error(e);process.exitCode=1;}).finally(()=>{server.close();
 const resolved=path.resolve(profile);if(resolved.startsWith(parent+path.sep)&&path.basename(resolved).startsWith('.dqt-browser-')){
 try{fs.rmSync(resolved,{recursive:true,force:true,maxRetries:5,retryDelay:200});}catch{ /* Browser may still hold the profile. */ }} });
