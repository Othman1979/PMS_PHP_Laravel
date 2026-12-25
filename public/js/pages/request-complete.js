/* Completion form: searchable spare-part rows, and a draft kept on the phone until the request is completed. */
(function () {
    const draftKey = document.currentScript.dataset.draft;
    const storage = {
        read() { try { return JSON.parse(localStorage.getItem(draftKey)); } catch { return null; } },
        write(draft) { try { localStorage.setItem(draftKey, JSON.stringify(draft)); } catch { /* storage full or switched off */ } },
        clear() { try { localStorage.removeItem(draftKey); } catch { /* storage switched off */ } },
    };
    const form = document.getElementById('completeForm');
    if (!form) {
        storage.clear();
        return;
    }

    const container = document.getElementById('partsContainer');
    const notice = document.getElementById('draftNotice');
    const more = document.getElementById('completeMore');
    const temporary = document.getElementById('is_temporary_repair');
    const dueDate = document.getElementById('permanent_repair_due');
    const partOptions = [...document.querySelectorAll('#partsList option')];
    const rows = () => [...container.querySelectorAll('.part-row')];
    const serverRows = rows().length;
    let nextIndex = serverRows;

    function syncTemporary() {
        document.getElementById('permanentDueBox').classList.toggle('d-none', !temporary.checked);
        dueDate.required = temporary.checked;
    }

    function syncPart(row) {
        const search = row.querySelector('.part-search');
        const id = row.querySelector('.part-id');
        const text = search.value.trim();
        const isUnchanged = id.value !== '' && text !== '' && text === search.defaultValue;
        if (!isUnchanged) id.value = partOptions.find(option => option.value === text)?.dataset.id ?? '';
        const quantity = row.querySelector('.part-qty');
        const isMissing = id.value === '' && (text !== '' || quantity.value !== '');
        search.classList.toggle('is-invalid', isMissing);
        search.setCustomValidity(isMissing ? container.dataset.pick : '');
        quantity.required = id.value !== '';
    }

    function addRow() {
        const row = rows()[0].cloneNode(true);
        row.querySelectorAll('input').forEach(input => {
            input.name = input.name.replace(/\d+/, nextIndex);
            input.defaultValue = '';
            input.value = '';
        });
        nextIndex++;
        container.appendChild(row);
        syncPart(row);
        return row;
    }

    const draftFields = () => [...form.elements].filter(el => el.name && el.type !== 'hidden' && !container.contains(el));
    const isTickable = el => el.type === 'checkbox' || el.type === 'radio';
    const fieldKey = el => isTickable(el) ? el.name + '=' + el.value : el.name;

    function snapshot() {
        const draft = Object.fromEntries(draftFields().map(el => [fieldKey(el), isTickable(el) ? el.checked : el.value]));
        draft.parts = rows()
            .map(row => ({ s: row.querySelector('.part-search').value, q: row.querySelector('.part-qty').value }))
            .filter(part => part.s || part.q);
        return draft;
    }

    function restore(draft) {
        draftFields().forEach(el => {
            const value = draft[fieldKey(el)];
            if (value === undefined) return;
            if (isTickable(el)) el.checked = value;
            else el.value = value;
        });
        rows().slice(1).forEach(row => row.remove());
        (draft.parts.length ? draft.parts : [{ s: '', q: '' }]).forEach((part, i) => {
            const row = i === 0 ? rows()[0] : addRow();
            row.querySelector('.part-search').value = part.s;
            row.querySelector('.part-qty').value = part.q;
            syncPart(row);
        });
        syncTemporary();
        more.open ||= [...more.querySelectorAll('input, textarea')].some(el => isTickable(el) ? el.checked : el.value !== el.defaultValue);
    }

    const initial = snapshot();
    const differs = draft => JSON.stringify(draft) !== JSON.stringify(initial);
    const save = () => {
        const draft = snapshot();
        if (differs(draft)) storage.write(draft);
        else storage.clear();
    };

    let timer = null;
    form.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(save, 300);
    });
    form.addEventListener('submit', () => {
        clearTimeout(timer);
        save();
    });
    container.addEventListener('input', e => {
        syncPart(e.target.closest('.part-row'));
    });
    form.addEventListener('invalid', () => { more.open = true; }, true);
    temporary.addEventListener('change', syncTemporary);
    document.getElementById('addPart').addEventListener('click', addRow);
    document.getElementById('draftDiscard').addEventListener('click', () => {
        storage.clear();
        restore(initial);
        notice.classList.replace('d-flex', 'd-none');
    });

    syncTemporary();
    const saved = storage.read();
    const draft = saved && { ...initial, ...saved };
    if (draft && differs(draft)) {
        restore(draft);
        notice.classList.replace('d-none', 'd-flex');
    }
})();
