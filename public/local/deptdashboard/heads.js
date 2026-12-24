(function() {
    function init() {
        const data = document.getElementById('head_catalog');
        if (!data) { return; }
        const catalog = JSON.parse(data.textContent);
        const year = document.getElementById('head_yearid');
        const semester = document.getElementById('head_semesterid');
        const department = document.getElementById('head_department');
        const labels = Array.from(document.querySelectorAll('label[data-cohort]'));
        function refresh() {
            Array.from(semester.options).forEach(function(option) {
                if (!option.value || option.value === '0') { return; }
                const valid = catalog.semesters[option.value] &&
                    String(catalog.semesters[option.value].year) === year.value;
                option.hidden = !valid;
                option.disabled = !valid;
                if (!valid && option.selected) { semester.value = '0'; }
            });
            const available = (((catalog.targets[year.value] || {})[semester.value] || {})[department.value] || []);
            labels.forEach(function(label) {
                const valid = available.indexOf(label.dataset.cohort) !== -1;
                label.hidden = !valid;
                label.style.display = valid ? '' : 'none';
                const input = label.querySelector('input');
                input.disabled = !valid;
                if (!valid) { input.checked = false; }
            });
        }
        [year, semester, department].forEach(function(control) {
            control.addEventListener('change', refresh);
        });
        document.getElementById('head_selectall').addEventListener('click', function() {
            labels.forEach(function(label) {
                const input = label.querySelector('input');
                if (!input.disabled) { input.checked = true; }
            });
        });
        refresh();
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
