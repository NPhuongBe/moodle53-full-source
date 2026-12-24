const assert = require('node:assert/strict');
const {weight} = require('../formula.js');
assert.equal(weight('33,33'),3333);
assert.equal(weight('100'),10000);
assert.equal(weight('0.01'),1);
for (const invalid of ['0','100.01','1e2','-10','20.555','<script>']) { assert.equal(weight(invalid),null); }
console.log('PASS client exact percentage parsing and invalid input checks');
