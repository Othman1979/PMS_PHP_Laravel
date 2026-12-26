/* Long lists arrive a part at a time: the next rows are added when the end of the list comes near, or all of them with CmmsRows.all(). CmmsRows.refresh() reads the rows again after a change elsewhere. */
(function () {
    const body = document.querySelector('.page-main .table-responsive tbody');
    const KEY = 'cmms-rows:' + location.href;
    let more = document.querySelector('[data-more-rows]');
    let busy = null;
    let refreshing = null;

    async function read(url) {
        const response = await fetch(url);
        if (!response.ok || response.redirected) throw new Error('rows: ' + response.status);
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        return {
            rows: [...page.querySelectorAll('.page-main .table-responsive tbody > tr')],
            next: page.querySelector('[data-more-rows]')?.getAttribute('href'),
            total: page.querySelector('[data-total]')?.textContent,
        };
    }
    function setNext(next) {
        if (next) more.href = next;
        else more?.parentElement.remove();
        more = next ? more : null;
        document.dispatchEvent(new Event('rows-added'));
    }
    const once = job => busy ??= job().finally(() => { busy = null; });
    const loadMore = () => once(async () => {
        const page = await read(more.href);
        body.append(...page.rows);
        setNext(page.next);
    });

    /* As many rows as are shown now; the ticked ones stay ticked. */
    async function reread() {
        const wanted = more ? body.rows.length : Infinity;
        const first = await read(location.href);
        const rows = first.rows;
        let next = first.next;
        while (next && rows.length < wanted) {
            const page = await read(next);
            rows.push(...page.rows);
            next = page.next;
        }
        const ticked = new Set([...body.querySelectorAll('input:checked')].map(box => box.value));
        rows.forEach(row => row.querySelectorAll('input[type=checkbox]').forEach(box => { box.checked = ticked.has(box.value); }));
        body.replaceChildren(...rows);
        document.querySelector('[data-total]')?.replaceChildren(first.total);
        setNext(next);
    }

    window.CmmsRows = {
        get complete() { return !more; },
        async all() { while (more) await loadMore(); },
        /* Changes that come together are read together. */
        refresh: () => refreshing ??= new Promise(resolve => { setTimeout(resolve, 300); }).then(async () => {
            while (busy) await busy.catch(() => {});
            refreshing = null;
            await once(reread);
        }),
    };
    if (!more) return;

    const link = more;
    const near = new IntersectionObserver(([end]) => {
        if (!end.isIntersecting) return;
        near.unobserve(link);
        loadMore().then(() => { if (more) near.observe(link); }).catch(console.warn);
    }, { rootMargin: '1000px' });
    near.observe(link);
    link.addEventListener('click', e => {
        e.preventDefault();
        loadMore().then(() => { if (more) near.observe(link); }).catch(() => { location.href = link.href; });
    });

    /* After a reload or Back the list is as long as it was, so the place on the page is found again. */
    window.addEventListener('pagehide', () => sessionStorage.setItem(KEY, JSON.stringify({ rows: body.rows.length, top: window.scrollY })));
    const visit = performance.getEntriesByType('navigation')[0]?.type;
    const before = JSON.parse(sessionStorage.getItem(KEY));
    if (before?.rows > body.rows.length && (visit === 'reload' || visit === 'back_forward')) {
        (async () => {
            while (more && body.rows.length < before.rows) await loadMore();
            window.scrollTo({ top: before.top, behavior: 'instant' });
        })().catch(console.warn);
    }
})();
