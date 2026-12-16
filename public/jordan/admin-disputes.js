const workspace = document.querySelector('.ad-disputes');

workspace.addEventListener('click', event => {
    const open = event.target.closest('[data-dispute-open]');
    if (open) document.getElementById(open.dataset.disputeOpen).showModal();
    const close = event.target.closest('[data-dispute-close]');
    if (close) close.closest('dialog').close();
});

workspace.addEventListener('submit', async event => {
    const form = event.target;
    const button = event.submitter;
    if (!form.matches('.ad-decision') || !button || form.hasAttribute('data-confirmed')) return;
    event.preventDefault();
    const approved = button.value === 'approved';
    const rate = form.elements.refund_rate;
    if (approved && !rate.value) {
        rate.required = true;
        rate.reportValidity();
        rate.required = false;
        return;
    }
    const action = approved ? 'Approve refund' : 'Reject request';
    const detail = approved ? 'Record a refund of ' + (Number(form.dataset.total) * Number(rate.value) / 100).toFixed(3) + ' JOD?' : 'Record this rejection?';
    if (await window.confirmAction(action + '?', detail, action)) {
        form.setAttribute('data-confirmed', '');
        form.requestSubmit(button);
    }
});
