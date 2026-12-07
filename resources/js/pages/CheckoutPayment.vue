<template>
    <HeaderLayout>

        <Head title="Payment" />
        <Container>
            <PageTitleSection title="Payment" />

            <Message v-if="page.props.flash?.error" severity="error" class="mt-4" :closable="false">
                {{ page.props.flash.error }}
            </Message>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 pt-6">
                <div class="lg:col-span-2">
                    <Card>
                        <template #title>
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h2 class="text-lg font-semibold">Card Payment</h2>
                                <span class="text-sm font-normal text-surface-500">Order {{ order.order_number }}</span>
                            </div>
                        </template>
                        <template #content>
                            <form class="space-y-6" @submit.prevent="pay">
                                <div v-if="!elementReady && !loadFailed" class="space-y-3" aria-hidden="true">
                                    <Skeleton height="2.75rem" />
                                    <div class="grid grid-cols-2 gap-3">
                                        <Skeleton height="2.75rem" />
                                        <Skeleton height="2.75rem" />
                                    </div>
                                    <Skeleton height="2.75rem" />
                                </div>

                                <!-- Stripe mounts the Payment Element (card fields, wallets) here -->
                                <div ref="paymentElementContainer" />

                                <Message v-if="errorMessage" severity="error" :closable="false">
                                    {{ errorMessage }}
                                </Message>

                                <div class="flex flex-col-reverse sm:flex-row sm:justify-between gap-3">
                                    <Button type="button" label="Edit details" icon="pi pi-arrow-left" severity="secondary"
                                        outlined :loading="cancelling" :disabled="confirming" @click="editDetails" />
                                    <Button type="submit" :label="payLabel" icon="pi pi-lock" :loading="confirming"
                                        :disabled="!canPay" />
                                </div>

                                <p class="text-xs text-surface-500 flex items-center gap-2">
                                    <i class="pi pi-shield"></i>
                                    Payments are processed securely by Stripe. Your card details never reach our servers.
                                </p>
                            </form>
                        </template>
                    </Card>
                </div>

                <div class="lg:col-span-1 space-y-6">
                    <Card>
                        <template #title>
                            <h2 class="text-lg font-semibold">Your Order</h2>
                        </template>
                        <template #content>
                            <div class="space-y-4">
                                <div v-for="item in order.items" :key="item.id" class="flex justify-between items-center gap-3">
                                    <div class="flex-shrink-0 w-16 sm:w-20">
                                        <FramedArtworkPreview
                                            :artwork-image="item.artwork_data?.img_thumb || item.artwork_data?.img_medium || '/images/placeholder.png'"
                                            :frame="item.frame" :size="item.size" :type="item.type" />
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <p class="font-medium text-sm text-surface-900 truncate">
                                            {{ item.artwork_title || item.artwork_data?.title || 'Untitled' }}
                                        </p>
                                        <p class="text-xs text-surface-500">
                                            {{ item.type }} | {{ item.print_type === 'oil' ? 'Oil Print' : 'Mono Print' }} | {{ item.frame }} | {{ item.size }}
                                        </p>
                                    </div>
                                    <p class="text-sm font-semibold text-surface-700 whitespace-nowrap">
                                        {{ item.quantity }} x {{ formatCurrency(item.price) }}
                                    </p>
                                </div>
                            </div>
                            <Divider />
                            <div class="space-y-2 text-sm">
                                <div class="flex justify-between">
                                    <span>Subtotal</span>
                                    <span>{{ formatCurrency(subtotal) }}</span>
                                </div>
                                <div v-if="Number(order.discount_amount) > 0" class="flex justify-between text-green-600 font-medium">
                                    <span>Discount<template v-if="order.coupon_code"> ({{ order.coupon_code }})</template></span>
                                    <span>-{{ formatCurrency(order.discount_amount) }}</span>
                                </div>
                                <div class="flex justify-between font-bold text-lg pt-2 border-t">
                                    <span>Total</span>
                                    <span>{{ formatCurrency(order.total_amount) }}</span>
                                </div>
                            </div>
                        </template>
                    </Card>

                    <Card>
                        <template #title>
                            <h2 class="text-lg font-semibold">Billing Details</h2>
                        </template>
                        <template #content>
                            <div class="flex flex-col text-sm text-surface-700 space-y-1">
                                <span class="font-medium">{{ order.billing_first_name }} {{ order.billing_last_name }}</span>
                                <span>{{ order.billing_address }}</span>
                                <span>
                                    {{ order.billing_city }}<template v-if="order.billing_state_or_county">, {{ order.billing_state_or_county }}</template>
                                    {{ order.billing_postal_code }}
                                </span>
                                <span>{{ getCountryName(order.billing_country) }}</span>
                                <span>{{ order.billing_email }}</span>
                            </div>
                        </template>
                    </Card>
                </div>
            </div>
        </Container>
    </HeaderLayout>
</template>

<script setup>
import { ref, shallowRef, computed, onMounted, onBeforeUnmount } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { loadStripe } from '@stripe/stripe-js';
import HeaderLayout from '@/layouts/HeaderLayout.vue';
import FramedArtworkPreview from '@/components/FramedArtworkPreview.vue';
import { useCountries } from '@/composables/useCountries';

