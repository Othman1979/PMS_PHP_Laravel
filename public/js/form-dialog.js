/* Opens add/edit forms (addresses ending in FORM_PATH) in a window over the current page. The form itself runs in an iframe. */
(function () {
    const FORM_PATH = /\/(create|edit|receive|password)\/?$/;
    const closeLabel = document.currentScript.dataset.closeLabel;
    if (!closeLabel) return;

    /* The address of a normal click on a link inside this site, otherwise null. */
    function clickedUrl(e) {
        const link = e.target.closest('a[href]');
        if (!link || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return null;
        if (link.target || link.hasAttribute('download') || 'noDialog' in link.dataset || link.getAttribute('href').startsWith('#')) return null;
        const url = new URL(link.href, location.href);
        return url.origin === location.origin ? url : null;
    }
    const isForm = url => FORM_PATH.test(url.pathname);

    function inDialog(url) {
        const address = new URL(url);
        address.searchParams.set('dialog', '1');
        return address.href;
    }

    if (document.body.classList.contains('in-dialog')) {
        const host = window.parent !== window && window.parent.CmmsFormDialog;
        if (!host) {
            const page = new URL(location.href);
            page.searchParams.delete('dialog');
            location.replace(page.href);
            return;
        }
        document.querySelectorAll('form').forEach(form => form.insertAdjacentHTML('beforeend', '<input type="hidden" name="_dialog" value="1">'));
        document.addEventListener('click', e => {
            const url = clickedUrl(e);
            if (!url) return;
            e.preventDefault();
            if (isForm(url)) location.href = inDialog(url);
            else if (e.target.closest('form')) host.close();
            else host.navigate(url.href);
        });
        document.addEventListener('keydown', e => {
            if (e.key === 'Escape' && !document.querySelector('.dropdown-menu.show')) host.close();
        });
        return;
    }

    let overlay = null;
    let frame = null;
    let loads = 0;
    let lastFocus = null;
    const resizeObserver = new ResizeObserver(fit);

    function fit() {
        const root = frame?.contentDocument?.documentElement;
        if (root) frame.style.height = root.scrollHeight + 'px';
    }

    function build() {
        overlay = document.createElement('div');
        overlay.className = 'fdialog-backdrop';
        overlay.innerHTML =
            '<div class="fdialog" role="dialog" aria-modal="true" aria-labelledby="fdialogTitle">' +
            '<div class="fdialog-titlebar"><span class="fdialog-title" id="fdialogTitle"></span>' +
            '<button type="button" class="fdialog-close"><svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M5 5l14 14M19 5L5 19"/></svg></button></div>' +
            '<div class="fdialog-body"><div class="fdialog-loading"><span class="spinner-border spinner-border-sm"></span></div>' +
            '<iframe class="fdialog-frame" title=""></iframe></div></div>';
        const button = overlay.querySelector('.fdialog-close');
        button.setAttribute('aria-label', closeLabel);
        button.title = closeLabel;
        button.addEventListener('click', close);
        frame = overlay.querySelector('.fdialog-frame');
        frame.addEventListener('load', onFrameLoad);
        document.body.appendChild(overlay);
    }

    function onFrameLoad() {
        const doc = frame?.contentDocument;
        if (!doc?.body || doc.URL === 'about:blank' || doc.body.hasAttribute('data-dialog-close')) return;
        if (!doc.body.classList.contains('in-dialog')) {
            navigate(frame.contentWindow.location.href);
            return;
        }
        loads++;
        overlay.querySelector('.fdialog').dataset.size = doc.body.dataset.dialogSize || 'md';
        overlay.classList.remove('is-loading');

        const main = doc.querySelector('.dialog-main');
        const heading = main.querySelector('h1, h2');
        const title = heading ? heading.textContent.trim() : doc.title;
        if (heading) {
            const isAlone = heading.parentElement !== main && heading.parentElement.children.length === 1;
            (isAlone ? heading.parentElement : heading).classList.add('d-none');
        }
        overlay.querySelector('.fdialog-title').textContent = title;
        frame.title = title;

        resizeObserver.disconnect();
        resizeObserver.observe(doc.body);
        fit();
        doc.querySelector('.is-invalid, .alert-danger')?.scrollIntoView({ block: 'nearest' });
        if (window.matchMedia('(pointer: fine)').matches) {
            main.querySelector('input:not([type=hidden]):not([disabled]), select, textarea')?.focus({ preventScroll: true });
        }
    }

    function open(url) {
        if (!overlay) build();
        lastFocus = document.activeElement;
        loads = 0;
        overlay.classList.add('is-loading');
        document.body.classList.remove('pane-open');
        document.body.classList.add('fdialog-open');
        frame.src = inDialog(url);
        requestAnimationFrame(() => overlay.classList.add('show'));
    }

    function remove() {
        resizeObserver.disconnect();
        overlay?.remove();
        overlay = frame = null;
        document.body.classList.remove('fdialog-open');
    }

    /* More than one load means the form was sent at least once, so the page below may be out of date. */
    function close() {
        if (!overlay) return;
        remove();
        if (loads > 1) location.reload();
        else lastFocus?.focus();
    }

    /* Back to the page below: a reload keeps its search and its place. */
    function navigate(href) {
        remove();
        if (href === location.origin + location.pathname) location.reload();
        else location.href = href;
    }

    window.CmmsFormDialog = { open, close, navigate };

    document.addEventListener('click', e => {
        const url = clickedUrl(e);
        if (!url || !isForm(url)) return;
        e.preventDefault();
        open(url);
    });
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') close();
    });
})();
