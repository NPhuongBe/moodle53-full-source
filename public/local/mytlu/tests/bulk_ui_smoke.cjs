// Exercises the actual browser orchestration with an in-memory DOM and mocked HTTP.
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
class Element {
    constructor() { this.children = []; this.listeners = {}; this.value = ''; this.checked = false; this.disabled = false; }
    addEventListener(event, fn) { this.listeners[event] = fn; }
    setAttribute(name, value) { this[name] = value; }
    append(...nodes) { this.children.push(...nodes); }
    replaceChildren(...nodes) { this.children = nodes; }
}
const code = fs.readFileSync(__dirname + '/../bulk.js', 'utf8');
const source = uuid => ({dtsUuidKey:uuid,courseClassCode:uuid,displayName:uuid,studentCount:3});
function setup(respond, restoredCreateUsers = false) {
    const elements = {};
    for (const name of ['mytlu-bulk','bulk-token','bulk-semester','bulk-category','bulk-createusers',
        'bulk-sesskey','bulk-progress','bulk-summary','bulk-result-body','bulk-filter','bulk-search','bulk-visible-count',
        'bulk-scan','bulk-select','bulk-clear','bulk-preview','bulk-apply','bulk-stop']) { elements[name] = new Element(); }
    elements['mytlu-bulk'].dataset = {endpoint:'/bulk_ajax.php'};
    elements['bulk-token'].value = 'test.header.signature';
    elements['bulk-semester'].value = '1_2026_2027';
    elements['bulk-category'].value = '127';
    elements['bulk-filter'].value = 'selectable';
    elements['bulk-createusers'].checked = restoredCreateUsers;
    const calls = [];
    const document = {readyState:'complete', getElementById:id=>elements[id],
        createElement:()=>new Element(), createDocumentFragment:()=>new Element()};
    const fetch = async (url, args) => {
        const body = Object.fromEntries(args.body.entries()); calls.push(body);
        const response = respond(body);
        return {ok:response.ok !== false, json:async()=>response};
    };
    vm.runInNewContext(code, {document,fetch,URLSearchParams,window:{addEventListener(){}}});
    return {elements,calls,click:async name=>elements['bulk-'+name].listeners.click()};
}
const ready = uuid => ({source:source(uuid),status:'ready',reasonlabel:'Unique name',statuslabel:'Ghép rõ',
    courseid:100,coursename:'Existing course',candidates:[100]});
