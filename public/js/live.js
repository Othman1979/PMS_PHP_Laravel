/* window.CmmsLive: live updates over Reverb when it is configured, otherwise polling. Reloads [data-live-reload] pages and fills the notification bell. */
(function () {
    const meta = document.querySelector('meta[name="cmms-live"]');
    if (!meta) return;
    const cfg = JSON.parse(meta.content);
    const T = cfg.t;
    const lang = document.documentElement.lang;
    const token = document.querySelector('meta[name="csrf-token"]').content;
    const stateCbs = [];
    let connected = false;
    let echo = null;

    const L = x => (x && typeof x === 'object') ? (x[lang] ?? x.ar ?? x.en ?? '') : (x ?? '');
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    function setState(on) {
        if (connected === on) return;
        connected = on;
        stateCbs.forEach(cb => cb(on));
    }

    async function getJson(url) {
        try {
            const res = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            return res.ok ? await res.json() : null;
        } catch {
            return null;
        }
    }

    function toast(title, body, url, { action, onAction, delay = 7000, autohide = true } = {}) {
        const el = document.createElement('div');
        el.className = 'toast';
        el.setAttribute('role', 'alert');
        el.innerHTML =
            '<div class="toast-header"><strong class="me-auto">' + esc(title) + '</strong>' +
            '<button type="button" class="btn-close" data-bs-dismiss="toast"></button></div>' +
            '<div class="toast-body">' + esc(body) +
            (url ? '<br><a href="' + esc(url) + '">' + esc(T.view) + '</a>' : '') +
            (action ? ' <button type="button" class="btn btn-sm btn-primary ms-2 toast-action">' + esc(action) + '</button>' : '') +
            '</div>';
        document.getElementById('toastZone').appendChild(el);
        el.querySelector('.toast-action')?.addEventListener('click', onAction);
        el.addEventListener('hidden.bs.toast', () => el.remove());
        new bootstrap.Toast(el, { delay, autohide }).show();
    }

    function connect() {
        const EchoCtor = typeof window.Echo === 'function' ? window.Echo : window.Echo?.default;
        if (!cfg.key || typeof EchoCtor !== 'function' || !window.Pusher) return;
        try {
            echo = new EchoCtor({
                broadcaster: 'reverb',
                key: cfg.key,
                wsHost: cfg.host,
                wsPort: cfg.port,
                wssPort: cfg.port,
                forceTLS: cfg.scheme === 'https',
                enabledTransports: ['ws', 'wss'],
                authEndpoint: cfg.authEndpoint,
                csrfToken: token,
            });
            const conn = echo.connector.pusher.connection;
            conn.bind('connected', () => setState(true));
            ['disconnected', 'unavailable', 'failed', 'error'].forEach(state => conn.bind(state, () => setState(false)));
        } catch (e) {
            console.warn('Live: unavailable', e);
            echo = null;
        }
    }

    function on(channel, event, cb) {
        echo?.private(channel).listen('.' + event, cb);
    }

    function isChanged(el) {
        if (el.type === 'file') return el.files.length > 0;
        if (el.type === 'checkbox' || el.type === 'radio') return el.checked !== el.defaultChecked;
        if (el.tagName === 'SELECT') {
            const options = [...el.options];
            if (el.multiple) return options.some(o => o.selected !== o.defaultSelected);
            return el.selectedIndex !== Math.max(0, options.findIndex(o => o.defaultSelected));
        }
        return el.value.trim() !== el.defaultValue.trim();
    }
    const hasUnsavedInput = () => [...document.querySelectorAll('input:not([type=hidden]), select, textarea')].some(el => el.form && isChanged(el));

    /* A form window open over the page must not be closed by a reload; wait until it closes. */
    function whenNoDialog(cb) {
        if (document.body.classList.contains('fdialog-open')) setTimeout(() => whenNoDialog(cb), 1000);
        else cb();
    }

    function wireReloads() {
        const els = [...document.querySelectorAll('[data-live-reload]')];
        if (!els.length) return;
        const watches = (el, id) => !el.dataset.liveSelf || el.dataset.liveSelf === '*' || el.dataset.liveSelf === String(id);
        let pending = false;

        function reload(announce) {
            if (pending) return;
            pending = true;
            whenNoDialog(() => {
                if (hasUnsavedInput()) {
                    toast(T.changed, T.updatedElsewhere, null, { autohide: false, action: T.refresh, onAction: () => location.reload() });
                } else if (announce) {
                    toast(T.changed, T.reloading, null, { delay: 1500 });
                    setTimeout(() => location.reload(), 1200);
                } else {
                    location.reload();
                }
            });
        }

        let since = cfg.now;
        setInterval(async () => {
            if (document.hidden || pending || connected) return;
            const changes = await getJson(cfg.changesUrl + '?since=' + encodeURIComponent(since));
            if (!changes) return;
            since = changes.now;
            if (changes.ids.some(id => els.some(el => watches(el, id)))) reload(false);
        }, 15000);
        els.forEach(el => on(el.dataset.liveReload, 'request.changed', d => { if (watches(el, d.id)) reload(true); }));
    }

    function wireBell() {
        const bell = document.getElementById('notifBell');
        if (!bell) return;
        const count = bell.querySelector('.notif-count');
        const list = document.getElementById('notifList');

        function setCount(n) {
            count.textContent = n > 99 ? '99+' : String(n);
            count.classList.toggle('d-none', !n);
        }
        async function load() {
            const inbox = await getJson(cfg.listUrl);
            if (inbox) setCount(inbox.unread);
            else if (list.querySelector('.notif-item')) return;
            list.innerHTML = (inbox?.items ?? []).map(n =>
                '<a class="dropdown-item notif-item' + (n.read ? '' : ' unread') + '" href="' + esc(cfg.openUrl.replace('__ID__', n.id)) + '">' +
                '<div class="fw-semibold text-wrap">' + esc(n.title) + '</div>' +
                (n.body ? '<div class="small text-muted text-wrap">' + esc(n.body) + '</div>' : '') +
                '<div class="small text-muted">' + esc(n.ago) + '</div></a>').join('') ||
                '<div class="dropdown-item-text text-muted small">' + esc(inbox ? T.none : T.error) + '</div>';
        }

        bell.addEventListener('show.bs.dropdown', load);
        document.getElementById('notifReadAll').addEventListener('click', async e => {
            e.preventDefault();
            await fetch(cfg.readAllUrl, { method: 'POST', headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' } });
            setCount(0);
            list.querySelectorAll('.unread').forEach(el => el.classList.remove('unread'));
        });
        window.addEventListener('pageshow', e => { if (e.persisted || performance.getEntriesByType('navigation')[0]?.type === 'back_forward') load(); });
        on('user.' + cfg.userId, 'notification', n => {
            load();
            toast(n.title, n.body || '', n.url);
            navigator.vibrate?.(60);
        });
        setInterval(() => { if (!document.hidden && !connected) load(); }, 60000);
    }

    connect();
    document.addEventListener('DOMContentLoaded', () => { wireReloads(); wireBell(); });

    window.CmmsLive = {
        get enabled() { return echo !== null; },
        L, on, toast, esc, getJson,
        onState(cb) { stateCbs.push(cb); cb(connected); },
    };
})();