const props = defineProps({
    order: { type: Object, required: true },
    subtotal: { type: Number, default: 0 },
    // { publishableKey, clientSecret } of the order's Checkout Session (ui_mode: elements)
    stripe: { type: Object, required: true },
    // Prefill for the Payment Element's billing fields: { name, address: { line1, city, ... } }
    billingAddress: { type: Object, default: null },
});

const page = usePage();
const { getCountryName } = useCountries();

const paymentElementContainer = ref(null);
const actions = shallowRef(null);
const elementReady = ref(false);
const loadFailed = ref(false);
const canConfirm = ref(false);
const sessionTotal = ref(''); // Total formatted by Stripe from the session, e.g. "€90.00"
const confirming = ref(false);
const cancelling = ref(false);
const errorMessage = ref('');

let paymentElement = null;
let unmounted = false;
let expiredHandled = false;

const canPay = computed(() =>
    elementReady.value && canConfirm.value && !!actions.value && !confirming.value && !cancelling.value
);

// Stripe requires the amount shown to the customer to come from the session itself.
const payLabel = computed(() => (sessionTotal.value ? `Pay ${sessionTotal.value}` : 'Pay'));

function formatCurrency(value) {
    return new Intl.NumberFormat(undefined, { style: 'currency', currency: 'EUR' }).format(Number(value) || 0);
}

/**
 * Match the Payment Element (rendered in Stripe's iframe) to our PrimeVue theme.
 */
function buildAppearance() {
    const styles = getComputedStyle(document.documentElement);
    const cssVar = (name, fallback) => {
        const value = styles.getPropertyValue(name).trim();
        return /^(#|rgb|hsl)/i.test(value) || /^\d/.test(value) ? value : fallback;
    };

    return {
        theme: 'stripe',
        variables: {
            colorPrimary: cssVar('--p-primary-color', '#09090b'),
            colorText: cssVar('--p-text-color', '#27272a'),
            colorTextSecondary: cssVar('--p-text-muted-color', '#52525b'),
            colorBackground: cssVar('--p-form-field-background', '#ffffff'),
            colorDanger: cssVar('--p-red-500', '#ef4444'),
            // The shop's body font (App\Services\ShopFonts), loaded into Stripe's iframe below
            fontFamily: page.props.shop?.fonts?.body || "'Inter', sans-serif",
            borderRadius: cssVar('--p-form-field-border-radius', '6px'),
        },
    };
}

function showLoadError(message) {
    loadFailed.value = true;
    errorMessage.value = message
        || 'The card payment form could not be loaded. Please refresh the page, or go back and choose another payment method.';
}

function onSessionChange(session) {
    canConfirm.value = session.canConfirm;
    sessionTotal.value = session.total?.total?.amount || '';

    // The session expires 30 minutes after checkout; the server cancels the order and sends the customer back.
    if (session.status?.type === 'expired' && !expiredHandled) {
        expiredHandled = true;
        router.reload();
    }
}

onMounted(async () => {
    try {
        const stripe = await loadStripe(props.stripe.publishableKey);
        if (!stripe || unmounted) {
            if (!stripe) showLoadError();
            return;
        }

        const checkout = stripe.initCheckoutElementsSdk({
            clientSecret: props.stripe.clientSecret,
            elementsOptions: {
                appearance: buildAppearance(),
                fonts: [{
                    cssSrc: page.props.shop?.fonts?.stylesheet
                        || 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap',
                }],
            },
            defaultValues: props.billingAddress?.address?.country
                ? { billingAddress: props.billingAddress }
                : undefined,
        });

        checkout.on('change', onSessionChange);

        paymentElement = checkout.createPaymentElement();
        paymentElement.on('ready', () => (elementReady.value = true));
        paymentElement.on('loaderror', (event) => showLoadError(event?.error?.message));
        paymentElement.mount(paymentElementContainer.value);

        const result = await checkout.loadActions();
        if (unmounted) return;

        if (result.type === 'error') {
            showLoadError(result.error.message);
            return;
        }

        actions.value = result.actions;
        onSessionChange(result.actions.getSession());
    } catch (error) {
        console.error('Stripe initialisation failed:', error);
        showLoadError();
    }
});

onBeforeUnmount(() => {
    unmounted = true;
    paymentElement?.destroy();
});

async function pay() {
    if (!canPay.value) return;

    confirming.value = true;
    errorMessage.value = '';

    try {
        // On success Stripe.js redirects to the session's return_url, which verifies the payment server-side.
        const result = await actions.value.confirm();

        if (result.type === 'error') {
            errorMessage.value = result.error.message || 'Your payment could not be completed. Please try again.';
            confirming.value = false;
        }
    } catch (error) {
        console.error('Stripe confirm failed:', error);
        errorMessage.value = 'Something went wrong while processing your payment. Please try again.';
        confirming.value = false;
    }
}

function editDetails() {
    router.post(route('checkout.stripe.cancel', props.order.order_number), {}, {
        onStart: () => (cancelling.value = true),
        onFinish: () => (cancelling.value = false),
    });
}
</script>
