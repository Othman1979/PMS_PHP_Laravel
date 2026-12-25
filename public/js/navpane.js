(function () {
    const toggle = document.getElementById('paneToggle');
    if (!toggle) return;
    const KEY = 'cmms-pane-compact';
    const page = document.body.classList;
    const isMobile = window.matchMedia('(max-width: 991.98px)');
    if (localStorage.getItem(KEY) === '1') page.add('pane-compact');
    toggle.addEventListener('click', () => {
        if (isMobile.matches) page.toggle('pane-open');
        else localStorage.setItem(KEY, page.toggle('pane-compact') ? '1' : '0');
    });
    document.getElementById('paneBackdrop').addEventListener('click', () => page.remove('pane-open'));
})();
