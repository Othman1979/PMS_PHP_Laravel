(function () {
    const byId = id => document.getElementById(id);
    const showWhenTicked = (toggle, fields) => toggle.addEventListener('change', () => fields.classList.toggle('d-none', !toggle.checked));
    showWhenTicked(byId('hasWarranty'), byId('warrantyFields'));
    showWhenTicked(byId('isMeasuring'), byId('calibrationFields'));

    const section = byId('foodSafetyFields');
    const flags = [...section.querySelectorAll('[data-fs-flag]')];
    const status = byId('status');
    const working = status.querySelector('option[value="Working"]');

    /* Food-safety equipment cannot be set to Working before it is commissioned. */
    function lockUntilCommissioned() {
        const locked = section.dataset.commissioned !== '1' && flags.some(el => el.type === 'checkbox' ? el.checked : el.value.trim() !== '');
        byId('commissioningHint').classList.toggle('d-none', !locked);
        working.disabled = locked;
        if (locked && status.value === 'Working') status.value = 'OutOfService';
    }
    flags.forEach(el => el.addEventListener('input', lockUntilCommissioned));
    lockUntilCommissioned();
})();
