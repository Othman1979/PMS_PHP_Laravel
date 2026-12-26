/* Fault report on a phone: what was typed is kept for a day, until the report is sent, so a lost connection or an expired session does not cost it. */
(function () {
    const DAY = 24 * 60 * 60 * 1000;
    const config = JSON.parse(document.currentScript.dataset.config);
    const form = document.querySelector('form[data-draft]');
    const key = form.dataset.draft;
    const notice = document.getElementById('draftNotice');
    const isTickable = el => el.type === 'checkbox' || el.type === 'radio';
    const fields = [...form.elements].filter(el => el.name && !['hidden', 'file', 'submit'].includes(el.type));
    const fieldKey = el => isTickable(el) ? el.name + '=' + el.value : el.name;
    const snapshot = () => Object.fromEntries(fields.map(el => [fieldKey(el), isTickable(el) ? el.checked : el.value]));
    const initial = JSON.stringify(snapshot());

    function save() {
        const values = snapshot();
        try {
            if (JSON.stringify(values) === initial) localStorage.removeItem(key);
            else localStorage.setItem(key, JSON.stringify({ at: Date.now(), values }));
        } catch { /* storage full or switched off */ }
    }
    function read() {
        try {
            const draft = JSON.parse(localStorage.getItem(key));
            return draft && Date.now() - draft.at < DAY ? draft.values : null;
        } catch {
            return null;
        }
    }

    const draft = read();
    if (draft && JSON.stringify(draft) !== initial) {
        fields.forEach(el => {
            const value = draft[fieldKey(el)];
            if (value === undefined) return;
            if (isTickable(el)) el.checked = value;
            else el.value = value;
        });
        notice.classList.replace('d-none', 'd-flex');
    }
    document.getElementById('draftDiscard').addEventListener('click', () => {
        try { localStorage.removeItem(key); } catch { /* storage switched off */ }
        location.reload();
    });

    form.addEventListener('input', save);
    /* The quick buttons fill the text by script, without an input event. */
    form.addEventListener('click', e => { if (e.target.closest('.quick-chip')) setTimeout(save); });
    form.addEventListener('submit', e => {
        save();
        if (navigator.onLine) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        alert(config.offline);
    }, true);
})();
