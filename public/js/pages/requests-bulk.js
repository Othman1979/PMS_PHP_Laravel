/* Requests list: the bar with the action for all ticked rows. Rows can arrive later (requests-live.js), so they are looked up each time. */
(function () {
    const form = document.getElementById('bulkForm');
    const all = document.getElementById('checkAll');
    const action = document.getElementById('bulkAction');
    const technician = document.getElementById('bulkTech');
    const note = form.elements.note;
    const optionalNote = note.placeholder;
    const boxes = () => [...document.querySelectorAll('.row-check')];

    function refresh() {
        const ticked = boxes().filter(box => box.checked).length;
        document.getElementById('bulkCount').textContent = ticked;
        form.classList.toggle('d-none', ticked === 0);
        form.classList.toggle('d-flex', ticked > 0);
    }
    function tickAll(on) {
        boxes().forEach(box => { box.checked = on; });
        all.checked = on;
        refresh();
    }
    function matchFieldsToAction() {
        const assigning = action.value === 'assign';
        const cancelling = action.value === 'cancel';
        technician.classList.toggle('d-none', !assigning);
        technician.querySelector('select').required = assigning;
        note.required = cancelling;
        note.placeholder = cancelling ? note.dataset.reason : optionalNote;
    }

    document.getElementById('requestRows').addEventListener('change', e => { if (e.target.classList.contains('row-check')) refresh(); });
    all.addEventListener('change', () => tickAll(all.checked));
    action.addEventListener('change', matchFieldsToAction);
    document.getElementById('bulkClear').addEventListener('click', () => {
        form.reset();
        matchFieldsToAction();
        tickAll(false);
    });
    matchFieldsToAction();
    refresh();
})();
