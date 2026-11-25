import Alpine from 'alpinejs';
import {
    Chart, BarController, LineController, DoughnutController, BarElement, LineElement, PointElement, ArcElement,
    CategoryScale, LinearScale, Tooltip, Legend, Filler,
} from 'chart.js';

Chart.register(BarController, LineController, DoughnutController, BarElement, LineElement, PointElement, ArcElement,
    CategoryScale, LinearScale, Tooltip, Legend, Filler);

const fmt = (v) => Number(v || 0).toLocaleString('en-US', { maximumFractionDigits: 2, minimumFractionDigits: 0 });

// Flat palette: indigo primary, then grays. No gradients, no green or orange.
const palette = ['#4f46e5', '#9ca3af', '#4b5563', '#6b7280', '#ef4444', '#64748b', '#374151', '#a3a3a3'];

function initCharts(root = document) {
    root.querySelectorAll('canvas[data-chart]').forEach((el) => {
        if (el._chart) return;
        const cfg = JSON.parse(el.dataset.chart);
        const doughnut = cfg.type === 'doughnut';
        cfg.datasets.forEach((d, i) => {
            const c = d.color || palette[i % palette.length];
            if (doughnut) {
                d.backgroundColor = d.backgroundColor || cfg.labels.map((_, j) => palette[j % palette.length]);
                d.borderWidth = 0;
            } else {
                d.backgroundColor = d.backgroundColor || (d.type === 'line' || cfg.type === 'line' ? c : c);
                d.borderColor = d.borderColor || c;
                d.borderWidth = d.type === 'line' || cfg.type === 'line' ? 2 : 0;
                d.borderRadius = 4;
                d.pointRadius = 2;
                d.tension = 0.25;
                d.maxBarThickness = 36;
            }
        });
        el._chart = new Chart(el, {
            type: cfg.type,
            data: { labels: cfg.labels, datasets: cfg.datasets },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 10, boxHeight: 10, usePointStyle: true, font: { size: 12 } } },
                    tooltip: { callbacks: { label: (c) => `${c.dataset.label || c.label}: ${cfg.money ? 'TZS ' : ''}${fmt(c.parsed.y ?? c.parsed)}` } },
                },
                scales: doughnut ? {} : {
                    x: { grid: { display: false }, ticks: { font: { size: 11 } } },
                    y: { grid: { color: '#f1f5f9' }, ticks: { font: { size: 11 }, callback: (v) => (Math.abs(v) >= 1e6 ? (v / 1e6) + 'M' : Math.abs(v) >= 1e3 ? (v / 1e3) + 'K' : v) } },
                },
            },
        });
    });
}

// Confirm dangerous actions: <button data-confirm="..."> or <form data-confirm="...">
document.addEventListener('submit', (e) => {
    const form = e.target;
    const msg = (e.submitter && e.submitter.dataset.confirm) || form.dataset.confirm;
    if (msg && !window.confirm(msg)) {
        e.preventDefault();
        return;
    }
    // Prevent double submits.
    if (e.submitter && !e.defaultPrevented && form.method.toLowerCase() === 'post') {
        setTimeout(() => { e.submitter.disabled = true; }, 0);
        if (e.submitter.name) {
            const keep = document.createElement('input');
            keep.type = 'hidden';
            keep.name = e.submitter.name;
            keep.value = e.submitter.value;
            form.appendChild(keep);
        }
    }
});

// Line editor for invoices, quotes, purchase orders and bills.
window.finLines = (rows, vat, wht, products) => ({
    rows,
    vat,
    wht,
    products,
    fmt,
    add() { this.rows.push({ description: '', product_id: '', gl_account_id: '', quantity: 1, price: 0, tax_code_id: '', withholding_code_id: '' }); },
    remove(i) { if (this.rows.length > 1) this.rows.splice(i, 1); },
    pickProduct(row) {
        const p = this.products[row.product_id];
        if (p) { row.description = row.description || p.name; row.price = Number(p.price) || row.price; }
    },
    net(r) { return Math.round((Number(r.quantity) || 0) * (Number(r.price) || 0) * 100) / 100; },
    rate(map, id) { return map[id] ? Number(map[id].rate) : 0; },
    subtotal() { return this.rows.reduce((s, r) => s + this.net(r), 0); },
    tax() { return this.rows.reduce((s, r) => s + Math.round(this.net(r) * this.rate(this.vat, r.tax_code_id)) / 100, 0); },
    withholding() { return this.rows.reduce((s, r) => s + Math.round(this.net(r) * this.rate(this.wht, r.withholding_code_id)) / 100, 0); },
    total() { return this.subtotal() + this.tax() - this.withholding(); },
});

// Journal editor: debit/credit rows that must balance.
window.finJournal = (rows) => ({
    rows,
    fmt,
    add() { this.rows.push({ account: '', debit: 0, credit: 0, description: '' }); },
    remove(i) { if (this.rows.length > 2) this.rows.splice(i, 1); },
    debit() { return this.rows.reduce((s, r) => s + (Number(r.debit) || 0), 0); },
    credit() { return this.rows.reduce((s, r) => s + (Number(r.credit) || 0), 0); },
    balanced() { return Math.abs(this.debit() - this.credit()) < 0.005 && this.debit() > 0; },
});

window.Alpine = Alpine;
Alpine.start();
document.addEventListener('DOMContentLoaded', () => initCharts());
initCharts();

// Confirm links that leave a trace (e.g. exports of personal data): <a data-confirm="...">
document.addEventListener('click', (e) => {
    const a = e.target.closest('a[data-confirm]');
    if (a && !window.confirm(a.dataset.confirm)) {
        e.preventDefault();
    }
});
