/* Dashboard charts. Data comes from <script type="application/json" id="dashData">. */
(() => {
  const dataEl = document.getElementById('dashData');
  if (!dataEl || typeof Chart === 'undefined') return;
  const data = JSON.parse(dataEl.textContent);
  const C = { navy: '#13135e', red: '#e8202a', blue: '#4a3fe0', orange: '#f26b1d', grey: '#d9dbe8', green: '#22a447' };
  Chart.defaults.font.family = 'Poppins, sans-serif';
  const donutOpts = cutout => ({ cutout, maintainAspectRatio: false, plugins: { legend: { display: false } } });
  const lkr = v => 'LKR ' + Number(v).toLocaleString('en-US', { maximumFractionDigits: 0 });

  const donut = (id, values, colors, cutout) => {
    const el = document.getElementById(id);
    if (!el || !values) return;
    const empty = values.every(v => !v);
    new Chart(el, {
      type: 'doughnut',
      data: { datasets: [{ data: empty ? [1] : values, backgroundColor: empty ? [C.grey] : colors, borderColor: '#fff', borderWidth: 2 }] },
      options: { ...donutOpts(cutout), plugins: { legend: { display: false }, tooltip: { enabled: !empty } } },
    });
  };
  donut('benefitChart', data.benefit, [C.navy, C.red, C.orange], '68%');
  donut('statusChart', data.status, [C.navy, C.blue, C.orange, C.red, C.grey], '62%');
  if (data.byType) donut('typeChart', data.byType, [C.red, C.blue], '62%');

  const line = document.getElementById('monthlyChart');
  if (line && data.monthly) {
    const ctx = line.getContext('2d');
    const fill = (rgb) => { const g = ctx.createLinearGradient(0, 0, 0, 220); g.addColorStop(0, `rgba(${rgb},.25)`); g.addColorStop(1, `rgba(${rgb},.02)`); return g; };
    const ds = (label, values, color, rgb) => ({ label, data: values, borderColor: color, backgroundColor: fill(rgb), fill: true, cubicInterpolationMode: 'monotone', borderWidth: 2, pointRadius: 2, pointHoverRadius: 5 });
    new Chart(ctx, {
      type: 'line',
      data: {
        labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
        datasets: [ds('Purchase requests', data.monthly.purchase, C.navy, '19,19,94'), ds('Medical claims', data.monthly.medical, C.red, '232,32,42')],
      },
      options: {
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: { legend: { display: false }, tooltip: { backgroundColor: C.navy, callbacks: { label: c => ` ${c.dataset.label}: ${lkr(c.parsed.y)}` } } },
        scales: {
          x: { grid: { display: false }, border: { display: false }, ticks: { color: '#9a9cb3' } },
          y: { beginAtZero: true, grid: { color: '#eceef5' }, border: { display: false }, ticks: { color: '#9a9cb3', callback: v => Number(v).toLocaleString() } },
        },
      },
    });
  }
})();
