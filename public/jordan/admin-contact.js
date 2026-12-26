const actions = document.querySelector('.cm-actions');
actions?.addEventListener('submit', async event => {
    const button = event.submitter;
    if (button?.value !== 'delete' || actions.hasAttribute('data-confirmed')) return;
    event.preventDefault();
    if (await window.confirmAction('Delete message?', 'This message will be removed from the inbox.', 'Delete message')) {
        actions.setAttribute('data-confirmed', '');
        actions.requestSubmit(button);
        actions.removeAttribute('data-confirmed');
    }
});
