<template>
    <Card>
        <template #title>
            <div class="flex justify-between items-center gap-2">
                <span class="flex items-center gap-2"><i class="pi pi-box"></i>Production</span>
                <Tag v-if="production" :value="productionStatusLabel(production.status)"
                    :severity="productionStatusSeverity(production.status)" />
                <Tag v-else value="Not sent" severity="secondary" />
            </div>
        </template>
        <template #content>
            <!-- Sent: its progress -->
            <div v-if="production" class="space-y-2 text-sm">
                <div class="flex justify-between">
                    <span class="text-gray-500">Sent</span>
                    <span>{{ production.sent_at }}</span>
                </div>
                <div v-if="production.started_at" class="flex justify-between">
                    <span class="text-gray-500">In production since</span>
                    <span>{{ production.started_at }}</span>
                </div>
                <div v-if="production.shipped_at" class="flex justify-between">
                    <span class="text-gray-500">Shipped</span>
                    <span>{{ production.shipped_at }}</span>
                </div>
                <div class="flex justify-between gap-4">
                    <span class="text-gray-500">Ships to</span>
                    <span class="text-right">
                        {{ production.ship_to === 'shop' ? 'Your shop' : 'The customer' }}
                        <span v-if="production.shipping_address" class="block text-xs text-gray-500">
                            {{ [production.shipping_address.name, production.shipping_address.city].filter(Boolean).join(', ') }}
                        </span>
                    </span>
                </div>
                <div v-if="production.wholesale" class="flex justify-between">
                    <span class="text-gray-500">Wholesale cost</span>
                    <span class="font-medium">
                        {{ production.wholesale_missing ? 'To be confirmed' : formatCurrency(production.wholesale_total) }}
                    </span>
                </div>
                <div v-if="production.tracking_number" class="pt-2">
                    <span class="text-gray-500 block">Tracking</span>
                    <span class="font-mono text-xs break-all">
                        {{ production.carrier ? `${production.carrier}: ` : '' }}{{ production.tracking_number }}
                    </span>
                </div>
                <div v-if="production.shop_notes" class="pt-2">
                    <span class="text-gray-500 block">Your notes</span>
                    <span class="whitespace-pre-line">{{ production.shop_notes }}</span>
                </div>
            </div>

            <!-- Not sent yet: what sending would do -->
            <div v-else-if="preview" class="space-y-3 text-sm">
                <Message v-if="!preview.can_send" severity="secondary" size="small" :closable="false">
                    {{ preview.reason }}
                </Message>

                <template v-if="preview.wholesale">
                    <div v-for="line in costLines" :key="line.id" class="flex justify-between gap-4">
                        <span class="truncate">{{ line.quantity }} × {{ line.title }}
                            <span class="text-xs text-gray-500">({{ line.size }})</span></span>
                        <span :class="line.price === null ? 'text-orange-600' : ''">
                            {{ line.price === null ? 'no price' : formatCurrency(line.price * line.quantity) }}
                        </span>
                    </div>
                    <div class="flex justify-between border-t border-gray-100 pt-2 font-medium">
                        <span>Wholesale cost</span>
                        <span>{{ preview.wholesale_missing ? 'To be confirmed' : formatCurrency(preview.wholesale_total) }}</span>
                    </div>
                    <p v-if="preview.wholesale_missing" class="text-xs text-orange-600">
                        Some items are not on the wholesale price list yet; the platform will confirm their cost.
                    </p>
                </template>
                <p v-else-if="preview.can_send" class="text-gray-500">
                    Adds this order to the production queue.
                </p>
                <small v-if="sendForm.errors.production" class="p-error block">{{ sendForm.errors.production }}</small>
            </div>

            <small v-if="withdrawForm.errors.production" class="p-error block mt-2">{{ withdrawForm.errors.production }}</small>
        </template>
        <template #footer>
            <Button v-if="production?.can_withdraw" type="button" label="Withdraw from production" icon="pi pi-undo"
                severity="danger" outlined size="small" class="w-full" :loading="withdrawForm.processing"
                @click="confirmWithdraw" />
            <Button v-else-if="!production && preview?.can_send" type="button" label="Send to production"
                icon="pi pi-send" size="small" class="w-full" @click="openSendDialog" />
        </template>
    </Card>

    <Dialog v-model:visible="sendDialogVisible" modal header="Send to production" :style="{ width: '30rem' }">
        <div v-if="preview" class="space-y-4 text-sm">
            <div>
                <span class="block font-medium mb-2">Ship to</span>
                <div class="space-y-2">
                    <div v-for="option in preview.ship_to_options" :key="option" class="flex items-start gap-2">
                        <RadioButton v-model="sendForm.ship_to" :inputId="`ship_to_${option}`" :value="option" />
                        <label :for="`ship_to_${option}`">
                            {{ option === 'shop' ? 'Your shop' : 'The customer (shipping address of the order)' }}
                            <span v-if="option === 'shop'" class="block text-xs text-gray-500">
                                {{ shopAddressLine }}
                            </span>
                        </label>
                    </div>
                </div>
                <p v-if="preview.wholesale && !preview.ship_to_options.includes('shop')" class="text-xs text-gray-500 mt-2">
                    To ship to your shop instead, add its address in Settings &gt; General.
                </p>
                <small v-if="sendForm.errors.ship_to" class="p-error block">{{ sendForm.errors.ship_to }}</small>
            </div>

            <div>
                <label for="production_notes" class="block font-medium mb-1">Notes for production</label>
                <Textarea id="production_notes" v-model="sendForm.notes" rows="3" class="w-full" maxlength="1000"
                    placeholder="(optional)" />
                <small v-if="sendForm.errors.notes" class="p-error block">{{ sendForm.errors.notes }}</small>
            </div>

            <p v-if="preview.wholesale" class="text-gray-600">
                Wholesale cost:
                <strong>{{ preview.wholesale_missing ? 'to be confirmed' : formatCurrency(preview.wholesale_total) }}</strong>.
                You can withdraw the order until production starts.
            </p>
            <p v-else class="text-gray-600">You can withdraw the order until production starts.</p>
            <small v-if="sendForm.errors.production" class="p-error block">{{ sendForm.errors.production }}</small>
        </div>
        <template #footer>
            <Button type="button" label="Cancel" severity="secondary" text @click="sendDialogVisible = false" />
            <Button type="button" label="Send to production" icon="pi pi-send" :loading="sendForm.processing"
                :disabled="!sendForm.ship_to" @click="submitSend" />
        </template>
    </Dialog>

    <ConfirmDialog group="production" />
