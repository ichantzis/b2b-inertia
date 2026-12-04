<script setup>
import { computed } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import {
    productionStatusLabel,
    productionStatusOptions,
    productionStatusSeverity,
} from '@/composables/useProductionStatus';

const props = defineProps({
    orders: Object,
    filters: Object,
    summary: Object,
    shops: Array,
});

const statusOptions = [
    { value: 'open', label: 'Open (queued + in production)' },
    { value: 'all', label: 'All statuses' },
    ...productionStatusOptions,
];

// Date picker value <-> 'YYYY-MM-DD' in the admin's own time zone (toISOString() would shift it to UTC).
const toYmd = (value) => {
    if (!(value instanceof Date)) return value || null;
    const pad = (n) => String(n).padStart(2, '0');
    return `${value.getFullYear()}-${pad(value.getMonth() + 1)}-${pad(value.getDate())}`;
};

const fromYmd = (value) => {
    if (!value) return null;
    const [year, month, day] = value.split('-').map(Number);
    return new Date(year, month - 1, day);
};

const filterForm = useForm({
    status: props.filters?.status || 'open',
    shop_id: props.filters?.shop_id || null,
    from: fromYmd(props.filters?.from),
    to: fromYmd(props.filters?.to),
    search: props.filters?.search || null,
});

const params = (extra = {}) => Object.fromEntries(Object.entries({
    status: filterForm.status,
    shop_id: filterForm.shop_id,
    from: toYmd(filterForm.from),
    to: toYmd(filterForm.to),
    search: filterForm.search,
    ...extra,
}).filter(([, value]) => value !== null && value !== undefined && value !== ''));

const visit = (page = 1) => {
    router.get(route('dashboard.production.index'), params(page > 1 ? { page } : {}), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const applyFilters = () => visit(1);

const clearFilters = () => {
    filterForm.status = 'open';
    filterForm.shop_id = null;
    filterForm.from = null;
    filterForm.to = null;
    filterForm.search = null;
    visit(1);
};

const onPage = (event) => visit(event.page + 1);

const first = computed(() => (props.orders.current_page - 1) * props.orders.per_page);

const exportUrl = (format) => route('dashboard.production.export', params({ format }));

const formatCurrency = (value) => new Intl.NumberFormat('el-GR', { style: 'currency', currency: 'EUR' })
    .format(Number(value || 0));

const openOrder = (event) => router.visit(route('dashboard.production.show', event.data.id));
</script>

<template>
    <AdminLayout>
        <InertiaHead title="Admin - Production" />
        <Container>
            <div class="flex flex-col md:flex-row md:justify-between md:items-center gap-4 mb-6">
                <div>
                    <h1 class="text-2xl font-semibold">Production</h1>
                    <p class="text-sm text-surface-500 mt-1">Orders the shops sent to be made. Open orders are listed oldest first.</p>
                    <div class="flex flex-wrap gap-2 mt-2">
                        <Tag severity="secondary" :value="`${summary.orders} orders`" />
                        <Tag severity="info" :value="`Wholesale ${formatCurrency(summary.wholesale_total)}`" />
                        <Tag v-if="summary.unpriced" severity="warn" :value="`${summary.unpriced} without wholesale price`" />
                    </div>
                </div>
                <div class="flex flex-col items-start md:items-end gap-1">
                    <div class="flex gap-2">
                        <a :href="exportUrl('csv')">
                            <Button label="Export CSV" icon="pi pi-download" outlined />
                        </a>
                        <a :href="exportUrl('xlsx')">
                            <Button label="Export Excel" icon="pi pi-file-excel" outlined />
                        </a>
                    </div>
                    <small class="text-surface-500">One row per item, with the filters below. Filter by shop and month for a statement.</small>
                </div>
            </div>

            <Card class="mb-4">
                <template #content>
                    <form class="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-6 gap-4 items-end mb-4" @submit.prevent="applyFilters">
                        <div class="lg:col-span-2">
                            <label for="status" class="block text-sm font-medium mb-1">Status</label>
                            <Select v-model="filterForm.status" input-id="status" :options="statusOptions"
                                option-label="label" option-value="value" class="w-full" @change="applyFilters" />
                        </div>
                        <div>
                            <label for="shop" class="block text-sm font-medium mb-1">Shop</label>
                            <Select v-model="filterForm.shop_id" input-id="shop" :options="shops" option-label="name"
                                option-value="id" placeholder="All shops" class="w-full" show-clear @change="applyFilters" />
                        </div>
                        <div>
                            <label for="from" class="block text-sm font-medium mb-1">Sent from</label>
                            <DatePicker v-model="filterForm.from" input-id="from" date-format="yy-mm-dd" show-icon class="w-full" />
                        </div>
                        <div>
                            <label for="to" class="block text-sm font-medium mb-1">Sent to</label>
                            <DatePicker v-model="filterForm.to" input-id="to" date-format="yy-mm-dd" show-icon class="w-full" />
                        </div>
                        <div>
                            <label for="search" class="block text-sm font-medium mb-1">Order #</label>
                            <InputText id="search" v-model="filterForm.search" placeholder="ORD-…" class="w-full" />
                        </div>
                        <div class="flex gap-2 lg:col-span-6">
                            <Button type="submit" label="Filter" icon="pi pi-filter" />
                            <Button type="button" label="Clear" icon="pi pi-times" outlined @click="clearFilters" />
                        </div>
                    </form>

                    <DataTable :value="orders.data" lazy paginator :first="first" :rows="orders.per_page"
                        :total-records="orders.total" data-key="id" responsive-layout="scroll" striped-rows
                        row-hover class="cursor-pointer" @page="onPage" @row-click="openOrder">
                        <template #empty>
                            <div class="text-center text-surface-500 py-6">No production orders.</div>
                        </template>
                        <Column header="Sent">
                            <template #body="{ data }">{{ data.sent_at }}</template>
                        </Column>
                        <Column field="shop" header="Shop" />
                        <Column header="Order #">
                            <template #body="{ data }">
                                <span class="font-mono text-sm">{{ data.order_number }}</span>
                            </template>
                        </Column>
                        <Column header="Ships to">
                            <template #body="{ data }">
                                <span class="block">{{ data.ship_to === 'shop' ? 'Shop' : 'Customer' }}</span>
                                <span class="text-xs text-surface-500">{{ [data.ship_name, data.ship_city].filter(Boolean).join(', ') }}</span>
                            </template>
                        </Column>
                        <Column field="quantity" header="Items" />
                        <Column header="Wholesale">
                            <template #body="{ data }">
                                <span v-if="!data.wholesale" class="text-surface-400">—</span>
                                <span v-else-if="data.wholesale_missing" class="text-orange-600">to confirm</span>
                                <span v-else>{{ formatCurrency(data.wholesale_total) }}</span>
                            </template>
                        </Column>
                        <Column header="Status">
                            <template #body="{ data }">
                                <Tag :value="productionStatusLabel(data.status)" :severity="productionStatusSeverity(data.status)" />
                            </template>
                        </Column>
                        <Column header="Tracking">
                            <template #body="{ data }">
                                <span class="font-mono text-xs">{{ data.tracking_number || '' }}</span>
                            </template>
                        </Column>
                        <Column header="">
                            <template #body="{ data }">
                                <Link :href="route('dashboard.production.show', data.id)" @click.stop>
                                    <Button icon="pi pi-eye" size="small" text aria-label="Open" />
                                </Link>
                            </template>
                        </Column>
                    </DataTable>
                </template>
            </Card>
        </Container>
    </AdminLayout>
</template>
