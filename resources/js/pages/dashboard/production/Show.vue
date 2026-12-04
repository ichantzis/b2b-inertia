<script setup>
import { computed, watch } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import FramedArtworkPreview from '@/components/FramedArtworkPreview.vue';
import { useCountries } from '@/composables/useCountries';
import {
    productionStatusLabel,
    productionStatusOptions,
    productionStatusSeverity,
} from '@/composables/useProductionStatus';

const props = defineProps({
    production: Object,
    order: Object,
});

const form = useForm({
    status: props.production.status,
    carrier: props.production.carrier || '',
    tracking_number: props.production.tracking_number || '',
    platform_notes: props.production.platform_notes || '',
});

// A shipped order cannot go back to cancelled (the server refuses it too).
const statusOptions = computed(() => productionStatusOptions.map((option) => ({
    ...option,
    disabled: props.production.status === 'shipped' && option.value === 'cancelled',
})));

const save = () => form.put(route('dashboard.production.update', props.production.id), { preserveScroll: true });

// Keep the form in step with what the server saved.
watch(() => props.production, (production) => {
    const values = {
        status: production.status,
        carrier: production.carrier || '',
        tracking_number: production.tracking_number || '',
        platform_notes: production.platform_notes || '',
    };
    form.defaults(values);
    form.reset();
});

const recalculate = () => router.post(route('dashboard.production.recalculate', props.production.id), {}, { preserveScroll: true });

const { getCountryName } = useCountries();

const address = computed(() => props.production.shipping_address || {});

const addressLines = computed(() => [
    address.value.company,
    address.value.address,
    [address.value.postal_code, address.value.city].filter(Boolean).join(' '),
    [address.value.state, getCountryName(address.value.country)].filter(Boolean).join(', '),
].filter(Boolean));

const totalQuantity = computed(() => props.production.items.reduce((sum, item) => sum + Number(item.quantity), 0));

const formatCurrency = (value) => new Intl.NumberFormat('el-GR', { style: 'currency', currency: 'EUR' })
    .format(Number(value || 0));

const formatStatus = (status) => (status || '').replace(/_/g, ' ');
</script>

