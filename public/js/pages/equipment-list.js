/* Ticked rows are sent to the label printing page. */
(function () {
    const form = document.getElementById('labelsForm');
    const all = document.querySelector('[data-select-all]');
    const boxes = () => [...document.querySelectorAll('input[name="ids[]"]')];

    function refresh() {
        const listed = boxes();
        const ticked = listed.filter(box => box.checked).length;
        form.querySelector('[data-selected-count]').textContent = ticked;
        form.hidden = ticked === 0;
        all.checked = ticked > 0 && ticked === listed.length && window.CmmsRows.complete;
        all.indeterminate = ticked > 0 && !all.checked;
        listed.forEach(box => box.closest('tr').classList.toggle('table-active', box.checked));
    }
    function tickAll(on) {
        boxes().forEach(box => { box.checked = on; });
        refresh();
    }

    /* "All" means the whole list, so the rows that are not here yet are fetched first. */
    all.addEventListener('change', async () => {
        const on = all.checked;
        all.disabled = true;
        try {
            if (on) await window.CmmsRows.all();
            tickAll(on);
        } catch {
            refresh();
        } finally {
            all.disabled = false;
        }
    });
    form.querySelector('[data-clear-selection]').addEventListener('click', () => tickAll(false));
    document.addEventListener('change', e => { if (e.target.name === 'ids[]') refresh(); });
    document.addEventListener('rows-added', refresh);
    refresh();
})();
