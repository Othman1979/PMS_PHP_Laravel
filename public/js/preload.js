/* Asks for the next page while its link is being pointed at or touched, and drops it after a few seconds so nobody gets an old page. */
(function () {
    if (!HTMLScriptElement.supports?.('speculationrules') || navigator.connection?.saveData || document.body.classList.contains('in-dialog')) return;
    const KEEP = 8000;
    const REST = 80;
    /* Forms open in a window over the page; the others download something or mark a notification as read. */
    const NEVER = /\/(create|edit|receive|password|open|template|export\/\w+)\/?$/;
    const asked = new Set();
    let timer = null;

    function ask(link) {
        const url = new URL(link.href);
        url.hash = '';
        /* An address with a query can change the remembered filters. */
        if (url.origin !== location.origin || url.search || url.pathname === location.pathname || NEVER.test(url.pathname)) return;
        if (link.target || link.hasAttribute('download') || asked.has(url.href)) return;
        asked.add(url.href);
        const rules = document.createElement('script');
        rules.type = 'speculationrules';
        rules.textContent = JSON.stringify({ prefetch: [{ urls: [url.href], eagerness: 'immediate' }] });
        document.head.append(rules);
        setTimeout(() => { rules.remove(); asked.delete(url.href); }, KEEP);
    }

    document.addEventListener('pointerover', e => {
        clearTimeout(timer);
        const link = e.target.closest('a[href]');
        if (link) timer = setTimeout(ask, REST, link);
    }, { passive: true });
    document.addEventListener('pointerdown', e => {
        const link = e.target.closest('a[href]');
        if (link) ask(link);
    }, { passive: true });
})();
