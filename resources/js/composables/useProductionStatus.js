// Labels and tag colours of production order statuses (App\Models\ProductionOrder::STATUSES).
const LABELS = {
    queued: 'Queued',
    in_production: 'In production',
    shipped: 'Shipped',
    cancelled: 'Cancelled',
};

const SEVERITIES = {
    queued: 'warn',
    in_production: 'info',
    shipped: 'success',
    cancelled: 'danger',
};

export const productionStatusLabel = (status) => LABELS[status] || status;

export const productionStatusSeverity = (status) => SEVERITIES[status] || 'secondary';

export const productionStatusOptions = Object.entries(LABELS).map(([value, label]) => ({ value, label }));
