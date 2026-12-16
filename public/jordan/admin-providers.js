const providers = document.querySelector('.ap');
const search = providers.querySelector('.ap-search');
search.elements.type.onchange = () => search.requestSubmit();
search.elements.q.addEventListener('search', () => {
    if (!search.elements.q.value) search.requestSubmit();
});
providers.querySelectorAll('[data-open]').forEach(trigger => {
    const dialog = document.getElementById(trigger.dataset.open);
    trigger.onclick = () => dialog.showModal();
    dialog.querySelector('[data-close]').onclick = () => dialog.close();
    const reject = dialog.querySelector('[data-reject]');
    if (!reject) return;
    const reason = dialog.querySelector('textarea');
    const submit = dialog.querySelector('[name=verification_status]');
    function setRejecting(rejecting) {
        reason.closest('label').hidden = !rejecting;
        reason.disabled = !rejecting;
        reason.required = rejecting;
        reject.textContent = rejecting ? 'Cancel' : 'Reject application';
        submit.value = rejecting ? 'rejected' : 'approved';
        submit.textContent = rejecting ? 'Confirm rejection' : 'Approve provider';
        if (rejecting) reason.focus();
    }
    reject.onclick = () => setRejecting(reason.disabled);
    dialog.onclose = () => setRejecting(false);
});
