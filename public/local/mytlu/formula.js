(function(root) {
    'use strict';
    function weight(value) {
        const m = String(value).trim().replace(',', '.').match(/^(\d{1,3})(?:\.(\d{1,2}))?$/);
        if (!m) { return null; }
        const units = Number(m[1]) * 100 + Number((m[2] || '').padEnd(2, '0'));
        return units > 0 && units <= 10000 ? units : null;
    }
    if (typeof module === 'object' && module.exports) { module.exports = {weight}; }
    if (!root.document) { return; }
    function init() {
        const form = root.document.getElementById('dqt-form');
        if (!form) { return; }
        const body = form.querySelector('#dqt-parts');
        const add = form.querySelector('#dqt-add');
        const total = form.querySelector('#dqt-total');
        const expression = form.querySelector('#dqt-expression');
        const templateOnly = form.dataset.templateOnly === '1';
        function update() {
            const rows = Array.from(body.querySelectorAll('.dqt-part'));
            let sum = 0;
            let valid = rows.length > 0 && rows.length <= 20;
            const sources = new Set();
            const terms = [];
            rows.forEach(function(row) {
                const name = row.querySelector('[name="partlabel[]"]').value.trim();
                const source = row.querySelector('[name="itemid[]"]');
                const id = source ? source.value : '';
                const value = weight(row.querySelector('[name="weight[]"]').value);
                const key = templateOnly ? name.toLocaleLowerCase('vi') : id;
                if (!name || (!templateOnly && (id === '0' || !id)) || sources.has(key) || value === null) { valid = false; }
                sources.add(key);
                sum += value || 0;
                if (name && value !== null) { terms.push(name + ' × ' + (value / 100) + '%'); }
            });
            valid = valid && sum === 10000;
            total.textContent = 'Tổng trọng số: ' + (sum / 100).toLocaleString('vi-VN', {maximumFractionDigits: 2}) +
                '%. ' + (valid ? 'Có thể lưu hoặc xem trước.' : 'Chọn nguồn khác nhau, điền tên và trọng số, tổng bằng 100%.');
            total.className = 'alert ' + (valid ? 'alert-success' : 'alert-warning');
            expression.textContent = terms.length ? 'DQT = ' + terms.join(' + ') + ' (các điểm đã quy đổi cùng thang).' : '';
            form.querySelectorAll('.dqt-submit').forEach(function(button) { button.disabled = !valid; });
            if (add) { add.disabled = rows.length >= 20; }
        }
        if (add) {
            add.addEventListener('click', function() {
                if (body.querySelectorAll('.dqt-part').length >= 20) { return; }
                body.appendChild(form.querySelector('#dqt-template').content.cloneNode(true));
                update();
            });
            body.addEventListener('click', function(event) {
                const button = event.target.closest('.dqt-remove');
                if (button) { button.closest('.dqt-part').remove(); update(); }
            });
        }
        form.addEventListener('input', update);
        form.addEventListener('change', update);
        update();
    }
    if (root.document.readyState === 'loading') { root.document.addEventListener('DOMContentLoaded', init); }
    else { init(); }
})(typeof window !== 'undefined' ? window : globalThis);
