(function(root, factory) {
    'use strict';
    const api = factory();
    if (typeof module === 'object' && module.exports) {
        module.exports = api;
    } else {
        root.localDeptDashboardFilters = api;
    }
}(typeof window === 'object' ? window : globalThis, function() {
    'use strict';
    function init(formId, catalog, config) {
        const form = document.getElementById(formId);
        if (!form || form.dataset.deptFiltersReady) {
            return;
        }
        form.dataset.deptFiltersReady = '1';
        const category = form.elements[config.fields.category];
        const year = form.elements[config.fields.year];
        const semester = form.elements[config.fields.semester];
        const cohort = form.elements[config.fields.cohort];
        const page = form.elements[config.fields.page];
        const pending = document.getElementById(config.pendingId);
        const prompt = document.getElementById(config.promptId);
        const submit = form.querySelector('[type="submit"]');
        if (!year || !semester || !cohort) {
            return;
        }
        const current = () => catalog[String(category ? category.value : config.category)] || {};
        const replace = (select, rows, emptyValue, emptyLabel, selected) => {
            const fragment = document.createDocumentFragment();
            const option = (value, label) => {
                const node = document.createElement('option');
                node.value = String(value);
                node.textContent = label;
                return node;
            };
            fragment.appendChild(option(emptyValue, emptyLabel));
            rows.forEach(row => fragment.appendChild(option(row.value, row.label)));
            select.replaceChildren(fragment);
            select.value = rows.some(row => String(row.value) === String(selected)) ? String(selected) : emptyValue;
        };
        const dependents = (selectedSemester, selectedCohort) => {
            const data = current();
            const valid = year.value !== '0' && (data.years || []).some(row => String(row.value) === year.value);
            replace(semester, valid ? ((data.semesters || {})[year.value] || []) : [],
                '0', config.labels.allSemesters, selectedSemester);
            replace(cohort, valid ? ((data.cohorts || {})[year.value] || []) : [],
                '', config.labels.allCohorts, selectedCohort);
            semester.disabled = cohort.disabled = !valid;
        };
        const changed = () => {
            year.setCustomValidity('');
            if (page) {
                page.value = '0';
            }
            if (pending) {
                pending.textContent = config.labels.changed;
                pending.hidden = year.value === '0';
                pending.setAttribute('aria-live', 'polite');
            }
            if (prompt) {
                prompt.hidden = year.value !== '0';
            }
        };
        if (category) {
            category.addEventListener('change', () => {
                replace(year, current().years || [], '0', config.labels.chooseYear, year.value);
                dependents('0', '');
                changed();
            });
        }
        year.addEventListener('change', () => {
            dependents('0', '');
            changed();
        });
        semester.addEventListener('change', changed);
        cohort.addEventListener('change', changed);
        form.addEventListener('submit', event => {
            if (year.value === '0') {
                event.preventDefault();
                year.setCustomValidity(config.labels.chooseYear);
                year.reportValidity();
                return;
            }
            if (submit) {
                submit.disabled = true;
            }
            if (pending) {
                pending.textContent = config.labels.loading;
                pending.hidden = false;
            }
        });
        const selectedSemester = semester.value;
        const selectedCohort = cohort.value;
        replace(year, current().years || [], '0', config.labels.chooseYear, year.value);
        dependents(selectedSemester, selectedCohort);
    }
    return {init};
}));