(async()=>{
    const env = setup(body => {
        if(body.operation==='scan') {return {ok:true,data:{total:2,items:[source('class-'+body.pagenum)]}};}
        if(body.operation==='match') {
            assert.equal(JSON.parse(body.catalog).length,2);
            return {ok:true,data:{snapshot:'snapshot',localcount:2,rows:[ready('class-1'),
                {...ready('class-2'),status:'ambiguous',courseid:0}]}};
        }
        return {ok:true,data:{enrolled:2,existing:1,createdusers:0,skipcount:0}};
    });
    await env.click('scan');
    assert.deepEqual(env.calls.map(r=>r.operation),['scan','scan','match']);
    assert.equal(env.elements['bulk-apply'].disabled,true);
    await env.click('apply');
    assert.equal(env.calls.length,3,'no apply without a selected match');
    await env.click('select');
    assert.equal(env.elements['bulk-apply'].disabled,false);
    await env.click('preview');
    assert.equal(env.calls.at(-1).operation,'preview');
    assert.equal(env.calls.at(-1).classuuid,'class-1');
    assert.equal(env.calls.at(-1).createusers,'0');
    await env.click('apply');
    assert.equal(env.calls.at(-1).operation,'apply');
    assert.equal(env.calls.filter(r=>r.operation==='apply').length,1,'ambiguous class never applied');
    console.log('PASS scan all pages, exclude ambiguous matches, preview and apply selected existing course');
    const incomplete = setup(body=>({ok:true,data:{total:2,items:body.pagenum==='1'?[source('one')]:[]}}));
    await incomplete.click('scan');
    assert.equal(incomplete.calls.some(r=>r.operation==='match'),false);
    assert.equal(incomplete.elements['bulk-apply'].disabled,true);
    console.log('PASS incomplete pagination prevents matching and enrolment');
    const failure = setup(body=>{
        if(body.operation==='scan') {return {ok:true,data:{total:2,items:[source('a'),source('b')]}};}
        if(body.operation==='match') {return {ok:true,data:{snapshot:'snapshot',localcount:2,rows:[ready('a'),ready('b')]}};}
        return {ok:false,error:'HTTP 502'};
    });
    await failure.click('scan'); await failure.click('select'); await failure.click('apply');
    assert.equal(failure.calls.filter(r=>r.operation==='apply').length,1);
    assert.match(failure.elements['bulk-progress'].textContent,/Đã dừng/);
    console.log('PASS API error stops batch after current class');
    const filters = setup(body=>{
        if(body.operation==='scan') {return {ok:true,data:{total:4,items:[source('a'),source('b'),source('c'),source('d')]}};}
        if(body.operation==='match') {return {ok:true,data:{snapshot:'snapshot',localcount:4,rows:[
            {...ready('c'),status:'unmatched',courseid:0},
            {...ready('a'),coursename:'Chuyên đề An ninh mạng',courseid:12472},
            {...ready('d'),source:{...source('d'),studentCount:0},courseid:200},
            {...ready('b'),coursename:'Tiếng Anh 2',courseid:14295},
        ]}};}
        return {ok:true,data:{enrolled:0,existing:3,createdusers:0,skipcount:0}};
    },true);
    assert.equal(filters.elements['bulk-createusers'].checked,false,'restore existing-account-only default');
    await filters.click('scan');
    const displayedRows=filters.elements['bulk-result-body'].children[0].children;
    assert.equal(displayedRows[0].children[0].children[0].type,'checkbox','first row has usable checkbox');
    assert.equal(displayedRows.filter(row=>!row.hidden).length,2,'default hides unmatched and empty classes');
    filters.elements['bulk-search'].value='an ninh';
    filters.elements['bulk-search'].listeners.input();
    assert.equal(displayedRows.filter(row=>!row.hidden).length,1,'search ignores Vietnamese accents');
    await filters.click('select');
    assert.match(filters.elements['bulk-visible-count'].textContent,/Đã chọn 1 lớp/);
    filters.elements['bulk-search'].value='14295';
    filters.elements['bulk-search'].listeners.input();
    assert.match(filters.elements['bulk-visible-count'].textContent,/1 lớp ngoài bộ lọc/);
    await filters.click('select');
    assert.match(filters.elements['bulk-visible-count'].textContent,/Đã chọn 2 lớp/);
    filters.elements['bulk-search'].value='12472, 14295';
    filters.elements['bulk-search'].listeners.input();
    assert.equal(displayedRows.filter(row=>!row.hidden).length,2,'search multiple course IDs');
    await filters.click('preview');
    assert.equal(filters.calls.filter(call=>call.operation==='preview').length,2,'preview selected classes across filters');
    await filters.click('clear');
    assert.equal(filters.elements['bulk-apply'].disabled,true,'clear selection disables apply');
    filters.elements['bulk-search'].value='';
    filters.elements['bulk-filter'].value='unmatched';
    filters.elements['bulk-filter'].listeners.change();
    assert.equal(displayedRows.filter(row=>!row.hidden).length,1);
    assert.equal(filters.elements['bulk-select'].disabled,true,'unmatched classes cannot be selected');
    assert.equal(displayedRows.find(row=>!row.hidden).children[0].children[0].textContent,'Chưa chọn được');
    console.log('PASS available rows first, explicit unavailable labels, search and filter-scoped selection');
})().catch(error=>{console.error(error);process.exitCode=1;});
