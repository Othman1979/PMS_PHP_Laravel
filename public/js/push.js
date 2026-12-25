(function () {
    if (!('serviceWorker' in navigator)) return;
    const user = document.currentScript.dataset.user;
    const swReady = navigator.serviceWorker.register('/sw.js', { scope: '/' }).then(() => navigator.serviceWorker.ready);
    const btn = document.getElementById('pushToggle');
    if (!btn) return;

    const SYNC_KEY = 'cmms-push-sync';
    const t = btn.dataset;
    const token = document.querySelector('meta[name="csrf-token"]').content;
    const isIos = /iphone|ipad|ipod/i.test(navigator.userAgent);
    const standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    const supported = 'PushManager' in window && 'Notification' in window;

    function post(url, body) {
        return fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
            body: body ? JSON.stringify(body) : null
        });
    }

    async function sendSubscription(sub) {
        const { endpoint, keys } = sub.toJSON();
        const res = await post('/push/subscribe', { endpoint, p256dh: keys.p256dh, auth: keys.auth });
        if (res.ok) localStorage.setItem(SYNC_KEY, syncMark(sub));
        return res.ok;
    }

    /* One subscription belongs to one user on the server, so another login on this device must send it again. */
    const syncMark = sub => [user, new Date().toDateString(), sub.endpoint].join('|');

    function b64ToUint8(base64) {
        const padded = base64 + '='.repeat((4 - base64.length % 4) % 4);
        return Uint8Array.from(atob(padded.replace(/-/g, '+').replace(/_/g, '/')), c => c.charCodeAt(0));
    }

    function setState(on) {
        t.on = on ? '1' : '0';
        btn.querySelector('.push-label').textContent = on ? t.labelTest : t.labelEnable;
        btn.classList.toggle('btn-warning', !on);
        btn.classList.toggle('btn-subtle', on);
        btn.title = on ? t.labelOn : t.labelEnable;
    }

    async function refresh() {
        const sub = supported && await (await swReady).pushManager.getSubscription();
        const on = Boolean(sub) && Notification.permission === 'granted';
        setState(on);
        if (on && localStorage.getItem(SYNC_KEY) !== syncMark(sub)) await sendSubscription(sub);
    }

    async function enable() {
        if (!supported) return alert(isIos && !standalone ? t.msgIos : t.msgUnsupported);
        if (await Notification.requestPermission() !== 'granted') return alert(t.msgDenied);
        const { pushManager } = await swReady;
        const { publicKey } = await (await fetch('/push/public-key')).json();
        const sub = await pushManager.getSubscription()
            ?? await pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: b64ToUint8(publicKey) });
        if (!await sendSubscription(sub)) return alert(t.msgError);
        setState(true);
        alert(t.msgEnabled);
    }

    btn.addEventListener('click', async () => {
        btn.disabled = true;
        try {
            await (t.on === '1' ? post('/push/test') : enable());
        } catch (e) {
            console.error(e);
            alert(t.msgError);
        } finally {
            btn.disabled = false;
        }
    });

    btn.classList.remove('d-none');
    refresh().catch(console.error);
})();
