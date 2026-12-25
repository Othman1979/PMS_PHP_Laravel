/* Requests list: changes rows and tab counters as soon as Reverb reports them. */
(function () {
    const { channel, bulk, filter, countDepartments, canInsert, t } = JSON.parse(document.currentScript.dataset.config);
    const live = window.CmmsLive;
    if (!live?.enabled) return;
    const { esc, L } = live;
    const rows = document.getElementById('requestRows');

    function badge(cell, classes, label, style = '') {
        const el = cell.querySelector('.badge:not(.due-badge)') || cell.insertBefore(document.createElement('span'), cell.firstChild);
        el.className = 'badge ' + classes;
        el.textContent = label;
        el.style.cssText = style;
    }

    function overdueBadge(cell, overdue) {
        cell.querySelector('.due-badge')?.remove();
        if (overdue) cell.insertAdjacentHTML('beforeend', ' <span class="badge bg-danger due-badge">⏰ ' + esc(t.Overdue) + '</span>');
    }

    function bump(key, delta) {
        const el = document.querySelector('#statusTabs [data-count="' + key + '"]');
        if (el) el.textContent = Math.max(0, (parseInt(el.textContent, 10) || 0) + delta);
    }

    function updateCounters(d) {
        if (countDepartments && !countDepartments.includes(d.departmentId)) return;
        if (d.isNew) {
            bump('all', 1);
            bump(d.status, 1);
            if (d.foodSafety) bump('food_safety', 1);
        } else if (d.fromStatus && d.fromStatus !== d.status) {
            bump(d.fromStatus, -1);
            bump(d.status, 1);
        }
    }

    function addRow(d) {
        const cell = (label, html, attributes = '') => '<td data-label="' + esc(t[label]) + '" ' + attributes + '>' + html + '</td>';
        rows.querySelector('.empty-row')?.remove();
        const row = document.createElement('tr');
        row.id = 'req-' + d.id;
        row.innerHTML =
            (bulk ? '<td class="c-check"><input type="checkbox" class="form-check-input row-check" name="ids[]" form="bulkForm" value="' + d.id + '" aria-label="' + esc(d.requestNumber) + '"></td>' : '') +
            cell('RequestNumber', '<a href="' + esc(d.detailsUrl) + '">' + esc(d.requestNumber) + '</a>' + (d.foodSafety ? ' <span class="badge bg-danger fs-badge">🛡 ' + esc(t.FoodSafetyShort) + '</span>' : '')) +
            cell('Description', esc(d.description), 'class="text-truncate" style="max-width:260px"') +
            cell('Equipment', esc(d.equipment || '-')) +
            cell('Department', esc(L(d.department))) +
            cell('CreatedBy', esc(d.createdBy)) +
            cell('Priority', '', 'class="c-prio"') +
            cell('Status', '', 'class="c-status"') +
            cell('Technician', '', 'class="c-tech"') +
            cell('CreatedAt', esc(d.createdAt)) +
            '<td class="c-actions"><a class="btn btn-sm btn-outline-primary" href="' + esc(d.detailsUrl) + '">' + esc(t.View) + '</a></td>';
        rows.prepend(row);
        return row;
    }

    live.on(channel, 'request.changed', d => {
        updateCounters(d);
        const announce = title => live.toast(title, d.requestNumber + ' — ' + d.description, d.detailsUrl);
        const updated = t.RequestUpdated + ' — ' + L(d.statusLabel);
        let row = document.getElementById('req-' + d.id);
        if (row && ((filter.status && d.status !== filter.status) || (filter.overdue && !d.overdue) || (filter.foodSafety && !d.foodSafety))) {
            row.querySelector('.row-check:checked')?.click();
            row.remove();
            announce(updated);
            return;
        }
        if (!row && !canInsert) return;
        row ??= addRow(d);
        badge(row.querySelector('.c-prio'), d.priorityBadge, L(d.priorityLabel), d.priorityStyle);
        badge(row.querySelector('.c-status'), d.statusBadge, L(d.statusLabel));
        overdueBadge(row.querySelector('.c-status'), d.overdue);
        row.querySelector('.c-tech').textContent = d.technician || '';
        row.classList.remove('row-flash');
        void row.offsetWidth;
        row.classList.add('row-flash');
        announce(d.isNew ? t.NewRequest : updated);
    });
})();
