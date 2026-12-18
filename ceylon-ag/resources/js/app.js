import './bootstrap';
import * as bootstrap from 'bootstrap';

window.bootstrap = bootstrap;

import { mountUi } from './ui';

mountUi();

import Alpine from 'alpinejs';

window.Alpine = Alpine;

Alpine.start();

// Public website: navbar and parcel tracking.
if (document.querySelector('.public-body')) {
    import('./public-tracking').then((m) => {
        m.mountPublicNav();
        const trackForm = document.getElementById('track-form');
        if (trackForm) m.mountTracking(trackForm);
    });
}

// Chart.js is loaded only on pages that have charts.
if (document.getElementById('dashboard-data')) {
    import('./dashboard-charts').then((m) => m.mountDashboardCharts());
}

// Bulk Order Entry grid.
const orderEntry = document.getElementById('order-entry');
if (orderEntry) {
    import('./order-entry').then((m) => m.mountOrderEntry(orderEntry));
}

// In Warehouse: scan labels to move them to Shipping.
const shipScan = document.getElementById('ship-scan');
if (shipScan) {
    import('./ship-scan').then((m) => m.mountShipScan(shipScan));
}

// Bulk select / delete toolbars on record tables.
document.querySelectorAll('[data-bulk-bar]').forEach((bar) => {
    import('./bulk-select').then((m) => m.mountBulkSelect(bar));
});

// Shipping: select delivered parcels and confirm them.
const deliverForm = document.getElementById('deliver-form');
if (deliverForm) {
    import('./deliver-select').then((m) => m.mountDeliverSelect(deliverForm));
}