</template>

<script setup>
import { computed, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import { productionStatusLabel, productionStatusSeverity } from '@/composables/useProductionStatus';

const props = defineProps({
    orderId: { type: Number, required: true },
    items: { type: Array, default: () => [] },
    production: { type: Object, default: null },
    preview: { type: Object, default: null },
});

const confirm = useConfirm();

const formatCurrency = (value) => new Intl.NumberFormat('el-GR', { style: 'currency', currency: 'EUR' })
    .format(Number(value || 0));

// The order's items with their estimated wholesale price.
const costLines = computed(() => {
    const prices = Object.fromEntries((props.preview?.items || []).map((i) => [i.order_item_id, i.wholesale_price]));

    return props.items.map((item) => ({
        id: item.id,
        title: item.artwork_data?.title || item.artwork_title || 'Untitled',
        size: item.size,
        quantity: Number(item.quantity),
        price: prices[item.id] ?? null,
    }));
});

const shopAddressLine = computed(() => {
    const a = props.preview?.ship_address || {};
    return [a.name, a.address, a.city, a.postal_code, a.country].filter(Boolean).join(', ');
});

// --- Sending ---
const sendDialogVisible = ref(false);
const sendForm = useForm({ ship_to: null, notes: '' });

const openSendDialog = () => {
    sendForm.clearErrors();
    sendForm.ship_to = props.preview?.default_ship_to || props.preview?.ship_to_options?.[0] || null;
    sendDialogVisible.value = true;
};

const submitSend = () => {
    sendForm.post(route('dashboard.orders.production.store', props.orderId), {
        preserveScroll: true,
        onSuccess: () => {
            sendDialogVisible.value = false;
            sendForm.reset();
        },
    });
};

// --- Withdrawing ---
const withdrawForm = useForm({});

const confirmWithdraw = () => {
    confirm.require({
        group: 'production',
        header: 'Withdraw from production',
        message: 'Take this order back from the production queue? You can send it again later.',
        icon: 'pi pi-exclamation-triangle',
        rejectProps: { label: 'Keep it', severity: 'secondary', text: true },
        acceptProps: { label: 'Withdraw', severity: 'danger' },
        accept: () => withdrawForm.delete(route('dashboard.orders.production.destroy', props.orderId), {
            preserveScroll: true,
        }),
    });
};
</script>
