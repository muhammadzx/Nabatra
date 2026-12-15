function showFace(card, flipped) {
    card.classList.toggle('is-flipped', flipped);
    card.querySelector('[data-nearby-front]').inert = flipped;
    card.querySelector('[data-nearby-back]').inert = !flipped;
}

for (const card of document.querySelectorAll('.nearby-service-card')) {
    card.addEventListener('pointerenter', event => {
        if (event.pointerType === 'mouse' && !card.contains(document.activeElement)) showFace(card, true);
    });
    card.addEventListener('pointerleave', event => {
        if (event.pointerType === 'mouse' && !card.contains(document.activeElement)) showFace(card, false);
    });
    card.addEventListener('focusout', event => {
        if (!card.contains(event.relatedTarget) && !card.matches(':hover')) showFace(card, false);
    });
}

document.addEventListener('click', event => {
    const control = event.target.closest('[data-nearby-flip], [data-nearby-back-button]');
    if (!control || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;

    event.preventDefault();
    const card = control.closest('.nearby-service-card');
    const front = card.querySelector('[data-nearby-front]');
    const back = card.querySelector('[data-nearby-back]');
    const flipped = !card.classList.contains('is-flipped');
    showFace(card, flipped);
    (flipped ? back.querySelector('a') : front.querySelector('[data-nearby-flip]')).focus({preventScroll: true});
});
