/* Ignores a second press of the same send button while the first is still being answered, so nothing is saved twice. Forms with data-repeat opt out. */
(function () {
    const WAIT = 20000;
    let sent = new WeakMap();

    document.addEventListener('submit', e => {
        const form = e.target;
        const button = e.submitter ?? form;
        if (e.defaultPrevented || form.method !== 'post' || 'repeat' in form.dataset) return;
        if (Date.now() - (sent.get(button) ?? 0) < WAIT) e.preventDefault();
        else sent.set(button, Date.now());
    });
    window.addEventListener('pageshow', e => { if (e.persisted) sent = new WeakMap(); });
})();
