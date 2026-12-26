/* QR label printing: paper layout, choice of labels, and marking them as printed. */
(function () {
    const config = JSON.parse(document.currentScript.dataset.config);
    const STORAGE = 'cmms.labels';
    const byId = id => document.getElementById(id);
    const paper = { layout: byId('layout'), size: byId('size'), w: byId('lw'), h: byId('lh') };

    /* Shrinks the department name until it fits on one line of the roll label. */
    function fitDepartmentNames() {
        const isRoll = document.body.classList.contains('roll');
        document.querySelectorAll('.label .roll-dept').forEach(name => {
            name.style.fontSize = '';
            if (!isRoll) return;
            let px = parseFloat(getComputedStyle(name).fontSize);
            while (name.scrollWidth > name.clientWidth && px > 5) {
                px -= 0.5;
                name.style.fontSize = px + 'px';
            }
        });
    }

    function applyPaper() {
        const isRoll = paper.layout.value === 'roll';
        const isCustom = paper.size.value === 'custom';
        const [width, height] = isCustom ? [Number(paper.w.value) || 100, Number(paper.h.value) || 50] : paper.size.value.split('x');
        byId('sizeBox').hidden = !isRoll;
        byId('customBox').hidden = !isCustom;
        document.body.classList.toggle('roll', isRoll);
        document.documentElement.style.setProperty('--lw', width + 'mm');
        document.documentElement.style.setProperty('--lh', height + 'mm');
        byId('pageStyle').textContent = isRoll ? `@page { size: ${width}mm ${height}mm; margin: 0; }` : '@page { size: A4; margin: 10mm; }';
        byId('hint').textContent = config.hints[isRoll ? 'roll' : 'a4'];
        fitDepartmentNames();
    }

    try {
        const saved = JSON.parse(localStorage.getItem(STORAGE)) ?? {};
        Object.entries(paper).forEach(([key, field]) => { if (saved[key]) field.value = saved[key]; });
    } catch { /* storage switched off */ }
    Object.values(paper).forEach(field => field.addEventListener('input', () => {
        applyPaper();
        try {
            localStorage.setItem(STORAGE, JSON.stringify(Object.fromEntries(Object.entries(paper).map(([key, el]) => [key, el.value]))));
        } catch { /* storage switched off */ }
    }));

    const departments = [...document.querySelectorAll('.dept')].map(section => ({
        section,
        toggle: section.querySelector('[data-dept-toggle]'),
        labels: [...section.querySelectorAll('.label')],
    }));
    const box = label => label.querySelector('.pick');
    const shownLabels = () => departments.filter(d => !d.section.hidden).flatMap(d => d.labels);
    const selected = () => shownLabels().filter(label => box(label).checked);

    function refresh() {
        let isFirst = true;
        departments.forEach(({ section, toggle, labels }) => {
            const count = labels.filter(label => box(label).checked).length;
            const isPrinted = !section.hidden && count > 0;
            toggle.checked = count > 0 && count === labels.length;
            toggle.indeterminate = count > 0 && count < labels.length;
            section.querySelector('[data-dept-count]').textContent = count;
            section.classList.toggle('empty', count === 0);
            section.classList.toggle('page-break', isPrinted && !isFirst);
            if (isPrinted) isFirst = false;
            labels.forEach(label => label.classList.toggle('off', !box(label).checked));
        });
        byId('selCount').textContent = selected().length;
    }

    departments.forEach(({ toggle, labels }) => {
        toggle.addEventListener('change', () => {
            labels.forEach(label => { box(label).checked = toggle.checked; });
            refresh();
        });
        labels.forEach(label => label.addEventListener('click', e => {
            if (e.target !== box(label)) box(label).checked = !box(label).checked;
            refresh();
        }));
    });
    document.querySelectorAll('[data-select]').forEach(button => button.addEventListener('click', () => {
        const mode = button.dataset.select;
        shownLabels().forEach(label => { box(label).checked = mode === 'all' || (mode === 'unprinted' && label.dataset.printed !== '1'); });
        refresh();
    }));
    byId('deptPage')?.addEventListener('change', e => { location.href = e.target.value; });
    byId('deptFilter')?.addEventListener('change', e => {
        departments.forEach(({ section }) => { section.hidden = e.target.value !== '' && section.dataset.dept !== e.target.value; });
        refresh();
    });

    async function markPrinted(labels) {
        const response = await fetch(config.printedUrl, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, Accept: 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify({ labels: labels.map(label => ({ id: Number(label.dataset.id), code: label.dataset.code })) }),
        });
        if (!response.ok) throw new Error(response.statusText);
        const { ids, date } = await response.json();
        /* A long list starts with the labels not printed yet, so its first page now holds the next ones. */
        if (config.nextUrl) {
            location.href = config.nextUrl;
            return;
        }
        labels.filter(label => ids.includes(Number(label.dataset.id))).forEach(label => {
            const badge = label.querySelector('.printed');
            label.dataset.printed = '1';
            badge.textContent = config.printedOn.replace('__DATE__', date);
            badge.hidden = false;
            box(label).checked = false;
        });
        refresh();
    }

    byId('printBtn').addEventListener('click', () => {
        if (selected().length) window.print();
        else alert(config.noneSelected);
    });
    window.addEventListener('beforeprint', fitDepartmentNames);
    window.addEventListener('afterprint', () => {
        const printed = selected();
        /* Chrome fires afterprint while its dialog is still closing. */
        if (printed.length) setTimeout(() => {
            if (confirm(config.confirmPrinted.replace(':count', printed.length))) markPrinted(printed).catch(() => alert(config.error));
        }, 300);
    });

    applyPaper();
    refresh();
})();