<template>
    <AdminLayout>
        <InertiaHead :title="`Admin - Production ${order?.order_number || production.id}`" />
        <Container>
            <div class="flex flex-col md:flex-row md:justify-between md:items-center gap-4 mb-6">
                <div>
                    <Link :href="route('dashboard.production.index')" class="text-sm text-surface-500 hover:underline">
                        <i class="pi pi-arrow-left text-xs mr-1"></i>Production
                    </Link>
                    <h1 class="text-2xl font-semibold mt-1 flex flex-wrap items-center gap-3">
                        <span>{{ production.shop }} · <span class="font-mono">{{ order?.order_number }}</span></span>
                        <Tag :value="productionStatusLabel(production.status)" :severity="productionStatusSeverity(production.status)" />
                    </h1>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <div class="lg:col-span-2 space-y-6">
                    <Card>
                        <template #title>Items ({{ totalQuantity }})</template>
                        <template #content>
                            <Message v-if="production.wholesale_missing" severity="warn" :closable="false" class="mb-4">
                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <span>Some items had no wholesale price when the order was sent. Add them to the wholesale list, then recalculate.</span>
                                    <Button label="Recalculate prices" icon="pi pi-refresh" size="small" outlined @click="recalculate" />
                                </div>
                            </Message>

                            <div class="divide-y divide-surface-100">
                                <div v-for="(item, index) in production.items" :key="index" class="flex items-center gap-4 py-3">
                                    <div class="flex-shrink-0 w-16 sm:w-20">
                                        <FramedArtworkPreview :artwork-image="item.img_thumb || '/images/placeholder.png'"
                                            :frame="item.frame" :size="item.size" :type="item.type" />
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <p class="font-medium text-sm truncate">{{ item.title || 'Untitled' }}</p>
                                        <p class="text-xs text-surface-500">ID: {{ item.artwork_id }}</p>
                                        <p class="text-xs text-surface-500 capitalize">
                                            {{ item.type }} | {{ item.print_type === 'oil' ? 'Oil print' : 'Mono print' }} | {{ item.frame }} | {{ item.size }}
                                        </p>
                                        <p class="text-sm font-semibold mt-1">
                                            {{ item.quantity }} ×
                                            <template v-if="!production.wholesale">—</template>
                                            <span v-else-if="item.wholesale_price === null" class="text-orange-600">no wholesale price</span>
                                            <template v-else>{{ formatCurrency(item.wholesale_price) }} = {{ formatCurrency(item.line_total) }}</template>
                                        </p>
                                    </div>
                                    <a :href="item.download_url" target="_blank" rel="noopener noreferrer">
                                        <Button icon="pi pi-download" label="High Res" size="small" severity="info" outlined />
                                    </a>
                                </div>
                            </div>
                        </template>
                        <template v-if="production.wholesale" #footer>
                            <div class="flex justify-between font-semibold">
                                <span>Wholesale total</span>
                                <span>{{ production.wholesale_missing ? 'to be confirmed' : formatCurrency(production.wholesale_total) }}</span>
                            </div>
                        </template>
                    </Card>

                    <Card>
                        <template #title>
                            <span class="flex items-center gap-2"><i class="pi pi-truck"></i>Ship to the {{ production.ship_to === 'shop' ? 'shop' : 'customer' }}</span>
                        </template>
                        <template #content>
                            <div class="text-sm space-y-1">
                                <p class="font-medium">{{ address.name }}</p>
                                <p v-for="line in addressLines" :key="line">{{ line }}</p>
                                <p v-if="address.phone" class="pt-2"><i class="pi pi-phone text-xs mr-1"></i>{{ address.phone }}</p>
                                <p v-if="address.email"><i class="pi pi-envelope text-xs mr-1"></i>{{ address.email }}</p>
                            </div>
                        </template>
                    </Card>

                    <Card v-if="production.shop_notes">
                        <template #title>Notes from the shop</template>
                        <template #content>
                            <p class="text-sm whitespace-pre-line">{{ production.shop_notes }}</p>
                        </template>
                    </Card>
                </div>

                <div class="space-y-6">
                    <Card>
                        <template #title>Progress</template>
                        <template #content>
                            <form class="space-y-4" @submit.prevent="save">
                                <div>
                                    <label for="status" class="block text-sm font-medium mb-1">Status</label>
                                    <Select v-model="form.status" input-id="status" :options="statusOptions" option-label="label"
                                        option-value="value" option-disabled="disabled" class="w-full" :invalid="!!form.errors.status" />
                                    <small v-if="form.errors.status" class="p-error">{{ form.errors.status }}</small>
                                    <small v-else-if="form.status === 'shipped' && production.ship_to === 'customer' && production.status !== 'shipped'"
                                        class="text-surface-500 block mt-1">The shop's order is marked shipped too.</small>
                                </div>
                                <div>
                                    <label for="carrier" class="block text-sm font-medium mb-1">Carrier</label>
                                    <InputText id="carrier" v-model="form.carrier" class="w-full" maxlength="100" />
                                </div>
                                <div>
                                    <label for="tracking_number" class="block text-sm font-medium mb-1">Tracking number</label>
                                    <InputText id="tracking_number" v-model="form.tracking_number" class="w-full" maxlength="100" />
                                    <small v-if="form.errors.tracking_number" class="p-error">{{ form.errors.tracking_number }}</small>
                                </div>
                                <div>
                                    <label for="platform_notes" class="block text-sm font-medium mb-1">Internal notes</label>
                                    <Textarea id="platform_notes" v-model="form.platform_notes" rows="3" class="w-full" />
                                    <small class="text-surface-500">Not shown to the shop.</small>
                                </div>
                                <Button type="submit" label="Save" icon="pi pi-check" class="w-full" :loading="form.processing"
                                    :disabled="!form.isDirty" />
                            </form>
                        </template>
                    </Card>

                    <Card>
                        <template #title>Details</template>
                        <template #content>
                            <dl class="text-sm space-y-2">
                                <div class="flex justify-between gap-4"><dt class="text-surface-500">Shop</dt><dd>{{ production.shop }}</dd></div>
                                <div class="flex justify-between gap-4"><dt class="text-surface-500">Sent</dt><dd>{{ production.sent_at }}</dd></div>
                                <div v-if="production.sent_by" class="flex justify-between gap-4">
                                    <dt class="text-surface-500">Sent by</dt><dd class="text-right break-all">{{ production.sent_by }}</dd>
                                </div>
                                <div v-if="production.started_at" class="flex justify-between gap-4">
                                    <dt class="text-surface-500">Started</dt><dd>{{ production.started_at }}</dd>
                                </div>
                                <div v-if="production.shipped_at" class="flex justify-between gap-4">
                                    <dt class="text-surface-500">Shipped</dt><dd>{{ production.shipped_at }}</dd>
                                </div>
                                <template v-if="order">
                                    <div class="flex justify-between gap-4 border-t border-surface-100 pt-2">
                                        <dt class="text-surface-500">Order placed</dt><dd>{{ order.created_at }}</dd>
                                    </div>
                                    <div class="flex justify-between gap-4">
                                        <dt class="text-surface-500">Order status</dt><dd class="capitalize">{{ formatStatus(order.status) }}</dd>
                                    </div>
                                    <div class="flex justify-between gap-4">
                                        <dt class="text-surface-500">Payment</dt>
                                        <dd class="capitalize">{{ formatStatus(order.payment_method) }}, {{ formatStatus(order.payment_status) }}</dd>
                                    </div>
                                </template>
                            </dl>
                            <Link v-if="order?.url" :href="order.url" class="inline-block mt-4 text-sm text-primary-500 hover:underline">
                                <i class="pi pi-external-link text-xs mr-1"></i>Open the order
                            </Link>
                        </template>
                    </Card>
                </div>
            </div>
        </Container>
    </AdminLayout>
</template>
