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
