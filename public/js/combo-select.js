/* Turns every long <select> (more than 7 options) into a dropdown you can type into: typing any part of an
 * option's text narrows the list. The native select stays in the form as the source of truth, so scripts that
 * hide/disable options or set .value keep working. Opt out with data-no-search. */
(function () {
    const MIN_OPTIONS = 8;
    const EMPTY = document.currentScript?.dataset.empty || '—';
    const valueDesc = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');
    const indexDesc = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'selectedIndex');
    let uid = 0;

    function norm(s) {
        return String(s || '').toLowerCase()
            .replace(/[\u064B-\u0652]/g, '')
            .replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي')
            .trim();
    }

    function normChar(c) {
        return c.toLowerCase().replace(/[\u064B-\u0652]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي');
    }

    /* Label split into text nodes with the part matching q (already normalized) wrapped in <mark>. */
    function marked(label, q) {
        if (!q) return [label];
        let flat = '';
        const at = [];
        for (let i = 0; i < label.length; i++) {
            const c = normChar(label[i]);
            for (let k = 0; k < c.length; k++) at.push(i);
            flat += c;
        }
        const idx = flat.indexOf(q);
        if (idx < 0) return [label];
        const start = at[idx], end = at[idx + q.length - 1] + 1;
        const hit = document.createElement('mark');
        hit.className = 'combo-hit';
        hit.textContent = label.slice(start, end);
        return [label.slice(0, start), hit, label.slice(end)];
    }

    function eligible(select) {
        return !select.multiple && !select.combo && !select.hasAttribute('data-no-search')
            && !select.closest('.tabulator') && select.options.length >= MIN_OPTIONS;
    }

    function enhance(select) {
        if (!eligible(select)) return;
        const listId = 'combo-list-' + (++uid);
        const wrap = document.createElement('div');
        wrap.className = 'combo';
        const input = document.createElement('input');
        input.type = 'text';
        input.className = select.className.replace(/\bform-select-sm\b/, 'form-select-sm') + ' combo-input';
        input.setAttribute('form', 'combo-none');
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-expanded', 'false');
        input.setAttribute('aria-controls', listId);
        input.setAttribute('aria-autocomplete', 'list');
        input.autocomplete = 'off';
        const label = select.id && document.querySelector('label[for="' + CSS.escape(select.id) + '"]');
        if (label) input.setAttribute('aria-label', label.textContent.trim());
        const list = document.createElement('div');
        list.className = 'dropdown-menu combo-list';
        list.id = listId;
        list.setAttribute('role', 'listbox');
        select.before(wrap);
        wrap.append(input, list, select);
        select.classList.add('combo-native');
        select.tabIndex = -1;

        let open = false, active = -1, items = [];

        const text = o => o ? o.textContent.trim() : '';
        const sync = () => {
            if (!open) input.value = text(select.selectedOptions[0]);
            input.disabled = select.disabled;
            input.classList.toggle('is-invalid', select.classList.contains('is-invalid'));
        };

        function render() {
            const q = norm(open ? input.value : '');
            items = [];
            list.replaceChildren();
            for (const node of select.children) {
                const group = node.tagName === 'OPTGROUP' ? node : null;
                const options = (group ? [...group.children] : [node]).filter(o => o.tagName === 'OPTION' && !o.hidden && !o.disabled && (!q || norm(o.textContent).includes(q)));
                if (!options.length) continue;
                if (group) {
                    const h = document.createElement('h6');
                    h.className = 'dropdown-header';
                    h.textContent = group.label;
                    list.append(h);
                }
                for (const o of options) {
                    const b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'dropdown-item text-wrap' + (o.selected ? ' active' : '');
                    b.setAttribute('role', 'option');
                    b.id = listId + '-' + items.length;
                    b.setAttribute('aria-selected', o.selected ? 'true' : 'false');
                    b.tabIndex = -1;
                    b.append(...marked(text(o) || '\u00a0', q));
                    b.addEventListener('mousedown', e => e.preventDefault());
                    b.addEventListener('click', () => choose(o));
                    list.append(b);
                    items.push({ b, o });
                }
            }
            if (!items.length) {
                const empty = document.createElement('div');
                empty.className = 'combo-empty';
                empty.textContent = EMPTY;
                list.append(empty);
            }
            active = items.findIndex(i => i.o.selected);
            if (q || active < 0) active = items.length ? 0 : -1;
            highlight();
        }

        function highlight() {
            items.forEach((i, n) => i.b.classList.toggle('combo-active', n === active));
            if (items[active]) {
                input.setAttribute('aria-activedescendant', items[active].b.id);
                items[active].b.scrollIntoView({ block: 'nearest' });
            } else {
                input.removeAttribute('aria-activedescendant');
            }
        }

        function show(keepTyped) {
            if (open || select.disabled) return;
            open = true;
            wrap.classList.add('is-open');
            input.setAttribute('aria-expanded', 'true');
            list.classList.add('show');
            input.placeholder = text(select.selectedOptions[0]);
            if (!keepTyped) input.value = '';
            render();
        }

        function hide() {
            if (!open) return;
            open = false;
            wrap.classList.remove('is-open');
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            list.classList.remove('show');
            input.placeholder = '';
            sync();
        }

        function choose(o) {
            const changed = !o.selected;
            valueDesc.set.call(select, o.value);
            hide();
            if (changed) {
                select.dispatchEvent(new Event('input', { bubbles: true }));
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }

        input.addEventListener('beforeinput', () => { if (!open) { input.value = ''; show(true); } });
        input.addEventListener('click', () => show());
        input.addEventListener('blur', hide);
        input.addEventListener('input', () => { if (!open) show(true); render(); });
        input.addEventListener('keydown', e => {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                if (!open) { show(); return; }
                if (!items.length) return;
                active = (active + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
                highlight();
            } else if (e.key === 'Enter') {
                e.preventDefault();
                if (open && items[active]) choose(items[active].o);
            } else if (e.key === 'Escape' && open) {
                e.preventDefault();
                e.stopPropagation();
                hide();
            }
        });

        Object.defineProperty(select, 'value', { configurable: true, get() { return valueDesc.get.call(this); }, set(v) { valueDesc.set.call(this, v); sync(); } });
        Object.defineProperty(select, 'selectedIndex', { configurable: true, get() { return indexDesc.get.call(this); }, set(v) { indexDesc.set.call(this, v); sync(); } });
        select.addEventListener('change', sync);
        select.addEventListener('focus', () => input.focus());
        select.addEventListener('invalid', () => input.classList.add('is-invalid'));
        select.form?.addEventListener('reset', () => setTimeout(sync));
        new MutationObserver(sync).observe(select, { attributes: true, attributeFilter: ['disabled', 'class'], childList: true, subtree: true });
        select.combo = { sync, input };
        sync();
    }

    function scan(root) {
        (root.matches?.('select') ? [root] : [...(root.querySelectorAll?.('select') || [])]).forEach(enhance);
    }

    window.CmmsCombo = { enhance, scan, norm };
    scan(document);
    new MutationObserver(records => records.forEach(r => r.addedNodes.forEach(n => n.nodeType === 1 && scan(n))))
        .observe(document.body, { childList: true, subtree: true });
})();
