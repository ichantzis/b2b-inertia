<script setup>
import { Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';

defineProps({
    shops: Array,
});

const openShop = (event) => {
    // Links inside the row (the storefront) keep their own behaviour.
    if (event.originalEvent.target.closest('a')) return;
    router.visit(route('dashboard.shops.edit', event.data.id));
};
</script>

<template>
    <AdminLayout>
        <InertiaHead title="Admin - Shops" />
        <Container>
            <div class="flex flex-col md:flex-row md:justify-between md:items-center gap-4 mb-6">
                <div>
                    <h1 class="text-2xl font-semibold">Shops</h1>
                    <p class="text-sm text-surface-500 mt-1">
                        Retail shops on the platform, each on its own domain. They share the catalog and send their orders to production.
                    </p>
                </div>
                <Link :href="route('dashboard.shops.create')">
                    <Button label="New shop" icon="pi pi-plus" />
                </Link>
            </div>

            <Card>
                <template #content>
                    <DataTable :value="shops" data-key="id" row-hover class="cursor-pointer" @row-click="openShop">
                        <Column header="Shop">
                            <template #body="{ data }">
                                <div class="font-medium flex items-center gap-2">
                                    {{ data.name }}
                                    <Tag v-if="data.is_platform" value="Platform" severity="contrast" />
                                </div>
                                <a v-if="data.primary_domain" :href="data.url" target="_blank" rel="noopener noreferrer"
                                    class="text-sm text-primary-600 hover:underline">
                                    {{ data.primary_domain }} <i class="pi pi-external-link text-xs"></i>
                                </a>
                                <div v-else class="text-sm text-orange-600">No domain</div>
                            </template>
                        </Column>
                        <Column header="Other domains">
                            <template #body="{ data }">
                                <span v-if="!data.other_domains.length" class="text-surface-400">—</span>
                                <div v-for="domain in data.other_domains" :key="domain" class="text-sm">{{ domain }}</div>
                            </template>
                        </Column>
                        <Column header="Status">
                            <template #body="{ data }">
                                <Tag :value="data.is_active ? 'Active' : 'Offline'" :severity="data.is_active ? 'success' : 'danger'" />
                            </template>
                        </Column>
                        <Column field="admins_count" header="Admins" />
                        <Column field="customers_count" header="Customers" />
                        <Column field="orders_count" header="Orders" />
                        <Column header="In production">
                            <template #body="{ data }">
                                <Tag v-if="data.open_production_count" :value="data.open_production_count" severity="warn" />
                                <span v-else class="text-surface-400">0</span>
                            </template>
                        </Column>
                        <Column field="created_at" header="Created" />
                    </DataTable>
                </template>
            </Card>
        </Container>
    </AdminLayout>
</template>
