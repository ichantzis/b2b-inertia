<template>
    <InertiaHead title="General Settings" />
    <Container>
        <PageTitleSection title="General" />

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

            <Card class="h-full">
                <template #title>
                    <div class="flex items-center gap-2">
                        <i class="pi pi-cog text-xl"></i>
                        <span>General Configuration</span>
                    </div>
                </template>
                <template #content>
                    <div class="field">
                        <label for="admin_email" class="block font-medium mb-2 text-gray-700">
                            Admin Notification Email
                        </label>
                        <span class="p-input-icon-left w-full">
                            <i class="pi pi-envelope" />
                            <InputText id="admin_email" v-model="emailForm.admin_notification_email" class="w-full"
                                placeholder="admin@example.com" />
                        </span>
                        <small class="text-gray-500 block mt-1">Order notifications are sent here.</small>
                        <div v-if="emailForm.errors.admin_notification_email" class="text-red-500 text-xs mt-1">
                            {{ emailForm.errors.admin_notification_email }}
                        </div>
                    </div>
                </template>
                <template #footer>
                    <div class="flex justify-end">
                        <Button label="Save Email" icon="pi pi-check" size="small" :loading="emailForm.processing"
                            @click="submitEmail" />
                    </div>
                </template>
            </Card>

            <Card class="h-full">
                <template #title>
                    <div class="flex items-center gap-2">
                        <i class="pi pi-lock text-xl"></i>
                        <span>Access Control</span>
                    </div>
                </template>
                <template #content>
                    <div class="flex items-center justify-between p-2 rounded">
                        <div class="mr-4 min-w-0 flex-1">
                            <div class="font-medium text-gray-800">Hide Prices for Guests</div>
                            <div class="text-sm text-gray-500">
                                Users must log in to view prices/cart.
                            </div>
                        </div>
                        <ToggleSwitch class="shrink-0" v-model="toggles.require_login_for_prices"
                            @change="updateToggle('require_login_for_prices')" />
                    </div>
                    <Divider />
                    <div class="flex items-center justify-between p-2 rounded">
                        <div class="mr-4 min-w-0 flex-1">
                            <div class="font-medium text-gray-800">Open Public Registration</div>
                            <div class="text-sm text-gray-500">
                                If disabled, guests request access.
                            </div>
                        </div>
                        <ToggleSwitch class="shrink-0" v-model="toggles.allow_public_registration"
                            @change="updateToggle('allow_public_registration')" />
                    </div>
                </template>
            </Card>

            <!-- Retail shops: where orders sent to production are delivered -->
            <Card v-if="production" class="h-full">
                <template #title>
                    <div class="flex items-center gap-2">
                        <i class="pi pi-box text-xl"></i>
                        <span>Production &amp; Shipping</span>
                    </div>
                </template>
                <template #content>
                    <p class="text-sm text-gray-500 mb-4">
                        Orders you send to production are shipped to your customer, or to your shop.
                        You can change it for each order when you send it.
                    </p>
                    <div class="flex flex-col gap-2 mb-4">
                        <div class="flex items-center gap-2">
                            <RadioButton v-model="productionForm.default_ship_to" inputId="ship_to_customer" value="customer" />
                            <label for="ship_to_customer">Ship to the customer (default)</label>
                        </div>
                        <div class="flex items-center gap-2">
                            <RadioButton v-model="productionForm.default_ship_to" inputId="ship_to_shop" value="shop" />
                            <label for="ship_to_shop">Ship to my shop</label>
                        </div>
                    </div>

                    <div class="font-medium text-gray-800 mb-2">Shop address</div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div v-for="field in addressFields" :key="field.key" :class="field.wide ? 'sm:col-span-2' : ''">
                            <label :for="`ship_${field.key}`" class="block text-sm text-gray-700 mb-1">
                                {{ field.label }}<span v-if="field.required" class="text-gray-400"> *</span>
                            </label>
                            <Select v-if="field.key === 'country'" v-model="productionForm.ship_address.country"
                                :inputId="`ship_${field.key}`" :options="countries" optionLabel="name" optionValue="code"
                                filter placeholder="Country" class="w-full"
                                :invalid="!!productionForm.errors['ship_address.country']" />
                            <InputText v-else :id="`ship_${field.key}`" v-model="productionForm.ship_address[field.key]"
                                class="w-full" maxlength="255"
                                :invalid="!!productionForm.errors[`ship_address.${field.key}`]" />
                            <small v-if="productionForm.errors[`ship_address.${field.key}`]" class="text-red-500 text-xs">
                                {{ productionForm.errors[`ship_address.${field.key}`] }}
                            </small>
                        </div>
                    </div>
                    <small class="text-gray-500 block mt-2">* Needed to ship orders to your shop.</small>
                </template>
                <template #footer>
                    <div class="flex justify-end">
                        <Button label="Save" icon="pi pi-check" size="small" :loading="productionForm.processing"
                            @click="submitProduction" />
                    </div>
                </template>
            </Card>

            <!-- Shared catalog: only the platform admin syncs it -->
            <Card v-if="$page.props.auth.isPlatformAdmin" class="h-full">
                <template #title>
                    <div class="flex items-center gap-2">
                        <i class="pi pi-cloud-download text-xl"></i>
                        <span>Pictufy Sync Operations</span>
                    </div>
                </template>
                <template #content>
                    <div class="flex flex-col gap-4">
                        <div class="flex items-center justify-between border-b pb-3 border-gray-100">
                            <div>
                                <div class="font-medium text-gray-800">Sync Recent Artworks</div>
                                <div class="text-xs text-gray-500">Fetches latest 200 items &amp; syncs lists</div>
                            </div>
                            <Button label="Run Sync" icon="pi pi-refresh" size="small"
                                :loading="processingCommand === 'sync_recent'" @click="runCommand('sync_recent')" />
                        </div>

                        <div class="flex items-center justify-between border-b pb-3 border-gray-100">
                            <div>
                                <div class="font-medium text-gray-800">Sync Lists</div>
                                <div class="text-xs text-gray-500">Updates lists from Pictufy, removes deleted ones</div>
                            </div>
                            <Button label="Sync Lists" icon="pi pi-list" severity="secondary" size="small"
                                :loading="processingCommand === 'sync_lists'" @click="runCommand('sync_lists')" />
                        </div>

                        <div class="flex items-center justify-between border-b pb-3 border-gray-100">
                            <div>
                                <div class="font-medium text-gray-800">Update Ranks</div>
                                <div class="text-xs text-gray-500">Updates Trending, Best Selling & Recommended
                                </div>
                            </div>
                            <Button label="Update Ranks" icon="pi pi-chart-line" severity="secondary" size="small"
                                :loading="processingCommand === 'update_ranks'" @click="runCommand('update_ranks')" />
                        </div>

                        <div class="flex items-center justify-between">
                            <div>
                                <div class="font-medium text-gray-800">Prune Expired</div>
                                <div class="text-xs text-gray-500">Removes artworks with expired licenses</div>
                            </div>
                            <Button label="Prune" icon="pi pi-trash" severity="danger" size="small" outlined
                                :loading="processingCommand === 'prune_expired'" @click="runCommand('prune_expired')" />
                        </div>
                    </div>
                </template>
            </Card>
        </div>
    </Container>
