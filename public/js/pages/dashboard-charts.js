/* Dashboard charts; only the ones whose canvas is on the page are drawn. */
(function () {
    const { trend, status, aging, departments, byStatus, t } = JSON.parse(document.currentScript.dataset.config);
    const rtl = document.documentElement.dir === 'rtl';
    const statusColors = { New: '#1c2b45', UnderReview: '#6c757d', Assigned: '#6610f2', Accepted: '#20c997', InProgress: '#fd7e14', WaitingParts: '#dc3545', Completed: '#198754', Reopened: '#ffc107', Closed: '#343a40', Cancelled: '#adb5bd' };
    const counts = { beginAtZero: true, ticks: { precision: 0 } };
    const side = rtl ? 'right' : 'left';
    const noLegend = { legend: { display: false } };
    Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;

    function draw(id, type, labels, datasets, options) {
        const canvas = document.getElementById(id);
        return canvas && new Chart(canvas, { type, data: { labels, datasets }, options: { responsive: true, maintainAspectRatio: false, ...options } });
    }
    const line = (label, data, borderColor, backgroundColor) => ({ label, data, borderColor, backgroundColor, fill: true, tension: .3, pointRadius: 2 });

    /* Department names: at most two lines within half of the chart, cut with an ellipsis. */
    function wrapLabel(value) {
        const { ctx, chart } = this;
        ctx.font = Chart.helpers.toFont(this.options.ticks.font).string;
        const fits = text => ctx.measureText(text).width <= chart.width * 0.5 - 14;
        const lines = [''];
        for (const word of this.getLabelForValue(value).split(/\s+/)) {
            const longer = (lines.at(-1) + ' ' + word).trim();
            if (lines.at(-1) === '' || fits(longer)) lines[lines.length - 1] = longer;
            else lines.push(word);
        }
        const shown = lines.length > 2 ? [lines[0], lines[1] + '…'] : lines;
        return shown.map(text => {
            if (fits(text)) return text;
            while (text && !fits(text + '…')) text = text.slice(0, -1);
            return text + '…';
        });
    }

    if (trend) {
        draw('chartTrend', 'line', trend.labels, [
            line(t.created, trend.created, '#1c2b45', 'rgba(13,110,253,.12)'),
            line(t.completed, trend.completed, '#198754', 'rgba(25,135,84,.12)'),
        ], { plugins: { legend: { position: 'bottom', rtl } }, scales: { x: { reverse: rtl, ticks: { maxTicksLimit: 8 } }, y: { ...counts, position: side } } });
    }

    const statusData = totals => status.keys.map(key => totals[key] || 0);
    const statusChart = draw('chartStatus', 'doughnut', status.labels, [{ data: statusData(byStatus), backgroundColor: status.keys.map(key => statusColors[key]) }],
        { cutout: '60%', plugins: noLegend });

    if (aging) {
        draw('chartAging', 'bar', aging.labels, [{ label: t.open, data: aging.values, backgroundColor: ['#198754', '#1c2b45', '#fd7e14', '#dc3545'] }],
            { plugins: noLegend, scales: { x: { reverse: rtl }, y: { ...counts, position: side } } });
    }
    if (departments) {
        draw('chartDept', 'bar', departments.labels, [{ label: t.open, data: departments.values, backgroundColor: Object.values(statusColors) }],
            { indexAxis: 'y', plugins: noLegend, scales: { x: { ...counts, reverse: rtl }, y: { position: side, ticks: { callback: wrapLabel } } } });
    }

    window.CmmsCharts = {
        updateStatus(totals) {
            if (!statusChart) return;
            statusChart.data.datasets[0].data = statusData(totals);
            statusChart.update();
        },
    };
})();
