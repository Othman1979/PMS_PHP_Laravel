/* Dashboard: keeps counters, recent and critical requests up to date. */
(function () {
    const { channel, branchDepartments, statsUrl, now, t } = JSON.parse(document.currentScript.dataset.config);
    const { esc, L, toast, getJson, on, onState } = window.CmmsLive;
    const recent = document.getElementById('recentRows');
    const criticalCard = document.getElementById('criticalCard');
    const criticalList = document.getElementById('criticalList');
    const RECENT_MAX = 8;
    /* With the request cards on the page live.js already asks for changes every 15 seconds and reloads. */
    const POLL_FAST = document.querySelector('[data-live-reload]') ? 60000 : 15000;
    const POLL_SLOW = 60000;
    const seen = new Set();
    let since = now;
    let timer = null;

    const badge = (classes, label, style) => '<span class="badge ' + esc(classes) + '" style="' + esc(style) + '">' + esc(L(label)) + '</span>';
    const link = d => '<a href="' + esc(d.detailsUrl) + '">' + esc(d.requestNumber) + '</a>';

    function flash(el) {
        el.classList.remove('row-flash');
        void el.offsetWidth;
        el.classList.add('row-flash');
    }

    function setText(el, value) {
        if (!el || el.textContent === String(value)) return;
        el.textContent = value;
        flash(el);
    }

    function updateRecent(d) {
        let row = document.getElementById('req-' + d.id);
        if (!recent || (!row && !d.isNew)) return;
        if (!row) {
            recent.querySelector('.empty-row')?.remove();
            row = document.createElement('tr');
            row.id = 'req-' + d.id;
            recent.prepend(row);
            while (recent.rows.length > RECENT_MAX) recent.lastElementChild.remove();
        }
        row.innerHTML =
            '<td>' + link(d) + '</td><td class="text-truncate" style="max-width:220px">' + esc(d.description) + '</td>' +
            '<td>' + esc(d.equipment || '-') + '</td><td>' + esc(L(d.department) || '-') + '</td><td>' + esc(d.technician || '-') + '</td>' +
            '<td>' + badge(d.priorityBadge, d.priorityLabel, d.priorityStyle) + '</td><td>' + badge(d.statusBadge, d.statusLabel) + '</td>' +
            '<td>' + esc(d.createdAt) + '</td>';
        flash(row);
    }

    function updateCritical(d) {
        if (!criticalCard) return;
        let item = document.getElementById('crit-' + d.id);
        if (d.priorityCritical && d.status !== 'Closed' && d.status !== 'Cancelled') {
            if (!item) {
                item = document.createElement('li');
                item.id = 'crit-' + d.id;
                item.className = 'list-group-item d-flex justify-content-between';
                criticalList.prepend(item);
            }
            item.innerHTML = '<span>' + link(d) + ' — <span class="c-desc">' + esc(d.description) + '</span></span>' + badge(d.statusBadge, d.statusLabel);
            flash(item);
        } else {
            item?.remove();
        }
        criticalCard.classList.toggle('d-none', criticalList.children.length === 0);
    }

    function show(d) {
        toast(d.isNew ? t.newRequest : t.updated + ' — ' + L(d.statusLabel), d.requestNumber + ' — ' + d.description, d.detailsUrl);
        updateRecent(d);
        updateCritical(d);
    }

    function setLive(isLive) {
        const el = document.getElementById('liveBadge');
        if (!el) return;
        el.classList.toggle('bg-success', isLive);
        el.classList.toggle('bg-secondary', !isLive);
        document.getElementById('liveText').textContent = isLive ? t.live : t.offline;
    }

    async function poll() {
        const url = new URL(statsUrl);
        url.searchParams.set('since', since);
        const stats = await getJson(url);
        setLive(stats !== null);
        if (!stats) return;
        since = stats.now;
        Object.entries({
            'stat-open': stats.open, 'stat-today': stats.requestsToday, 'stat-progress': stats.inProgress, 'stat-parts': stats.waitingParts,
            'stat-done': stats.completedToday, 'stat-equip': stats.totalEquipment, 'stat-down': stats.downEquipment,
        }).forEach(([id, value]) => setText(document.getElementById(id), value));
        document.querySelectorAll('[data-status-count]').forEach(el => setText(el, stats.byStatus[el.dataset.statusCount] ?? 0));
        window.CmmsCharts?.updateStatus(stats.byStatus);
        stats.changes.filter(d => !seen.has(d.id + ':' + d.updatedAt)).forEach(show);
    }

    let refresh = null;
    on(channel, 'request.changed', d => {
        if (branchDepartments && !branchDepartments.includes(d.departmentId)) return;
        seen.add(d.id + ':' + d.updatedAt);
        show(d);
        clearTimeout(refresh);
        if (statsUrl) refresh = setTimeout(poll, 400);
    });

    if (!statsUrl) return;
    setLive(true);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });
    onState(connected => {
        clearInterval(timer);
        timer = setInterval(() => { if (!document.hidden) poll(); }, connected ? POLL_SLOW : POLL_FAST);
    });
})();
