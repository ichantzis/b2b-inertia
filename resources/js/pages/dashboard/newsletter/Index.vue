<script setup>
import { computed } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import AdminLayout from '@/layouts/AdminLayout.vue';

const props = defineProps({
    subscribers: Object,
    filters: Object,
    counts: Object,
});

const confirm = useConfirm();

const statusOptions = [
    { label: 'Subscribed', value: 'subscribed' },
    { label: 'Pending confirmation', value: 'pending' },
    { label: 'Unsubscribed', value: 'unsubscribed' },
];

const statusSeverity = {
    subscribed: 'success',
    pending: 'warn',
    unsubscribed: 'secondary',
};

const filterForm = useForm({
    search: props.filters?.search || null,
    status: props.filters?.status || null,
});

const first = computed(() => (props.subscribers.current_page - 1) * props.subscribers.per_page);

const exportUrl = (format) => route('dashboard.newsletter.export', {
    format,
    search: filterForm.search || undefined,
    status: filterForm.status || undefined,
});

const visit = (page = 1) => {
    router.get(route('dashboard.newsletter.index'), {
        page,
        search: filterForm.search || undefined,
        status: filterForm.status || undefined,
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const applyFilters = () => visit(1);

const clearFilters = () => {
    filterForm.search = null;
    filterForm.status = null;
    visit(1);
};

const onPage = (event) => visit(event.page + 1);

const formatDate = (value) => {
    if (!value) return '—';
    return new Date(value).toLocaleString('en-GB', {
        day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit',
    });
};

const confirmUnsubscribe = (subscriber) => {
    confirm.require({
        group: 'newsletterConfirmation',
        message: `Unsubscribe "${subscriber.email}" from the newsletter?`,
        header: 'Confirm unsubscribe',
        icon: 'pi pi-exclamation-triangle',
        accept: () => {
            router.patch(route('dashboard.newsletter.unsubscribe', subscriber.id), {}, { preserveScroll: true });
        },
    });
};

const confirmDelete = (subscriber) => {
    confirm.require({
        group: 'newsletterConfirmation',
        message: `Permanently delete "${subscriber.email}"? This removes all their data and cannot be undone.`,
        header: 'Confirm deletion',
        icon: 'pi pi-exclamation-triangle',
        acceptClass: 'p-button-danger',
        accept: () => {
            router.delete(route('dashboard.newsletter.destroy', subscriber.id), { preserveScroll: true });
        },
    });
};
</script>

<template>
    <AdminLayout>
        <template #header-title>Newsletter</template>
        <InertiaHead title="Admin - Newsletter" />
        <Container>
            <div class="flex flex-col md:flex-row md:justify-between md:items-center gap-4 mb-6">
                <div>
                    <h1 class="text-2xl font-semibold">Newsletter Subscribers</h1>
                    <div class="flex flex-wrap gap-2 mt-2">
                        <Tag severity="success" :value="`${counts.subscribed} subscribed`" />
                        <Tag severity="warn" :value="`${counts.pending} pending`" />
                        <Tag severity="secondary" :value="`${counts.unsubscribed} unsubscribed`" />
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
                    <small class="text-surface-500">
                        Exports confirmed subscribers, unless a status filter is selected.
                    </small>
                </div>
            </div>

            <Card class="mb-4">
                <template #content>
                    <form class="grid grid-cols-1 md:grid-cols-3 gap-4 items-end mb-4" @submit.prevent="applyFilters">
                        <div>
                            <label for="search" class="block text-sm font-medium mb-1">Search</label>
                            <InputText id="search" v-model="filterForm.search" placeholder="Email" class="w-full" />
                        </div>
                        <div>
                            <label for="status" class="block text-sm font-medium mb-1">Status</label>
                            <Select
                                v-model="filterForm.status"
                                input-id="status"
                                :options="statusOptions"
                                option-label="label"
                                option-value="value"
                                placeholder="All statuses"
                                class="w-full"
                                show-clear
                            />
                        </div>
                        <div class="flex space-x-2">
                            <Button type="submit" label="Filter" icon="pi pi-filter" />
                            <Button type="button" label="Clear" icon="pi pi-times" outlined @click="clearFilters" />
                        </div>
                    </form>

                    <DataTable
                        :value="subscribers.data"
                        lazy
                        paginator
                        :first="first"
                        :rows="subscribers.per_page"
                        :total-records="subscribers.total"
                        data-key="id"
                        responsive-layout="scroll"
                        @page="onPage"
                    >
                        <template #empty>
                            <div class="text-center text-surface-500 py-6">No subscribers found.</div>
                        </template>
                        <Column field="email" header="Email" />
                        <Column header="Customer">
                            <template #body="{ data }">
                                <span v-if="data.user_name">{{ data.user_name }}</span>
                                <span v-else class="text-surface-400">—</span>
                            </template>
                        </Column>
                        <Column header="Status">
                            <template #body="{ data }">
                                <Tag :value="data.status" :severity="statusSeverity[data.status]" class="capitalize" />
                            </template>
                        </Column>
                        <Column header="Source">
                            <template #body="{ data }">
                                <span class="capitalize">{{ data.source }}</span>
                            </template>
                        </Column>
                        <Column header="Signed up">
                            <template #body="{ data }">{{ formatDate(data.created_at) }}</template>
                        </Column>
                        <Column header="Confirmed">
                            <template #body="{ data }">{{ formatDate(data.confirmed_at) }}</template>
                        </Column>
                        <Column header="Actions">
                            <template #body="{ data }">
                                <div class="flex gap-1">
                                    <Button
                                        v-if="data.status !== 'unsubscribed'"
                                        v-tooltip.top="'Unsubscribe'"
                                        icon="pi pi-ban"
                                        size="small"
                                        text
                                        severity="warn"
                                        @click="confirmUnsubscribe(data)"
                                    />
                                    <Button
                                        v-tooltip.top="'Delete'"
                                        icon="pi pi-trash"
                                        size="small"
                                        text
                                        severity="danger"
                                        @click="confirmDelete(data)"
                                    />
                                </div>
                            </template>
                        </Column>
                    </DataTable>
                </template>
            </Card>
        </Container>

        <ConfirmDialog group="newsletterConfirmation" />
    </AdminLayout>
</template>
