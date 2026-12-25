/* New purchase request: fills a row from the chosen spare part and adds rows. */
(function () {
    const { parts, inStock, priceMissing } = JSON.parse(document.currentScript.dataset.config);
    const items = document.getElementById('items');

    function fillFromPart(row) {
        const field = name => row.querySelector('.part-' + name);
        const part = parts.find(p => p.name === field('name').value.trim());
        const withoutPrice = Boolean(part) && !part.unitCost;
        const stock = field('stock');
        field('id').value = part ? part.id : '';
        stock.textContent = part ? inStock + ': ' + part.quantity + (withoutPrice ? ' — ' + priceMissing : '') : '';
        stock.classList.toggle('text-danger', withoutPrice);
        stock.classList.toggle('text-muted', !withoutPrice);
        fill(field('number'), part?.partNumber);
        fill(field('unit'), part?.unit);
        fill(field('price'), part?.unitCost);
    }

    /* Replaces what an earlier part filled in, and never what someone typed. */
    function fill(input, value) {
        if (input.value && Number(input.value) !== 0 && input.value !== input.dataset.filled) return;
        input.value = input.dataset.filled = value || '';
    }

    items.addEventListener('input', e => {
        if (e.target.classList.contains('part-name')) fillFromPart(e.target.closest('.item-row'));
    });

    document.getElementById('addItem').addEventListener('click', () => {
        const prefix = 'items[' + Date.now() + ']';
        const renumber = text => text.replace(/items\[\d+\]/, prefix);
        const row = items.querySelector('.item-row').cloneNode(true);
        row.querySelectorAll('label').forEach(label => { label.htmlFor = renumber(label.htmlFor); });
        row.querySelectorAll('.is-invalid').forEach(input => input.classList.remove('is-invalid'));
        row.querySelectorAll('span.text-danger').forEach(error => error.remove());
        row.querySelectorAll('input').forEach(input => {
            input.name = renumber(input.name);
            if (input.id) input.id = renumber(input.id);
            input.value = input.classList.contains('part-qty') ? '1' : '';
            delete input.dataset.filled;
        });
        items.appendChild(row);
        fillFromPart(row);
    });
})();
