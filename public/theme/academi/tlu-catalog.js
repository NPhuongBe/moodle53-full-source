// This file is part of Moodle - http://moodle.org/

document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('tlu-catalog-filters');
    if (!form) {
        return;
    }
    const fields = [...form.querySelectorAll('select')];
    form.addEventListener('change', (event) => {
        const index = fields.indexOf(event.target);
        if (index !== -1) {
            fields.slice(index + 1).forEach((field) => {
                field.value = '';
            });
            form.requestSubmit();
        }
    });
});
