// Progressive enhancement of the existing admin Blade workspace only.
const periodForm = document.querySelector('.admin-period');
const root = document.querySelector('[data-admin-api]');
if (root) {
    const content = root.querySelector('[data-admin-content]');
    let feedback, timer;
    const tab = root.dataset.tab;
    const base = new URL('./', root.dataset.endpoint);
    let busy = false;
    let generation = 0;
    const show = (message, failed = false) => {
        clearTimeout(timer);
        feedback?.remove();
        if (!message) return;
        feedback = document.createElement('p');
        feedback.className = failed ? 'flash-toast flash-toast--error' : 'flash-toast';
        feedback.setAttribute('role', failed ? 'alert' : 'status');
        feedback.textContent = message;
        document.body.append(feedback);
        timer = setTimeout(() => feedback.remove(), 4000);
    };
    async function request(path, options = {}) {
        const response = await fetch(new URL(path, base), {
            credentials: 'same-origin', cache: 'no-store', ...options,
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': root.dataset.csrf, ...options.headers },
        });
        const data = await response.json().catch(() => null);
        if (!response.ok || !data) {
            const messages = Object.values(data?.errors || {}).flat().join(' ');
            throw new Error(response.status === 401 ? 'Your session has expired. Sign in again.' :
                response.status === 419 ? 'Your session token has expired. Reload the page.' :
                messages || data?.message || `Request failed (${response.status}).`);
        }
        return data;
    }
    async function load(url = new URL(location.href), updateHistory = false) {
        const current = ++generation;
        const params = new URLSearchParams(url.search);
        for (const key of ['from','to']) {
            params.set(key, periodForm.elements[key].defaultValue);
        }
        params.set('render', '1');
        const data = await request(`${tab}?${params}`);
        if (current !== generation) return;
        if (tab === 'overview') {
            document.querySelectorAll('[data-admin-metric]').forEach(metric => {
                const value = data.counts[metric.dataset.adminMetric];
                if (value !== undefined) metric.textContent = value;
            });
        } else {
            if (typeof data.html !== 'string') throw new Error('Invalid dashboard response.');
            // Server-rendered Blade fragment: existing escaped markup, no client-side interpolation.
            content.innerHTML = data.html;
            document.dispatchEvent(new Event('admin:content-updated'));
        }
        if (updateHistory) history.pushState(null, '', url);
        if (periodForm) {
            const reset = new URL(periodForm.action);
            reset.searchParams.set('reset_period', '1');
            periodForm.querySelectorAll('input[type=hidden]').forEach(input => input.remove());
            for (const key of ['q','status','sort']) {
                if (!params.get(key)) continue;
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = key;
                input.value = params.get(key);
                periodForm.append(input);
                reset.searchParams.set(key, input.value);
            }
            periodForm.querySelector('a').href = reset;
        }
    }
    async function run(action) {
        if (busy) return;
        busy = true;
        root.setAttribute('aria-busy', 'true');
        show('');
        try { await action(); } catch (error) { show(error.message, true); }
        finally { busy = false; root.removeAttribute('aria-busy'); }
    }
    root.addEventListener('submit', event => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        const url = new URL(form.action);
        if (url.origin !== location.origin) return;
        const method = form.method.toUpperCase();
        const manage = url.pathname.match(/\/admin\/manage\/([a-z]+)(?:\/(\d+))?$/);
        const read = /\/account\/notifications\/read$/.test(url.pathname);
        if (method !== 'GET' && !manage && !read) return;
        event.preventDefault();
        run(async () => {
            if (method === 'GET') {
                url.search = new URLSearchParams(new FormData(form)).toString();
                await load(url, true);
                return;
            }
            const path = read ? 'notifications/read' : `manage/${manage[1]}${manage[2] ? '/' + manage[2] : ''}`;
            const buttons = [...form.querySelectorAll('button[type="submit"], button:not([type])')];
            buttons.forEach(button => button.disabled = true);
            try {
                // POST multipart supports uploaded images on PHP; the API also accepts PATCH for JSON clients.
                const result = await request(path, { method: 'POST', body: new FormData(form) });
                try { await load(); show(result.message); }
                catch (error) { show(`${result.message} Refresh failed: ${error.message}`, true); }
            } finally { buttons.forEach(button => button.disabled = false); }
        });
    });
    root.addEventListener('click', event => {
        const anchor = event.target.closest('a');
        if (!anchor || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const url = new URL(anchor.href);
        if (url.origin !== location.origin) return;
        if (anchor.closest('.pagination')) {
            event.preventDefault();
            run(() => load(url, true));
            return;
        }
        const evidence = url.pathname.match(/\/admin\/evidence\/(\d+)$/);
        const license = url.pathname.match(/\/provider\/license\/(\d+)$/);
        if (!evidence && !license) return;
        event.preventDefault();
        run(async () => {
            const response = await fetch(new URL(evidence ? `evidence/${evidence[1]}` : `licenses/${license[1]}`, base), {
                credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' },
            });
            if (!response.ok) throw new Error(`Download failed (${response.status}).`);
            const blobUrl = URL.createObjectURL(await response.blob());
            const download = document.createElement('a');
            const disposition = response.headers.get('Content-Disposition') || '';
            download.href = blobUrl;
            download.download = disposition.match(/filename="?([^";]+)"?/i)?.[1] || 'document';
            document.body.append(download);
            download.click();
            download.remove();
            setTimeout(() => URL.revokeObjectURL(blobUrl), 1000);
        });
    });
    window.addEventListener('popstate', () => run(() => load()));
    // Lists are already server-rendered. Replacing them on startup discards early input.
    if (tab === 'overview') run(() => load());
}

if (periodForm) {
    const {from, to} = periodForm.elements;
    const sync = () => { to.min = from.value; };
    from.addEventListener('input', sync);
    sync();
}
