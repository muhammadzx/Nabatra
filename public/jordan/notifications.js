const badge = document.querySelector('[data-count-url]');
const bell = badge.closest('.notification-bell');
const dropdown = document.getElementById('recent-notifications');
const list = dropdown.querySelector('[data-recent-list]');
let pending;
async function updateCount(recent = false) {
    if (document.hidden || (pending && !recent)) return;
    pending?.abort();
    const request = pending = new AbortController();
    try {
        const url = new URL(badge.dataset.countUrl);
        if (recent) url.searchParams.set('recent', '1');
        const response = await fetch(url, {
            signal: request.signal,
            cache: 'no-store', headers: { Accept: 'application/json' }
        });
        if (!response.ok) throw new Error('Notifications unavailable');
        const { unread, recent: html } = await response.json();
        if (recent && typeof html === 'string') {
            list.innerHTML = html;
            list.scrollTop = 0;
        }
        if (!Number.isInteger(unread)) return;
        badge.hidden = !unread;
        badge.textContent = unread > 99 ? '99+' : unread;
        bell.setAttribute('aria-label', `Notifications, ${unread} unread`);
        const label = document.querySelector('[data-inbox-count]');
        if (label) {
            label.textContent = `${unread} unread notification${unread === 1 ? '' : 's'}`;
            document.querySelector('[data-inbox-read]').disabled = !unread;
        }
    } catch (error) {
        if (recent && error.name !== 'AbortError') window.siteToast('Could not load notifications. Try again.', true);
    } finally {
        if (pending === request) pending = null;
    }
}
function positionDropdown() {
    if (!dropdown.matches(':popover-open')) return;
    const rect = bell.getBoundingClientRect();
    const top = rect.bottom + 10;
    dropdown.style.top = top + 'px';
    dropdown.style.left = Math.max(10, Math.min(rect.right - dropdown.offsetWidth, innerWidth - dropdown.offsetWidth - 10)) + 'px';
    dropdown.style.maxHeight = `calc(100dvh - ${top + 12}px)`;
}
dropdown.addEventListener('toggle', () => {
    if (!dropdown.matches(':popover-open')) return;
    positionDropdown();
    updateCount(true);
});
window.addEventListener('resize', positionDropdown);
window.addEventListener('scroll', positionDropdown, { passive: true });
setInterval(updateCount, 15000);
document.addEventListener('visibilitychange', () => updateCount(dropdown.matches(':popover-open')));
window.addEventListener('pageshow', event => { if (event.persisted) updateCount(); });
