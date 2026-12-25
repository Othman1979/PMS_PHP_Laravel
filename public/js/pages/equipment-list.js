/* Ticked rows are sent to the label printing page. */
(function () {
    const form = document.getElementById('labelsForm');
    const all = document.querySelector('[data-select-all]');
    const boxes = [...document.querySelectorAll('input[name="ids[]"]')];

    function refresh() {
        const ticked = boxes.filter(box => box.checked).length;
        form.querySelector('[data-selected-count]').textContent = ticked;
        form.hidden = ticked === 0;
        all.checked = ticked > 0 && ticked === boxes.length;
        all.indeterminate = ticked > 0 && ticked < boxes.length;
        boxes.forEach(box => box.closest('tr').classList.toggle('table-active', box.checked));
    }
    function tickAll(on) {
        boxes.forEach(box => { box.checked = on; });
        refresh();
    }

    all.addEventListener('change', () => tickAll(all.checked));
    form.querySelector('[data-clear-selection]').addEventListener('click', () => tickAll(false));
    boxes.forEach(box => box.addEventListener('change', refresh));
    refresh();
})();
