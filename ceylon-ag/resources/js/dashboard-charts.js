import {
    Chart, LineController, BarController, DoughnutController, LineElement, BarElement, PointElement, ArcElement,
    CategoryScale, LinearScale, Tooltip, Legend, Filler,
} from 'chart.js';

Chart.register(LineController, BarController, DoughnutController, LineElement, BarElement, PointElement, ArcElement,
    CategoryScale, LinearScale, Tooltip, Legend, Filler);

const css = getComputedStyle(document.documentElement);
const color = {
    primary: '#2563eb', success: '#14532d', info: '#0891b2', warning: '#d4a72c', danger: '#dc2626',
    secondary: '#94a3b8', dark: '#334155', light: '#e2e8f0', gold: css.getPropertyValue('--ceylon-gold').trim() || '#d4a72c',
};
const whole = new Intl.NumberFormat('en-LK');
const cents = new Intl.NumberFormat('en-LK', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
// Same "Rs 1,890.00" style as the rest of the app; axis ticks in whole rupees.
const rupees = { format: (v) => 'Rs ' + whole.format(Math.round(v)) };
const rupeesExact = (v) => 'Rs ' + cents.format(v);

Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
Chart.defaults.color = '#64748b';
Chart.defaults.plugins.legend.labels.usePointStyle = true;
Chart.defaults.plugins.legend.labels.boxWidth = 8;
Chart.defaults.plugins.tooltip.padding = 10;
Chart.defaults.maintainAspectRatio = false;
if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    Chart.defaults.animation = false;
}

const grid = { color: 'rgba(100,116,139,.12)', drawTicks: false };
const xAxis = { grid: { display: false }, ticks: { maxRotation: 0, autoSkipPadding: 16 } };

const builders = {
    parcels: (d) => ({
        type: 'line',
        data: {
            labels: d.trend.labels,
            datasets: [
                { label: 'Created', data: d.trend.created, borderColor: color.gold, backgroundColor: 'rgba(212,167,44,.12)', fill: true, cubicInterpolationMode: 'monotone', pointRadius: 0, pointHoverRadius: 4, borderWidth: 2 },
                { label: 'Delivered', data: d.trend.delivered, borderColor: color.success, backgroundColor: 'rgba(20,83,45,.10)', fill: true, cubicInterpolationMode: 'monotone', pointRadius: 0, pointHoverRadius: 4, borderWidth: 2 },
            ],
        },
        options: {
            interaction: { mode: 'index', intersect: false },
            scales: { x: xAxis, y: { beginAtZero: true, grid, border: { display: false }, ticks: { precision: 0, padding: 8 } } },
            plugins: { legend: { position: 'top', align: 'end' } },
        },
    }),

    collected: (d) => ({
        type: 'bar',
        data: {
            labels: d.trend.labels,
            datasets: [{ label: 'Collected', data: d.trend.collected.map(Number), backgroundColor: color.success, borderRadius: 4, maxBarThickness: 22 }],
        },
        options: {
            scales: { x: xAxis, y: { beginAtZero: true, grid, border: { display: false }, ticks: { padding: 8, callback: (v) => rupees.format(v) } } },
            plugins: { legend: { display: false }, tooltip: { callbacks: { label: (c) => ' ' + rupeesExact(c.parsed.y) } } },
        },
    }),

    status: (d) => ({
        type: 'doughnut',
        data: {
            labels: d.statusMix.map((s) => s.label),
            datasets: [{ data: d.statusMix.map((s) => s.count), backgroundColor: d.statusMix.map((s) => color[s.color] ?? color.secondary), borderWidth: 2, borderColor: '#fff', hoverOffset: 6 }],
        },
        options: { cutout: '68%', plugins: { legend: { position: 'bottom' } } },
    }),
};

export function mountDashboardCharts() {
    const source = document.getElementById('dashboard-data');
    if (!source) return;
    const data = JSON.parse(source.textContent);

    document.querySelectorAll('canvas[data-chart]').forEach((canvas) => {
        const build = builders[canvas.dataset.chart];
        if (build) new Chart(canvas, build(data));
    });
}
