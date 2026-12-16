const workspace = document.querySelector('[data-admin-api]');
workspace.addEventListener('click', event => {
    const open = event.target.closest('[data-destination-open]');
    if (open) document.getElementById(open.dataset.destinationOpen).showModal();
    const close = event.target.closest('[data-destination-close]');
    if (close) close.closest('dialog').close();
});
workspace.addEventListener('change', event => {
    if (event.target.matches('.ad-dest__filters select')) event.target.form.requestSubmit();
});

function showStep(form, index, focus = true) {
    const panels = [...form.querySelectorAll('.ad-wizard__fields')];
    form.dataset.step = index;
    const last = index === panels.length - 1;
    panels.forEach((panel, position) => panel.hidden = position !== index);
    form.querySelectorAll('.ad-wizard__steps li').forEach((item, position) => {
        if (position === index) item.setAttribute('aria-current', 'step');
        else item.removeAttribute('aria-current');
    });
    form.querySelector('[data-wizard-count]').textContent = 'Step ' + (index + 1) + ' of ' + panels.length;
    form.querySelector('[data-wizard-back]').hidden = index === 0;
    form.querySelector('[data-wizard-next]').hidden = last;
    form.querySelector('[type=submit]').hidden = !last;
    form.querySelector('.ad-wizard__body').scrollTop = 0;
    if (focus) panels[index].querySelector('input, select, textarea').focus();
}

function invalidField(panel) {
    return [...panel.querySelectorAll('input, select, textarea')].find(field => !field.validity.valid);
}

workspace.addEventListener('click', event => {
    const control = event.target.closest('[data-wizard-next], [data-wizard-back]');
    if (!control) return;
    const form = control.form;
    const index = Number(form.dataset.step || 0);
    if (control.hasAttribute('data-wizard-back')) {
        showStep(form, index - 1);
        return;
    }
    const invalid = invalidField(form.querySelector('.ad-wizard__fields:not([hidden])'));
    if (invalid) invalid.reportValidity();
    else showStep(form, index + 1);
});

workspace.addEventListener('submit', event => {
    const form = event.target;
    if (form.matches('[data-destination-delete]') && !form.hasAttribute('data-confirmed')) {
        event.preventDefault();
        event.stopImmediatePropagation();
        window.confirmAction(
            'Delete destination?',
            '“' + form.dataset.destinationDelete + '” will be removed from the list and kept in the database.',
            'Delete destination'
        ).then(confirmed => {
            if (!confirmed || !form.isConnected) return;
            form.setAttribute('data-confirmed', '');
            try {
                form.requestSubmit();
            } finally {
                form.removeAttribute('data-confirmed');
            }
        });
        return;
    }
    if (!form.matches('.ad-wizard')) return;
    const panels = [...form.querySelectorAll('.ad-wizard__fields')];
    const index = panels.findIndex(panel => invalidField(panel));
    if (index !== -1) {
        event.preventDefault();
        event.stopImmediatePropagation();
        showStep(form, index, false);
        invalidField(panels[index]).reportValidity();
    }
}, true);
