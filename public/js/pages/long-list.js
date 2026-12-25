/* Long lists arrive a part at a time: the next rows are added when the end of the list comes near, or all of them with CmmsRows.all(). */
(function () {
    const body = document.querySelector('.page-main .table-responsive tbody');
    const KEY = 'cmms-rows:' + location.href;
    let more = document.querySelector('[data-more-rows]');
    let loading = null;

    async function load() {
        const response = await fetch(more.href);
        if (!response.ok || response.redirected) throw new Error('rows: ' + response.status);
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const next = page.querySelector('[data-more-rows]');
        body.append(...page.querySelectorAll('.page-main .table-responsive tbody > tr'));
        if (next) more.href = next.getAttribute('href');
        else more.parentElement.remove();
        more = next && more;
        document.dispatchEvent(new Event('rows-added'));
    }
    const loadMore = () => loading ??= load().finally(() => { loading = null; });

    window.CmmsRows = {
        get complete() { return !more; },
        async all() { while (more) await loadMore(); },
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
