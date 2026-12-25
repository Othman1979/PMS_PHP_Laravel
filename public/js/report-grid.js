/* Report table built on Tabulator: sorting, column filters, grouping with totals, paging, column chooser, search and print. */
(function () {
    const cfg = JSON.parse(document.getElementById('reportData').textContent);
    const L = cfg.lang;
    const BADGES = {
        'bg-success': '#107c10', 'bg-danger': '#c42b1c', 'bg-warning text-dark': '#fcd116', 'bg-primary': '#1c2b45',
        'bg-secondary': '#5a6270', 'bg-dark': '#141a24', 'bg-info text-dark': '#5cc3dc', 'bg-orange': '#ca5010',
        'bg-light text-dark border': '#f5f4f0', 'bg-primary-subtle text-primary-emphasis border border-primary': '#e9edf3',
    };
    const DECIMALS = { int: 0, money: 2, percent: 1, hours: 1 };

    const isEmpty = value => value === null || value === undefined || value === '';
    const esc = window.CmmsLive.esc;

    function number(value, type) {
        if (isEmpty(value)) return '';
        const digits = DECIMALS[type];
        return Number(value).toLocaleString('en-US', { minimumFractionDigits: digits, maximumFractionDigits: digits }) + (type === 'percent' ? '%' : '');
    }

    function badge(value, color) {
        if (isEmpty(value)) return '';
        const hex = color?.startsWith('#') ? color : BADGES[color] ?? '#5a6270';
        const [r, g, b] = hex.match(/\w\w/g).map(part => parseInt(part, 16));
        const text = (r * 299 + g * 587 + b * 114) / 1000 > 150 ? '#141a24' : '#fff';
        return '<span class="badge" style="background:' + esc(hex) + ';color:' + text + '">' + esc(value) + '</span>';
    }

    function link(value, url) {
        if (isEmpty(value)) return '-';
        return url ? '<a href="' + esc(url) + '">' + esc(value) + '</a>' : esc(value);
    }

    function column(c, index) {
        const def = { title: c.label, field: c.key, visible: c.visible !== false, headerFilter: 'input', headerFilterPlaceholder: L.filter, minWidth: 80, headerTooltip: true };
        const other = (cell, key) => cell.getRow().getData()[key];
        if (c.width) def.width = c.width;
        if (c.type in DECIMALS) {
            Object.assign(def, { sorter: 'number', hozAlign: 'right', headerHozAlign: 'right', cssClass: 'rg-num', formatter: cell => number(cell.getValue(), c.type) });
            if (c.total && (c.type === 'int' || c.type === 'money')) {
                Object.assign(def, { bottomCalc: 'sum', bottomCalcFormatter: cell => number(cell.getValue(), c.type) });
            }
        } else if (c.type === 'date') {
            Object.assign(def, { sorter: 'string', hozAlign: 'center', cssClass: 'rg-num' });
        } else if (c.type === 'link') {
            Object.assign(def, { cssClass: 'rg-num', formatter: cell => link(cell.getValue(), other(cell, c.urlKey)) });
        } else if (c.type === 'badge') {
            Object.assign(def, { hozAlign: 'center', formatter: cell => badge(cell.getValue(), other(cell, c.colorKey)) });
        } else {
            def.tooltip = true;
        }
        if (index === 0 && !def.bottomCalc) Object.assign(def, { bottomCalc: () => L.total, bottomCalcFormatter: 'plaintext' });
        return def;
    }

    const filters = Object.entries(cfg.filters).map(([name, value]) => '<span>' + esc(name) + ': ' + esc(value) + '</span>').join(' · ');
    const table = new Tabulator('#reportGrid', {
        data: cfg.rows,
        columns: cfg.columns.map(column),
        layout: 'fitDataStretch',
        textDirection: cfg.rtl ? 'rtl' : 'ltr',
        locale: cfg.locale,
        langs: {
            [cfg.locale]: {
                groups: { item: L.item, items: L.items },
                data: { loading: L.loading, error: 'Error' },
                pagination: {
                    page_size: L.pageSize, page_title: L.pageSize, first: L.first, first_title: L.first, last: L.last, last_title: L.last,
                    prev: L.prev, prev_title: L.prev, next: L.next, next_title: L.next, all: L.all,
                    counter: { showing: L.showing, of: L.of, rows: L.rows, pages: L.pages },
                },
            },
        },
        pagination: true,
        paginationSize: 25,
        paginationSizeSelector: [10, 25, 50, 100, true],
        paginationCounter: 'rows',
        movableColumns: true,
        columnCalcs: 'both',
        groupBy: cfg.groupBy || false,
        groupStartOpen: true,
        groupToggleElement: 'header',
        groupHeader: (value, count) => esc(isEmpty(value) ? '-' : value) + ' <span class="rg-count">' + count + ' ' + esc(L.rows) + '</span>',
        placeholder: L.noData,
        printAsHtml: true,
        printRowRange: 'all',
        printStyled: true,
        printHeader: '<div class="rg-print-head"><div class="rg-print-company">' + esc(cfg.company) + '</div><h2>' + esc(cfg.title) + '</h2><div class="rg-print-filters">' + filters + '</div></div>',
        printFooter: '<div class="rg-print-foot">' + esc(L.generatedAt) + ': ' + new Date().toLocaleString(cfg.locale === 'ar' ? 'ar-EG-u-nu-latn' : 'en-GB') + '</div>',
    });

    document.getElementById('reportGroup').addEventListener('change', e => table.setGroupBy(e.target.value || false));

    let timer = null;
    document.getElementById('reportSearch').addEventListener('input', e => {
        clearTimeout(timer);
        const term = e.target.value.trim().toLowerCase();
        timer = setTimeout(() => {
            if (term) table.setFilter(row => Object.values(row).some(value => String(value ?? '').toLowerCase().includes(term)));
            else table.clearFilter(false);
        }, 150);
    });

    cfg.columns.forEach(c => {
        const label = document.createElement('label');
        label.className = 'dropdown-item d-flex align-items-center gap-2';
        label.innerHTML = '<input type="checkbox" class="form-check-input m-0"' + (c.visible !== false ? ' checked' : '') + '> <span>' + esc(c.label) + '</span>';
        label.firstChild.addEventListener('change', e => {
            table.getColumn(c.key)[e.target.checked ? 'show' : 'hide']();
            table.redraw(true);
        });
        document.getElementById('reportColumns').appendChild(label);
    });

    /* Wide reports print landscape with a smaller font, so the last columns are not cut off. */
    const pageStyle = document.head.appendChild(document.createElement('style'));
    document.getElementById('reportPrint').addEventListener('click', () => {
        const visible = table.getColumns().filter(c => c.isVisible()).length;
        document.body.classList.toggle('rg-print-wide', visible > 7);
        document.body.classList.toggle('rg-print-xwide', visible > 11);
        pageStyle.textContent = '@media print { @page { size: A4 ' + (visible > 7 ? 'landscape' : 'portrait') + '; margin: 8mm; } }';
        table.print('all', true);
    });
})();