</template>

<script setup>
import { ref, reactive } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { Head as InertiaHead } from '@inertiajs/vue3';
import Card from 'primevue/card';
import InputText from 'primevue/inputtext';
import Button from 'primevue/button';
import ToggleSwitch from 'primevue/toggleswitch';
import Divider from 'primevue/divider';
import { useToast } from 'primevue/usetoast';
import Container from '@/components/Container.vue';
import PageTitleSection from '@/components/PageTitleSection.vue';
import { useCountries } from '@/composables/useCountries';

defineOptions({ 
    layout: AdminLayout 
});

const props = defineProps({
    settings: Object,
    production: { type: Object, default: null }, // null on the original shop
});

const toast = useToast();

// ----------------------------------------------------------------
// Production & shipping (retail shops)
// ----------------------------------------------------------------
const { countries } = useCountries();

const addressFields = [
    { key: 'name', label: 'Name', required: true },
    { key: 'company', label: 'Company' },
    { key: 'address', label: 'Address', required: true, wide: true },
    { key: 'city', label: 'City', required: true },
    { key: 'postal_code', label: 'Postal code', required: true },
    { key: 'country', label: 'Country', required: true },
    { key: 'phone', label: 'Phone' },
];

const productionForm = useForm({
    default_ship_to: props.production?.default_ship_to || 'customer',
    ship_address: { ...(props.production?.ship_address || {}) },
});

const submitProduction = () => {
    productionForm.post(route('dashboard.settings.production.update'), { preserveScroll: true });
};

// ----------------------------------------------------------------
// 1. Toggles (Auto-Save)
// ----------------------------------------------------------------
const toggles = reactive({
    require_login_for_prices: !!props.settings.require_login_for_prices,
    allow_public_registration: !!props.settings.allow_public_registration,
});

const updateToggle = (key) => {
    router.post(route('dashboard.settings.update'), {
        [key]: toggles[key]
    }, {
        preserveScroll: true,
        onSuccess: () => {
            toast.add({ severity: 'success', summary: 'Updated', detail: 'Setting updated.', life: 3000 });
        },
        onError: () => {
            toggles[key] = !toggles[key];
            toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to update setting.', life: 3000 });
        }
    });
};

// ----------------------------------------------------------------
// 2. Admin Email Form
// ----------------------------------------------------------------
const emailForm = useForm({
    admin_notification_email: props.settings.admin_notification_email || '',
});

const submitEmail = () => {
    emailForm.post(route('dashboard.settings.update'), {
        preserveScroll: true,
        onSuccess: () => {
            toast.add({ severity: 'success', summary: 'Saved', detail: 'Admin email updated.', life: 3000 });
        }
    });
};

const processingCommand = ref(null);

const runCommand = (key) => {
    processingCommand.value = key;

    router.post(route('dashboard.settings.command'), {
        command_key: key
    }, {
        preserveScroll: true,
        onFinish: () => {
            processingCommand.value = null;
        },
        onError: () => {
            toast.add({ severity: 'error', summary: 'Error', detail: 'Operation failed.', life: 3000 });
        }
    });
};
</script>