(function() {
    'use strict';
    function init() {
        const form = document.getElementById('tpl-apply-form');
        if (!form) { return; }
        const all = form.querySelector('#tpl-select-all');
        const boxes = Array.from(form.querySelectorAll('.tpl-course'));
        function count() {
            const selected = boxes.filter(b => b.checked).length;
            form.querySelector('#tpl-selected-count').textContent = 'Đã chọn ' + selected + ' lớp.';
            all.checked = selected > 0 && selected === boxes.length;
            all.indeterminate = selected > 0 && selected < boxes.length;
        }
        all.addEventListener('change', function() { boxes.forEach(b => { b.checked = all.checked; }); count(); });
        boxes.forEach(b => b.addEventListener('change', count));
        count();
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
