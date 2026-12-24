// Executes the real browser script with a fake DOM and fetch; never performs network requests.
const fs=require('node:fs');const path=require('node:path');const vm=require('node:vm');const assert=require('node:assert/strict');
const script=fs.readFileSync(path.join(__dirname,'../mock.js'),'utf8');
const endpoint='http://127.0.0.1:8082/local/mytlu/mock_receive.php';
function element(extra={}){return {disabled:false,textContent:'',handlers:{},addEventListener(name,fn){this.handlers[name]=fn;},...extra};}
function setup({origin='http://127.0.0.1:8082',action=endpoint,response={replayed:false,response:{accepted:1}},status=200,fail=false}={}){
 const button=element();const notice=element();const output=element();const calls=[];
 const packet='{"environment":"local-mock","items":[{"studentCode":"TEST001","mark":8.2}]}';
 const form=element({action,fields:{runid:'1',sesskey:'synthetic-session',payload:packet},querySelector:()=>button});
 const boxes=[element({checked:false}),element({checked:false})];const all=element({checked:false,indeterminate:false});const count=element();const prepareButton=element();
 const prepare=element({querySelector(s){return {'#mock-select-all':all,'#mock-selected-count':count,'#mock-prepare-button':prepareButton}[s];},querySelectorAll:()=>boxes});
 const nodes={'mock-send-form':form,'mock-send-status':notice,'mock-response':output,'mock-prepare-form':prepare};
 class FakeFormData{constructor(f){this.fields={...f.fields};}}
 vm.runInNewContext(script,{document:{readyState:'complete',getElementById:id=>nodes[id]},window:{location:{origin}},
 FormData:FakeFormData,AbortController,setTimeout,clearTimeout,fetch:async(url,options)=>{calls.push({url,options});if(fail){throw Error('Simulated transport failure');}return {status,json:async()=>response};}});
 return {button,notice,output,calls,form,packet,boxes,all,count,prepareButton};
}
(async()=>{
 const page=setup();assert.equal(page.prepareButton.disabled,true);
 page.all.checked=true;page.all.handlers.change();assert.equal(page.prepareButton.disabled,false);assert.match(page.count.textContent,/2/);
 page.boxes[0].checked=false;page.boxes[0].handlers.change();assert.equal(page.all.indeterminate,true);
 let prevented=false;await page.form.handlers.submit({preventDefault(){prevented=true;}});assert.equal(prevented,true);
 assert.equal(page.calls.length,1);assert.equal(page.calls[0].url,endpoint);assert.equal(page.calls[0].options.method,'POST');
 assert.equal(page.calls[0].options.credentials,'same-origin');assert.equal(page.calls[0].options.redirect,'error');
 assert.equal(page.calls[0].options.body.fields.payload,page.packet);assert.equal(page.calls[0].options.headers,undefined);
 assert.match(page.output.textContent,/accepted/);assert.equal(page.button.disabled,false);
 const replay=setup({response:{replayed:true,response:{accepted:1}}});await replay.form.handlers.submit({preventDefault(){}});assert.match(replay.notice.textContent,/không ghi trùng/);
 for(const cfg of [{origin:'https://example.invalid'},{action:'https://api7.tlu.edu.vn/'}]){
   const blocked=setup(cfg);assert.equal(blocked.button.disabled,true);assert.equal(blocked.form.handlers.submit,undefined);assert.equal(blocked.calls.length,0);
 }
 const unavailable=setup({status:503,response:{response:{status:'simulated_unavailable'}}});await unavailable.form.handlers.submit({preventDefault(){}});assert.match(unavailable.notice.textContent,/503/);
 const failed=setup({fail:true});await failed.form.handlers.submit({preventDefault(){}});assert.match(failed.notice.textContent,/Chưa xác nhận/);assert.equal(failed.button.disabled,false);assert.equal(failed.calls.length,1);
 assert.equal(failed.form.fields.payload,failed.packet);
 console.log('PASS mock UI selection, exact local POST, immutable payload, response/replay display, off-local blocking and transport failure; 0 real network calls');
})().catch(e=>{console.error(e);process.exitCode=1;});
