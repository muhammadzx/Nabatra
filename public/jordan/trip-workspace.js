let workspace = document.querySelector('#trip-workspace');
let activeView = '1';
let saving = false;
let dragged;

function showView(view) {
    const links = [...workspace.querySelectorAll('[data-trip-view]')];
    activeView = links.some(link => link.dataset.tripView === view) ? view : '1';
    links.forEach(link => {
        if (link.dataset.tripView === activeView) link.setAttribute('aria-current', 'true');
        else link.removeAttribute('aria-current');
    });
    workspace.querySelectorAll('[data-trip-day]').forEach(day => {
        day.hidden = activeView !== 'overview' && day.dataset.tripDay !== activeView;
    });
}

function feedback(message, failed = false) {
    const notice = document.querySelector('#trip-picker[open] [data-trip-picker-feedback]')
        || workspace.querySelector('[data-trip-region][open] [data-trip-region-feedback]')
        || workspace.querySelector('[data-trip-feedback]');
    notice.textContent = message;
    notice.className = failed ? 'error-msg' : 'notice';
    notice.setAttribute('role', failed ? 'alert' : 'status');
    notice.hidden = false;
}

export async function refreshTrip(url, message, renderedPage) {
    const target = new URL(url, location.href);
    const response = renderedPage || await fetch(target, {headers: {Accept: 'text/html'}});
    if (!response.ok) throw new Error('Refresh failed.');
    const page = new DOMParser().parseFromString(await response.text(), 'text/html');
    const next = page.querySelector('#trip-workspace');
    if (!next) throw new Error('Refresh failed.');
    const region = workspace.querySelector('[data-trip-region][open]');
    const targetDay = target.hash.match(/^#trip-day-(\d+)$/)?.[1];
    const picker = document.querySelector('#trip-picker[open]');
    if (picker) picker.close();
    if (region) region.close();
    workspace.replaceWith(next);
    workspace = next;
    const stops = page.querySelector('#trip-picker-stops');
    if (stops) document.querySelector('#trip-picker-stops').textContent = stops.textContent;
    showView(targetDay || activeView);
    if (region?.dataset.tripRegion === activeView) document.getElementById(region.id)?.showModal();
    history.replaceState(null, '', activeView === 'overview' ? '#trip-overview' : '#trip-day-' + activeView);
    feedback(message);
}

async function save(url, data, message) {
    if (saving) return;
    saving = true;
    try {
        const response = await fetch(url, {method: 'POST', body: data, headers: {Accept: 'application/json'}});
        if (response.headers.get('content-type')?.includes('application/json')) {
            const result = await response.json();
            if (!response.ok) {
                feedback(Object.values(result.errors || {})[0]?.[0] || 'The change could not be saved.', true);
                return;
            }
            await refreshTrip(result.redirect, message);
        } else {
            await refreshTrip(response.url, message, response);
        }
    } catch {
        feedback('Could not refresh the itinerary. Reload before trying again.', true);
    } finally {
        saving = false;
    }
}

if (workspace) {
    const readHash = () => showView(location.hash === '#trip-overview' ? 'overview' : location.hash.match(/^#trip-day-(\d+)$/)?.[1] || activeView);
    readHash();
    addEventListener('hashchange', readHash);

    document.addEventListener('click', event => {
        const regionButton = event.target.closest('[data-trip-region-open], [data-trip-region-close]');
        if (regionButton) {
            if (regionButton.dataset.tripRegionOpen) document.getElementById(regionButton.dataset.tripRegionOpen)?.showModal();
            else regionButton.closest('dialog').close();
            return;
        }
        const link = event.target.closest('#trip-workspace [data-trip-view], #trip-workspace [data-trip-settings]');
        if (!link || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return;
        if (link.hasAttribute('data-trip-settings')) {
            const settings = document.querySelector('#trip-settings');
            settings.open = true;
            if (link.dataset.tripSettings === 'budget') {
                event.preventDefault();
                settings.querySelector('[name="budget"]').focus();
            }
            return;
        }
        event.preventDefault();
        showView(link.dataset.tripView);
        history.replaceState(null, '', link.hash);
    });
    document.addEventListener('submit', async event => {
        const form = event.target.closest('#trip-workspace [data-trip-form], #trip-picker [data-trip-form]');
        if (!form) return;
        event.preventDefault();
        if (form.dataset.tripConfirm && !await window.confirmAction('Confirm removal', form.dataset.tripConfirm, 'Remove')) return;
        save(form.action, new FormData(form, event.submitter), form.dataset.tripConfirm ? 'Item removed.' : 'Itinerary updated.');
    });
    document.addEventListener('dragstart', event => {
        const handle = event.target.closest('[data-trip-drag]');
        if (!handle) return;
        dragged = handle.closest('[data-schedule-item]');
        event.dataTransfer.setData('text/plain', dragged.dataset.scheduleItem);
        event.dataTransfer.effectAllowed = 'move';
    });
    document.addEventListener('dragover', event => {
        const target = event.target.closest('[data-schedule-item]');
        if (dragged && target && target !== dragged && target.parentNode === dragged.parentNode
            && target.dataset.scheduleTime === dragged.dataset.scheduleTime) event.preventDefault();
    });
    document.addEventListener('drop', event => {
        const target = event.target.closest('[data-schedule-item]');
        if (!dragged || !target || target === dragged || target.parentNode !== dragged.parentNode
            || target.dataset.scheduleTime !== dragged.dataset.scheduleTime) return;
        event.preventDefault();
        const data = new FormData(dragged.querySelector('form[data-trip-form]'));
        data.set('target', target.dataset.scheduleItem);
        save(dragged.querySelector('[data-trip-drag]').dataset.tripDrag, data, 'Itinerary reordered.');
        dragged = null;
    });
    document.addEventListener('dragend', () => { dragged = null; });
}
