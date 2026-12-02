<template>
    <InertiaHead title="Payment Settings" />
    <Container>
        <PageTitleSection title="Payments" />

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

            <!-- Payment methods -->
            <Card class="h-full">
                <template #title>
                    <div class="flex items-center gap-2">
                        <i class="pi pi-wallet text-xl"></i>
                        <span>Payment Methods</span>
                    </div>
                </template>
                <template #content>
                    <div class="flex items-center justify-between p-2 rounded">
                        <div class="mr-4 min-w-0 flex-1">
                            <div class="font-medium text-gray-800">Bank Transfer</div>
                            <div class="text-sm text-gray-500">Customer places the order; you send payment details.</div>
                        </div>
                        <ToggleSwitch class="shrink-0" v-model="form.payment_bank_transfer_enabled" />
                    </div>
                    <Divider />
                    <div class="flex items-center justify-between p-2 rounded">
                        <div class="mr-4 min-w-0 flex-1">
                            <div class="font-medium text-gray-800 flex items-center gap-2">
                                Card payments (Stripe)
                                <Tag v-if="!stripeConfigured" value="Not configured" severity="warn" />
                            </div>
                            <div class="text-sm text-gray-500">
                                Customers enter their card on our checkout page (Stripe Payment Element). Only shown at
                                checkout when a publishable key and a secret key for the active mode are set.
                            </div>
                        </div>
                        <ToggleSwitch class="shrink-0" v-model="form.payment_stripe_enabled" />
                    </div>
                    <small v-if="form.errors.payment_stripe_enabled" class="text-red-500 block mt-1">
                        {{ form.errors.payment_stripe_enabled }}
                    </small>

                    <Divider />

                    <div class="p-2">
                        <div class="font-medium text-gray-800 mb-2">Stripe mode</div>
                        <SelectButton v-model="form.stripe_mode" :options="modeOptions" optionLabel="label"
                            optionValue="value" :allowEmpty="false" />
                        <Message v-if="form.stripe_mode === 'test'" severity="warn" size="small" class="mt-3"
                            :closable="false">
                            Test mode: no real money is charged. Use card 4242 4242 4242 4242.
                        </Message>
                        <Message v-else severity="success" size="small" class="mt-3" :closable="false">
                            Live mode: real payments are processed.
                        </Message>
                        <Message v-if="usingEnvFallback" severity="info" size="small" class="mt-2" :closable="false">
                            No secret key saved for this mode - using STRIPE_SECRET from .env.
                        </Message>
                    </div>
                </template>
                <template #footer>
                    <div class="flex justify-between gap-2">
                        <Button label="Test connection" icon="pi pi-bolt" size="small" severity="secondary" outlined
                            :loading="testing" @click="testConnection" />
                        <Button label="Save" icon="pi pi-check" size="small" :loading="form.processing"
                            @click="submit" />
                    </div>
                </template>
            </Card>

            <!-- Webhook -->
            <Card class="h-full">
                <template #title>
                    <div class="flex items-center gap-2">
                        <i class="pi pi-link text-xl"></i>
                        <span>Stripe Webhook</span>
                    </div>
                </template>
                <template #content>
                    <p class="text-sm text-gray-600 mb-3">
                        In the Stripe Dashboard go to <strong>Developers → Webhooks → Add endpoint</strong>, use the URL
                        below and select these events. Then paste the endpoint's <em>Signing secret</em> (whsec_…) in the
                        key section below. Webhooks confirm payments even if the customer closes the browser.
                    </p>
                    <label class="block font-medium mb-1 text-gray-700">Endpoint URL</label>
                    <InputGroup>
                        <InputText :modelValue="webhookUrl" readonly class="w-full font-mono text-sm" />
                        <Button icon="pi pi-copy" severity="secondary" @click="copy(webhookUrl)" />
                    </InputGroup>

                    <label class="block font-medium mt-4 mb-1 text-gray-700">Events</label>
                    <div class="flex flex-wrap gap-2">
                        <Tag v-for="event in webhookEvents" :key="event" :value="event" severity="secondary"
                            class="font-mono" />
                    </div>
                    <p class="text-xs text-gray-500 mt-4">
                        Local development: <code>stripe listen --forward-to {{ webhookUrl }}</code>
                    </p>
                </template>
            </Card>

            <!-- Keys -->
            <Card v-for="mode in ['test', 'live']" :key="mode" class="h-full">
                <template #title>
                    <div class="flex items-center gap-2">
                        <i class="pi pi-key text-xl"></i>
                        <span>{{ mode === 'test' ? 'Test' : 'Live' }} API keys</span>
                        <Tag v-if="form.stripe_mode === mode" value="Active" severity="success" />
                    </div>
                </template>
                <template #content>
                    <div class="space-y-4">
                        <div>
                            <label :for="`pk_${mode}`" class="block font-medium mb-1 text-gray-700">Publishable
                                key</label>
                            <InputText :id="`pk_${mode}`" v-model="form[`stripe_${mode}_publishable_key`]"
                                class="w-full font-mono text-sm" :placeholder="`pk_${mode}_...`" autocomplete="off" />
                            <small class="text-gray-500 block mt-1">Required. Used to show the card form on the
                                checkout page.</small>
                            <small v-if="form.errors[`stripe_${mode}_publishable_key`]" class="text-red-500 block">
                                {{ form.errors[`stripe_${mode}_publishable_key`] }}</small>
                        </div>

                        <div v-for="field in secretFields(mode)" :key="field.key">
                            <label :for="field.key" class="block font-medium mb-1 text-gray-700">{{ field.label
                                }}</label>
                            <InputGroup>
                                <Password :inputId="field.key" v-model="form[field.key]" :feedback="false" toggleMask
                                    class="w-full" inputClass="w-full font-mono text-sm"
                                    :placeholder="maskedSecrets[field.key] || field.placeholder"
                                    :disabled="form.clear.includes(field.key)"
                                    :inputProps="{ autocomplete: 'new-password' }" />
                                <Button v-if="maskedSecrets[field.key]"
                                    :icon="form.clear.includes(field.key) ? 'pi pi-undo' : 'pi pi-trash'"
                                    severity="danger" outlined
                                    :title="form.clear.includes(field.key) ? 'Keep' : 'Remove on save'"
                                    @click="toggleClear(field.key)" />
                            </InputGroup>
                            <small class="text-gray-500 block mt-1">
                                <template v-if="form.clear.includes(field.key)">Will be removed when you save.</template>
                                <template v-else-if="maskedSecrets[field.key]">Saved (encrypted). Leave empty to keep
                                    the current value.</template>
                                <template v-else>Not set.</template>
                            </small>
                            <small v-if="form.errors[field.key]" class="text-red-500 block">{{ form.errors[field.key]
                                }}</small>
                        </div>
                    </div>
                </template>
                <template #footer>
                    <div class="flex justify-end">
                        <Button label="Save" icon="pi pi-check" size="small" :loading="form.processing"
                            @click="submit" />
                    </div>
                </template>
            </Card>
        </div>
    </Container>
