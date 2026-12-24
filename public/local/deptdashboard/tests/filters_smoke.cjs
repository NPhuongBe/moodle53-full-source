const assert = require('node:assert/strict');
const filters = require('../filters.js');
class Node {
    constructor(value = '') { this.value = String(value); this.children = []; this.dataset = {}; this.handlers = {}; this.hidden = true; this.disabled = false; }
    appendChild(child) { this.children.push(child); }
    addEventListener(name, fn) { (this.handlers[name] ||= []).push(fn); }
    fire(name) { const e = {prevented: false, preventDefault() { this.prevented = true; }}; (this.handlers[name] || []).forEach(fn => fn(e)); return e; }
    setAttribute(name, value) { this[name] = value; }
    setCustomValidity(value) { this.validityMessage = value; }
    reportValidity() { this.validityShown = true; }
}
class Select extends Node {
    constructor(values, value) { super(); this.options = values.map(value => ({value: String(value)})); this.value = String(value); }
    replaceChildren(fragment) { this.options = fragment.children; this.value = this.options[0]?.value ?? ''; }
}
const catalog = {
    '157': {years: [{value: '126', label: '2026–2027'}, {value: '90', label: '2025–2026'}],
        semesters: {'126': [{value: '127', label: 'Học kỳ I (31/08/2026–17/01/2027)'}], '90': [{value: '91', label: 'Học kỳ II'}]},
        cohorts: {'126': [{value: 'k64', label: 'Khóa 64'}, {value: 'k65', label: 'Khóa 65'}], '90': [{value: 'k63', label: 'Khóa 63'}]}},
    '200': {years: [{value: '300', label: '2027–2028'}], semesters: {'300': [{value: '301', label: 'Học kỳ I'}]},
        cohorts: {'300': [{value: 'k69', label: 'Khóa 69'}]}}
};
function fixture(prefix = '', selected = {}, categoryInput = true, initialize = true) {
    const form = new Node();
    const fields = {category: prefix + 'categoryid', year: prefix + 'yearid', semester: prefix + 'semesterid',
        cohort: prefix + 'cohortkey', page: prefix + 'page'};
    const year = new Select(['0', '126', '90'], selected.year || '0');
    const semester = new Select(['0', '127'], selected.semester || '0');
    const cohort = new Select(['', 'k64'], selected.cohort || '');
    const category = new Select(['157', '200'], '157');
    const page = new Node('3'), pending = new Node(), prompt = new Node(), submit = new Node();
    form.elements = {[fields.year]: year, [fields.semester]: semester, [fields.cohort]: cohort, [fields.page]: page};
    if (categoryInput) { form.elements[fields.category] = category; }
    form.querySelector = () => submit;
    form.submit = () => { throw new Error('Changing a selection must not submit the report'); };
    global.document = {getElementById: id => ({form, 'filter-test': form, pending, prompt,
        'deptdashboard-filter-pending': pending, 'deptdashboard-choose-prompt': prompt}[id]), createDocumentFragment: () => new Node(),
        createElement: () => new Node()};
    if (initialize) { filters.init('form', catalog, {fields, category: '157', pendingId: 'pending', promptId: 'prompt', labels: {
        chooseYear: 'Chọn năm', allSemesters: 'Cả năm', allCohorts: 'Tất cả khóa', changed: 'Bấm Bộ lọc', loading: 'Đang tải'
    }}); }
    return {form, year, semester, cohort, category, page, pending, prompt, submit};
}
const values = select => select.options.map(o => o.value);
let f = fixture();
assert.equal(f.semester.disabled, true); assert.equal(f.cohort.disabled, true);
f.year.value = '126'; f.year.fire('change');
assert.deepEqual(values(f.semester), ['0', '127']); assert.deepEqual(values(f.cohort), ['', 'k64', 'k65']);
assert.equal(f.semester.disabled, false); assert.equal(f.cohort.disabled, false); assert.equal(f.page.value, '0');
console.log('PASS first year selection immediately populates both choices without submitting');
f.semester.value = '127'; f.cohort.value = 'k64'; f.year.value = '90'; f.year.fire('change');
assert.deepEqual(values(f.semester), ['0', '91']); assert.deepEqual(values(f.cohort), ['', 'k63']);
assert.equal(f.semester.value, '0'); assert.equal(f.cohort.value, '');
console.log('PASS switching academic years clears stale values');
f.category.value = '200'; f.category.fire('change');
assert.deepEqual(values(f.year), ['0', '300']); assert.equal(f.year.value, '0'); assert.equal(f.semester.disabled, true);
f.year.value = '300'; f.year.fire('change');
assert.deepEqual(values(f.semester), ['0', '301']); assert.deepEqual(values(f.cohort), ['', 'k69']);
console.log('PASS changing department replaces its full dependent catalog');
f = fixture('', {year: '126', semester: '127', cohort: 'k64'});
assert.equal(f.semester.value, '127'); assert.equal(f.cohort.value, 'k64'); assert.equal(f.pending.hidden, true);
console.log('PASS initial server selections survive initialization');
f = fixture('deptdashboard_'); f.year.value = '126'; f.year.fire('change');
assert.deepEqual(values(f.semester), ['0', '127']); assert.equal(f.cohort.disabled, false);
console.log('PASS the personal dashboard field names use the same transitions');
f = fixture('', {}, false); f.year.value = '126'; f.year.fire('change');
assert.deepEqual(values(f.cohort), ['', 'k64', 'k65']);
console.log('PASS single-department users do not require a category selector');
f = fixture(); assert.equal(f.form.fire('submit').prevented, true); assert.equal(f.year.validityShown, true);
f.year.value = '126'; f.year.fire('change'); assert.equal(f.form.fire('submit').prevented, false);
assert.equal(f.submit.disabled, true); assert.equal(f.pending.textContent, 'Đang tải');
console.log('PASS only an explicit valid submit starts loading the report');
if (process.argv[2]) {
    f = fixture('', {}, true, false);
    require('node:vm').runInNewContext(require('node:fs').readFileSync(process.argv[2], 'utf8'),
        {window: {}, document: global.document}, {timeout: 1000});
    f.year.value = '126'; f.year.fire('change');
    assert.equal(f.semester.disabled, false); assert.ok(values(f.semester).includes('127'));
    assert.equal(f.cohort.disabled, false); assert.ok(values(f.cohort).includes('k65'));
    assert.ok(f.semester.options.some(o => o.textContent.includes('2026')));
    console.log('PASS the PHP-generated permitted catalog populates real semester and cohort choices on first selection');
}
delete global.document;
