/* Adds a search box above every <select data-search="placeholder"> that narrows its options as you type.
 * Options are removed (not hidden) so filtering also works on iOS Safari. Typing never changes the selection.
 * select.allowOption = option => bool adds an extra filter; call select.selectSearch.refresh() after it changes. */
(function () {
    function norm(s) {
        return String(s || '').toLowerCase()
            .replace(/[\u064B-\u0652]/g, '')
            .replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي')
            .trim();
    }

    function enhance(select) {
        if (select.selectSearch) return;
        const all = [...select.options];
        const input = document.createElement('input');
        input.type = 'search';
        input.className = 'form-control form-control-sm mb-1 select-search';
        input.placeholder = select.dataset.search || '';
        input.autocomplete = 'off';
        input.setAttribute('aria-label', input.placeholder);
        select.before(input);

        const allowed = o => !select.allowOption || !o.value || select.allowOption(o);

        function refresh() {
            const q = norm(input.value);
            const current = select.value;
            const matches = o => !q || norm(o.textContent).includes(q);
            const pool = all.filter(allowed);
            const matched = pool.filter(o => !o.value || matches(o));
            const next = pool.some(o => o.value === current) ? current : (pool.find(o => !o.value)?.value ?? pool[0]?.value ?? '');
            select.replaceChildren(...pool.filter(o => matched.includes(o) || o.value === next));
            select.value = next;
            if (next !== current) select.dispatchEvent(new Event('change', { bubbles: true }));
        }

        input.addEventListener('input', refresh);
        input.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
        select.selectSearch = {
            refresh,
            clear: () => { input.value = ''; refresh(); },
        };
        refresh();
    }

    window.CmmsSelectSearch = { enhance, norm };
    document.querySelectorAll('select[data-search]').forEach(enhance);
})();
