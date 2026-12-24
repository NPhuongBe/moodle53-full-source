// Native Chromium smoke test using synthetic classes and mocked HTTP only.
const fs = require('node:fs');
const http = require('node:http');
const os = require('node:os');
const path = require('node:path');
const {spawn} = require('node:child_process');
const assert = require('node:assert/strict');
const browser = process.argv[2];
if (!browser || !fs.existsSync(browser)) { throw new Error('Pass an installed Chromium executable.'); }
const plugin = path.resolve(__dirname, '..');
const profileParent = path.resolve(__dirname);
const profile = fs.mkdtempSync(path.join(profileParent, '.browser-profile-'));
const html = `<!doctype html><html lang="vi"><meta charset="utf-8"><title>myTLU synthetic UI test</title>
<style>body{font:16px Arial;margin:20px}.form-check-input{position:absolute;margin-left:-1.25rem}td,th{border:1px solid #ddd;padding:16px}table{border-collapse:collapse}.table-responsive{overflow:auto}button{margin:5px;padding:10px}input,select{margin:6px}</style>
<link rel="stylesheet" href="/bulk.css"><body><div id="mytlu-bulk" data-endpoint="/bulk_ajax.php">
<input id="bulk-token" type="password" value="test.header.signature"><input id="bulk-semester" value="1_2026_2027">
<select id="bulk-category"><option value="127">Semester</option></select><input id="bulk-createusers" type="checkbox" checked>
<input id="bulk-sesskey" type="hidden" value="synthetic"><select id="bulk-filter"><option value="selectable">Selectable</option><option value="all">All</option><option value="selected">Selected</option><option value="unmatched">Unmatched</option></select><input id="bulk-search">
${['scan','select','clear','preview','apply','stop'].map(id=>'<button id="bulk-'+id+'">'+id+'</button>').join('')}
<div id="bulk-progress"></div><div id="bulk-summary"></div><div id="bulk-visible-count"></div>
<div class="table-responsive"><table id="bulk-results"><thead><tr>${['Select','Code','API class','Moodle','Match','Students','Result'].map(x=>'<th>'+x+'</th>').join('')}</tr></thead><tbody id="bulk-result-body"></tbody></table></div></div><pre id="browser-result"></pre>
<script>
window.calls=[];
const fixture=(uuid,id,name,status='ready',count=3)=>({source:{dtsUuidKey:uuid,courseClassCode:uuid,displayName:name,studentCount:count},status,courseid:id,coursename:name,candidates:id?[id]:[],reasonlabel:'Synthetic unique match',statuslabel:status});
const dataRows=[fixture('unknown',0,'Unmatched first','unmatched'),fixture('class-a',12472,'Chuyên đề An ninh mạng'),fixture('class-b',14295,'Tiếng Anh 2'),fixture('empty',200,'Empty class','ready',0)];
window.fetch=async(url,args)=>{
 const body=Object.fromEntries(args.body.entries());calls.push(body.operation);
 if(body.operation==='apply'){throw Error('Apply is forbidden in this read-only browser test');}
 const data=body.operation==='scan'?{total:4,items:dataRows.map(x=>x.source)}:body.operation==='match'?{snapshot:'synthetic',localcount:4,rows:dataRows}:{enrolled:0,existing:3,createdusers:0,skipcount:0};
 return {ok:true,json:async()=>({ok:true,data})};
};
</script><script src="/bulk.js"></script><script>
(async()=>{
 const wait=async fn=>{for(let i=0;i<200;i++){if(fn())return;await new Promise(resolve=>setTimeout(resolve,20));}throw Error('UI wait timed out');};
 const check=(ok,msg)=>{if(!ok)throw Error(msg);};
 if(document.readyState==='loading'){await new Promise(resolve=>document.addEventListener('DOMContentLoaded',resolve));}
 check(!document.getElementById('bulk-createusers').checked,'Existing-account-only default');
 document.getElementById('bulk-scan').click();
 await wait(()=>document.querySelectorAll('#bulk-result-body tr').length===4&&!document.getElementById('bulk-scan').disabled);
 const visible=()=>[...document.querySelectorAll('#bulk-result-body tr')].filter(row=>!row.hidden);
 check(visible().length===2,'Only selectable rows initially visible');
 const checkbox=visible()[0].querySelector('input[type=checkbox]');
 check(checkbox&&!checkbox.disabled,'First visible checkbox is enabled');
 checkbox.scrollIntoView({block:'center'});
 const box=checkbox.getBoundingClientRect();const cell=checkbox.closest('td').getBoundingClientRect();
 check(box.width>=16&&box.height>=16,'Checkbox has usable size');
 check(box.left>=cell.left&&box.right<=cell.right,'Checkbox remains inside its cell');
 check(document.elementFromPoint(box.left+box.width/2,box.top+box.height/2)===checkbox,'Checkbox is not obscured');
 checkbox.click();
 check(checkbox.checked&&!document.getElementById('bulk-preview').disabled,'Native checkbox click enables preview');
 const search=document.getElementById('bulk-search');search.value='tieng anh';search.dispatchEvent(new Event('input'));
 check(visible().length===1,'Vietnamese search works');
 document.getElementById('bulk-select').click();
 check(document.getElementById('bulk-visible-count').textContent.includes('Đã chọn 2 lớp'),'Select visible preserves previous selection');
 search.value='';search.dispatchEvent(new Event('input'));
 document.getElementById('bulk-preview').click();
 await wait(()=>calls.filter(x=>x==='preview').length===2&&!document.getElementById('bulk-scan').disabled);
 document.getElementById('bulk-clear').click();
 check(document.getElementById('bulk-apply').disabled,'Clearing disables enrolment');
 check(!calls.includes('apply'),'No enrolment HTTP operation invoked');
 document.getElementById('browser-result').textContent=JSON.stringify({passed:true,checks:10,applyCalls:0});
})().catch(error=>{document.getElementById('browser-result').textContent=JSON.stringify({passed:false,error:error.message});});
</script></body></html>`;
const server = http.createServer((req,res)=>{
    if (req.url==='/bulk.js'||req.url==='/bulk.css') {
        res.setHeader('Content-Type',req.url.endsWith('.js')?'application/javascript':'text/css');
        res.end(fs.readFileSync(path.join(plugin,req.url.slice(1))));
    } else {res.setHeader('Content-Type','text/html; charset=utf-8');res.end(html);}
});
(async()=>{
    await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));
    const url='http://127.0.0.1:'+server.address().port+'/';
    const args=['--headless=new','--disable-gpu','--no-first-run','--no-default-browser-check',
        '--disable-background-networking','--disable-extensions','--disable-sync','--disable-component-update',
        '--window-size=1280,1000','--virtual-time-budget=8000','--dump-dom','--user-data-dir='+profile,url];
    const output=await new Promise((resolve,reject)=>{
        const child=spawn(browser,args,{windowsHide:true});let stdout='';let stderr='';
        const timeout=setTimeout(()=>{child.kill();reject(Error('Headless browser timed out'));},45000);
        child.stdout.on('data',data=>{stdout+=data;});child.stderr.on('data',data=>{stderr+=data;});
        child.on('error',error=>{clearTimeout(timeout);reject(error);});
        child.on('close',code=>{clearTimeout(timeout);if(code!==0){reject(Error('Browser exit '+code+' '+stderr.slice(-500)));}else{resolve(stdout);}});
    });
    const found=output.match(/<pre id="browser-result">([^<]+)<\/pre>/);
    assert.ok(found,'Browser test returned a result');
    const result=JSON.parse(found[1]);assert.equal(result.passed,true,result.error);
    console.log('PASS native browser checkbox geometry, click, filtering, selection and preview; 0 apply calls');
})().catch(error=>{console.error(error);process.exitCode=1;}).finally(()=>{
    server.close();
    const resolved=path.resolve(profile);
    if(resolved.startsWith(profileParent+path.sep)&&path.basename(resolved).startsWith('.browser-profile-')){
        try{fs.rmSync(resolved,{recursive:true,force:true,maxRetries:5,retryDelay:200});}catch{/* Browser may briefly hold a lock. */}
    }
});
