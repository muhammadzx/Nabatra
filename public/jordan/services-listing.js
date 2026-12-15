const content = document.querySelector('.services-listing #main');
const header = document.querySelector('.services-listing .tourism-header');

content?.addEventListener('focusin', event => {
    const target = event.target;
    requestAnimationFrame(() => {
        if (document.activeElement !== target || !header) return;

        const covered = header.getBoundingClientRect().bottom + 8 - target.getBoundingClientRect().top;
        if (covered > 0) window.scrollBy({top: -covered, behavior: 'instant'});
    });
});