</template>

<script setup>
import { ref } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { Head as InertiaHead } from '@inertiajs/vue3';
import { useToast } from 'primevue/usetoast';
import Container from '@/components/Container.vue';
import PageTitleSection from '@/components/PageTitleSection.vue';

defineOptions({
    layout: AdminLayout
});

const props = defineProps({
    settings: Object,
    maskedSecrets: Object,
    stripeConfigured: Boolean,
    usingEnvFallback: Boolean,
    webhookUrl: String,
    webhookEvents: Array,
});

const toast = useToast();

const modeOptions = [
    { label: 'Test', value: 'test' },
    { label: 'Live', value: 'live' },
];

const secretFields = (mode) => [
    { key: `stripe_${mode}_secret_key`, label: 'Secret key', placeholder: `sk_${mode}_...` },
    { key: `stripe_${mode}_webhook_secret`, label: 'Webhook signing secret', placeholder: 'whsec_...' },
];

const blankSecrets = () => ({
    stripe_test_secret_key: '',
    stripe_test_webhook_secret: '',
    stripe_live_secret_key: '',
    stripe_live_webhook_secret: '',
});

const form = useForm({
    payment_bank_transfer_enabled: !!props.settings.payment_bank_transfer_enabled,
    payment_stripe_enabled: !!props.settings.payment_stripe_enabled,
    stripe_mode: props.settings.stripe_mode || 'test',
    stripe_test_publishable_key: props.settings.stripe_test_publishable_key || '',
    stripe_live_publishable_key: props.settings.stripe_live_publishable_key || '',
    ...blankSecrets(),
    clear: [],
});

const toggleClear = (key) => {
    const i = form.clear.indexOf(key);
    if (i === -1) {
        form.clear.push(key);
        form[key] = '';
    } else {
        form.clear.splice(i, 1);
    }
};

const submit = () => {
    form.post(route('dashboard.settings.payments.update'), {
        preserveScroll: true,
        onSuccess: () => {
            // Secrets are write-only: never keep them in the page state after saving.
            Object.assign(form, blankSecrets(), { clear: [] });
        },
    });
};

const testing = ref(false);
const testConnection = () => {
    testing.value = true;
    router.post(route('dashboard.settings.payments.test'), {}, {
        preserveScroll: true,
        preserveState: true,
        onFinish: () => (testing.value = false),
    });
};

const copy = async (text) => {
    try {
        await navigator.clipboard.writeText(text);
        toast.add({ severity: 'success', summary: 'Copied', detail: 'Webhook URL copied.', life: 2000 });
    } catch {
        toast.add({ severity: 'warn', summary: 'Copy failed', detail: text, life: 4000 });
    }
};
</script>
