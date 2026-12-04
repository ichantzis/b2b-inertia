<template>
    <AdminLayout :title="`Order ${orderForm.order_number}`">
        <InertiaHead :title="`Admin - Order ${orderForm.order_number}`" />
        <Container>
            <PageTitleSection :title="`Order Details: ${orderForm.order_number}`"
                :breadcrumbs="`Dashboard > Orders > ${orderForm.order_number}`" />

            <div class="mt-6">
                <form @submit.prevent="updateOrderDetails">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                        <div class="md:col-span-2 space-y-6">
                            <Card>
                                <template #title>
                                    <div class="flex justify-between items-center">
                                        <span>Order Information</span>
                                    </div>
                                </template>
                                <template #content>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                        <div class="mb-2"><strong>Order Date:</strong> {{ formatDate(order.created_at)
                                            }}</div>
                                        <div class="mb-2"><strong>Last Updated:</strong> {{ formatDate(order.updated_at)
                                            }}</div>
                                        <div class="border-t border-gray-100 pt-4 mt-4 space-y-3">
                                            <div class="flex justify-between text-sm">
                                                <span class="text-gray-500">Subtotal</span>
                                                <span class="font-medium text-gray-900">
                                                    {{ formatCurrency(parseFloat(order.total_amount) +
                                                        parseFloat(order.discount_amount)) }}
                                                </span>
                                            </div>

                                            <div v-if="Number(order.discount_amount) > 0"
                                                class="flex justify-between text-sm">
                                                <span class="text-green-600 flex items-center">
                                                    <i class="pi pi-tag mr-2 text-xs"></i>
                                                    Discount ({{ order.coupon_code }})
                                                </span>
                                                <span class="font-medium text-green-600">
                                                    -{{ formatCurrency(order.discount_amount) }}
                                                </span>
                                            </div>

                                            <div
                                                class="flex justify-between text-base font-bold text-gray-900 pt-2 border-t border-gray-100">
                                                <span>Total Amount</span>
                                                <span>{{ formatCurrency(order.total_amount) }}</span>
                                            </div>
                                        </div>
                                        <div class="mb-2"><strong>Payment Method:</strong> {{
                                            order.payment_method_label || order.payment_method }}
                                        </div>
                                        <div>
                                            <label for="status"
                                                class="block text-sm font-medium text-gray-700 dark:text-gray-300">Order
                                                Status</label>
                                            <Select id="status" v-model="orderForm.status" :options="orderStatusOptions"
                                                optionLabel="label" optionValue="value" placeholder="Select Status"
                                                class="w-full mt-1" :class="{ 'p-invalid': orderForm.errors.status }" />
                                            <small v-if="orderForm.errors.status" class="p-error">{{
                                                orderForm.errors.status }}</small>
                                        </div>
                                        <div>
                                            <label for="payment_status"
                                                class="block text-sm font-medium text-gray-700 dark:text-gray-300">Payment
                                                Status</label>
                                            <Select id="payment_status" v-model="orderForm.payment_status"
                                                :options="paymentStatusOptions" optionLabel="label" optionValue="value"
                                                placeholder="Select Payment Status" class="w-full mt-1"
                                                :class="{ 'p-invalid': orderForm.errors.payment_status }" />
                                            <small v-if="orderForm.errors.payment_status" class="p-error">{{
                                                orderForm.errors.payment_status }}</small>
                                        </div>
                                        <div>
                                            <label for="transaction_id"
                                                class="block text-sm font-medium text-gray-700 dark:text-gray-300">Transaction
                                                ID</label>
                                            <InputText id="transaction_id" v-model="orderForm.transaction_id"
                                                class="w-full mt-1"
                                                :class="{ 'p-invalid': orderForm.errors.transaction_id }" />
                                            <small v-if="orderForm.errors.transaction_id" class="p-error">{{
                                                orderForm.errors.transaction_id }}</small>
                                        </div>
                                    </div>
                                </template>
                            </Card>

                            <Card>
                                <template #title>
                                    <div class="flex justify-between items-center">
                                        <span>Billing Details</span>
                                        <Button icon="pi pi-pencil" text rounded size="small"
                                            @click="toggleEditMode('billing')" aria-label="Edit Billing Details" />
                                    </div>
                                </template>
                                <template #content>
                                    <div v-if="!editModes.billing" class="space-y-1 text-sm">
                                        <p>{{ orderForm.billing_first_name }} {{ orderForm.billing_last_name }}</p>
                                        <p>{{ orderForm.billing_email }}</p>
                                        <p>{{ orderForm.billing_address }}</p>
                                        <p>{{ orderForm.billing_city }}, {{ orderForm.billing_state_or_county }} {{
                                            orderForm.billing_postal_code }}</p>
                                        <p>{{ getCountryName(orderForm.billing_country) }}</p>
                                        <p v-if="orderForm.billing_phone">Phone: {{ orderForm.billing_phone }}</p>
                                    </div>
                                    <div v-else class="space-y-4">
                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                            <div>
                                                <label for="billing_first_name">First Name</label>
                                                <InputText id="billing_first_name"
                                                    v-model="orderForm.billing_first_name" class="w-full"
                                                    :class="{ 'p-invalid': orderForm.errors.billing_first_name }" />
                                                <small v-if="orderForm.errors.billing_first_name" class="p-error">{{
                                                    orderForm.errors.billing_first_name }}</small>
                                            </div>
                                            <div>
                                                <label for="billing_last_name">Last Name</label>
                                                <InputText id="billing_last_name" v-model="orderForm.billing_last_name"
                                                    class="w-full"
                                                    :class="{ 'p-invalid': orderForm.errors.billing_last_name }" />
                                                <small v-if="orderForm.errors.billing_last_name" class="p-error">{{
                                                    orderForm.errors.billing_last_name }}</small>
                                            </div>
                                        </div>
                                        <div>
                                            <label for="billing_email">Email</label>
                                            <InputText id="billing_email" type="email" v-model="orderForm.billing_email"
                                                class="w-full"
                                                :class="{ 'p-invalid': orderForm.errors.billing_email }" />
                                            <small v-if="orderForm.errors.billing_email" class="p-error">{{
                                                orderForm.errors.billing_email }}</small>
                                        </div>
                                        <div>
                                            <label for="billing_address">Street Address</label>
                                            <InputText id="billing_address" v-model="orderForm.billing_address"
                                                class="w-full"
                                                :class="{ 'p-invalid': orderForm.errors.billing_address }" />
                                            <small v-if="orderForm.errors.billing_address" class="p-error">{{
                                                orderForm.errors.billing_address }}</small>
                                        </div>
                                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                            <div>
                                                <label for="billing_city">City</label>
                                                <InputText id="billing_city" v-model="orderForm.billing_city"
                                                    class="w-full"
                                                    :class="{ 'p-invalid': orderForm.errors.billing_city }" />
                                                <small v-if="orderForm.errors.billing_city" class="p-error">{{
                                                    orderForm.errors.billing_city }}</small>
                                            </div>
                                            <div>
                                                <label for="billing_state_or_county">State/County</label>
                                                <InputText id="billing_state_or_county"
                                                    v-model="orderForm.billing_state_or_county" class="w-full"
                                                    :class="{ 'p-invalid': orderForm.errors.billing_state_or_county }" />
                                                <small v-if="orderForm.errors.billing_state_or_county"
                                                    class="p-error">{{ orderForm.errors.billing_state_or_county
                                                    }}</small>
                                            </div>
                                            <div>
                                                <label for="billing_postal_code">Postal Code</label>
                                                <InputText id="billing_postal_code"
                                                    v-model="orderForm.billing_postal_code" class="w-full"
                                                    :class="{ 'p-invalid': orderForm.errors.billing_postal_code }" />
                                                <small v-if="orderForm.errors.billing_postal_code" class="p-error">{{
                                                    orderForm.errors.billing_postal_code }}</small>
                                            </div>
                                        </div>
                                        <div>
                                            <label for="billingCountryEdit"
                                                class="block font-medium mb-1">Country</label>
                                            <Select inputId="billingCountryEdit"
                                                v-model="orderForm.billing_country_object" :options="countries" filter
                                                optionLabel="name" placeholder="Select a country"
                                                :class="{ 'p-invalid': orderForm.errors.billing_country }"
                                                class="w-full" @change="onBillingCountryChange" dataKey="code">
                                                <template #value="slotProps">
                                                    <div v-if="slotProps.value" class="flex items-center">
                                                        <span v-if="slotProps.value.code"
                                                            :class="`fi fi-${slotProps.value.code.toLowerCase()} mr-2 rounded-sm`"
                                                            style="font-size: 1.2rem;"></span>
                                                        <div v-else class="mr-2 inline-block rounded-sm"
                                                            style="width: 20px; height:15px; background-color: #f0f0f0;">
                                                        </div>
                                                        <div>{{ slotProps.value.name }}</div>
                                                    </div>
                                                    <span v-else>{{ slotProps.placeholder }}</span>
                                                </template>
                                                <template #option="slotProps">
                                                    <div class="flex items-center">
                                                        <span v-if="slotProps.option.code"
                                                            :class="`fi fi-${slotProps.option.code.toLowerCase()} mr-2 rounded-sm`"
                                                            style="font-size: 1.2rem;"></span>
                                                        <div v-else class="mr-2 inline-block rounded-sm"
                                                            style="width: 20px; height:15px; background-color: #f0f0f0;">
                                                        </div>
                                                        <div>{{ slotProps.option.name }}</div>
                                                    </div>
                                                </template>
                                            </Select>
                                            <small v-if="orderForm.errors.billing_country" class="p-error">{{
                                                orderForm.errors.billing_country }}</small>
                                        </div>
                                        <div>
                                            <label for="billing_phone">Phone</label>
                                            <InputText id="billing_phone" v-model="orderForm.billing_phone"
                                                class="w-full"
                                                :class="{ 'p-invalid': orderForm.errors.billing_phone }" />
                                            <small v-if="orderForm.errors.billing_phone" class="p-error">{{
                                                orderForm.errors.billing_phone }}</small>
                                        </div>
                                    </div>

                                    <div v-if="editModes.billing" class="mt-4 pt-4 border-t">
                                        <div class="flex items-center mb-3">
                                            <Checkbox inputId="wantsInvoiceEdit" v-model="orderForm.wants_invoice"
                                                :binary="true" />
                                            <label for="wantsInvoiceEdit" class="ml-2 font-medium">Requires Invoice
                                                Details</label>
                                        </div>
                                        <template v-if="orderForm.wants_invoice">
                                            <div class="space-y-4">
                                                <div>
                                                    <label for="invoice_company_name">Company Name</label>
                                                    <InputText id="invoice_company_name"
                                                        v-model="orderForm.invoice_company_name" class="w-full"
                                                        :class="{ 'p-invalid': orderForm.errors.invoice_company_name }" />
                                                    <small v-if="orderForm.errors.invoice_company_name"
                                                        class="p-error">{{ orderForm.errors.invoice_company_name
                                                        }}</small>
                                                </div>
                                                <div>
                                                    <label for="invoice_vat_number">VAT Number</label>
                                                    <InputText id="invoice_vat_number"
                                                        v-model="orderForm.invoice_vat_number" class="w-full"
                                                        :class="{ 'p-invalid': orderForm.errors.invoice_vat_number }" />
                                                    <small v-if="orderForm.errors.invoice_vat_number" class="p-error">{{
                                                        orderForm.errors.invoice_vat_number }}</small>
                                                </div>
                                                <div>
                                                    <label for="invoice_profession">Profession</label>
                                                    <InputText id="invoice_profession"
                                                        v-model="orderForm.invoice_profession" class="w-full"
                                                        :class="{ 'p-invalid': orderForm.errors.invoice_profession }" />
                                                    <small v-if="orderForm.errors.invoice_profession" class="p-error">{{
                                                        orderForm.errors.invoice_profession }}</small>
                                                </div>
                                                <div>
                                                    <label for="invoice_tax_office">Tax Office</label>
                                                    <InputText id="invoice_tax_office"
                                                        v-model="orderForm.invoice_tax_office" class="w-full"
                                                        :class="{ 'p-invalid': orderForm.errors.invoice_tax_office }" />
                                                    <small v-if="orderForm.errors.invoice_tax_office" class="p-error">{{
                                                        orderForm.errors.invoice_tax_office }}</small>
                                                </div>
                                            </div>
                                        </template>
                                    </div>
                                    <div v-else-if="!editModes.billing && orderForm.wants_invoice"
                                        class="mt-4 pt-4 border-t space-y-1 text-sm">
                                        <h4 class="font-semibold mb-1">Invoice Details:</h4>
                                        <p v-if="orderForm.invoice_company_name">Company: {{
                                            orderForm.invoice_company_name }}</p>
                                        <p v-if="orderForm.invoice_vat_number">VAT: {{ orderForm.invoice_vat_number }}
                                        </p>
                                        <p v-if="orderForm.invoice_profession">Profession: {{
                                            orderForm.invoice_profession }}</p>
                                        <p v-if="orderForm.invoice_tax_office">Tax Office: {{
                                            orderForm.invoice_tax_office }}</p>
                                    </div>
                                </template>
                            </Card>

                            <Card>
                                <template #title>
                                    <div class="flex justify-between items-center">
                                        <span>Shipping Details</span>
                                        <Button icon="pi pi-pencil" text rounded size="small"
                                            @click="toggleEditMode('shipping')" aria-label="Edit Shipping Details" />
                                    </div>
                                </template>
                                <template #content>
                                    <div v-if="!editModes.shipping" class="space-y-1 text-sm">
                                        <p v-if="!orderForm.shipping_is_different"
                                            class="italic text-gray-500 dark:text-gray-400">Same as billing address.</p>
                                        <template v-else>
                                            <p>{{ orderForm.shipping_first_name }} {{ orderForm.shipping_last_name }}
                                            </p>
                                            <p v-if="orderForm.shipping_email">{{ orderForm.shipping_email }}</p>
                                            <p>{{ orderForm.shipping_address }}</p>
                                            <p>{{ orderForm.shipping_city }}, {{ orderForm.shipping_state_or_county }}
                                                {{ orderForm.shipping_postal_code }}</p>
                                            <p>{{ getCountryName(orderForm.shipping_country) }}</p>
                                            <p v-if="orderForm.shipping_phone">Phone: {{ orderForm.shipping_phone }}</p>
                                        </template>
                                    </div>
                                    <div v-else class="space-y-4">
                                        <div class="flex items-center">
                                            <Checkbox inputId="shippingIsDifferentEdit"
                                                v-model="orderForm.shipping_is_different" :binary="true" />
                                            <label for="shippingIsDifferentEdit" class="ml-2 font-medium">Ship to a
                                                different address</label>
                                        </div>
                                        <template v-if="orderForm.shipping_is_different">
                                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                                <div>
                                                    <label for="shipping_first_name">First Name</label>
                                                    <InputText id="shipping_first_name"
                                                        v-model="orderForm.shipping_first_name" class="w-full"
                                                        :class="{ 'p-invalid': orderForm.errors.shipping_first_name }" />
                                                    <small v-if="orderForm.errors.shipping_first_name"
                                                        class="p-error">{{ orderForm.errors.shipping_first_name
                                                        }}</small>
                                                </div>
                                                <div>
                                                    <label for="shipping_last_name">Last Name</label>
                                                    <InputText id="shipping_last_name"
                                                        v-model="orderForm.shipping_last_name" class="w-full"
                                                        :class="{ 'p-invalid': orderForm.errors.shipping_last_name }" />
                                                    <small v-if="orderForm.errors.shipping_last_name" class="p-error">{{
                                                        orderForm.errors.shipping_last_name }}</small>
                                                </div>
                                            </div>
                                            <div>
                                                <label for="shipping_email">Email</label>
                                                <InputText id="shipping_email" type="email"
                                                    v-model="orderForm.shipping_email" class="w-full"
                                                    :class="{ 'p-invalid': orderForm.errors.shipping_email }" />
                                                <small v-if="orderForm.errors.shipping_email" class="p-error">{{
                                                    orderForm.errors.shipping_email }}</small>
                                            </div>
                                            <div>
                                                <label for="shipping_address">Street Address</label>
                                                <InputText id="shipping_address" v-model="orderForm.shipping_address"
                                                    class="w-full"
                                                    :class="{ 'p-invalid': orderForm.errors.shipping_address }" />
                                                <small v-if="orderForm.errors.shipping_address" class="p-error">{{
                                                    orderForm.errors.shipping_address }}</small>
                                            </div>
                                            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                                <div>
                                                    <label for="shipping_city">City</label>
                                                    <InputText id="shipping_city" v-model="orderForm.shipping_city"
                                                        class="w-full"
                                                        :class="{ 'p-invalid': orderForm.errors.shipping_city }" />
                                                    <small v-if="orderForm.errors.shipping_city" class="p-error">{{
                                                        orderForm.errors.shipping_city }}</small>
                                                </div>
                                                <div>
                                                    <label for="shipping_state_or_county">State/County</label>
                                                    <InputText id="shipping_state_or_county"
                                                        v-model="orderForm.shipping_state_or_county" class="w-full"
                                                        :class="{ 'p-invalid': orderForm.errors.shipping_state_or_county }" />
                                                    <small v-if="orderForm.errors.shipping_state_or_county"
                                                        class="p-error">{{ orderForm.errors.shipping_state_or_county
                                                        }}</small>
                                                </div>
                                                <div>
                                                    <label for="shipping_postal_code">Postal Code</label>
                                                    <InputText id="shipping_postal_code"
                                                        v-model="orderForm.shipping_postal_code" class="w-full"
                                                        :class="{ 'p-invalid': orderForm.errors.shipping_postal_code }" />
                                                    <small v-if="orderForm.errors.shipping_postal_code"
                                                        class="p-error">{{ orderForm.errors.shipping_postal_code
                                                        }}</small>
                                                </div>
                                            </div>
                                            <div>
                                                <label for="shippingCountryEdit"
                                                    class="block font-medium mb-1">Country</label>
                                                <Select inputId="shippingCountryEdit"
                                                    v-model="orderForm.shipping_country_object" :options="countries"
                                                    filter optionLabel="name" placeholder="Select a country"
                                                    :class="{ 'p-invalid': orderForm.errors.shipping_country }"
                                                    class="w-full" @change="onShippingCountryChange" dataKey="code">
                                                    <template #value="slotProps">
                                                        <div v-if="slotProps.value" class="flex items-center">
                                                            <span v-if="slotProps.value.code"
                                                                :class="`fi fi-${slotProps.value.code.toLowerCase()} mr-2 rounded-sm`"
                                                                style="font-size: 1.2rem;"></span>
                                                            <div v-else class="mr-2 inline-block rounded-sm"
                                                                style="width: 20px; height:15px; background-color: #f0f0f0;">
                                                            </div>
                                                            <div>{{ slotProps.value.name }}</div>
                                                        </div>
                                                        <span v-else>{{ slotProps.placeholder }}</span>
                                                    </template>
                                                    <template #option="slotProps">
                                                        <div class="flex items-center">
                                                            <span v-if="slotProps.option.code"
                                                                :class="`fi fi-${slotProps.option.code.toLowerCase()} mr-2 rounded-sm`"
                                                                style="font-size: 1.2rem;"></span>
                                                            <div v-else class="mr-2 inline-block rounded-sm"
                                                                style="width: 20px; height:15px; background-color: #f0f0f0;">
                                                            </div>
                                                            <div>{{ slotProps.option.name }}</div>
                                                        </div>
                                                    </template>
                                                </Select>
                                                <small v-if="orderForm.errors.shipping_country" class="p-error">{{
                                                    orderForm.errors.shipping_country }}</small>
                                            </div>
                                            <div>
                                                <label for="shipping_phone">Phone</label>
                                                <InputText id="shipping_phone" v-model="orderForm.shipping_phone"
                                                    class="w-full"
                                                    :class="{ 'p-invalid': orderForm.errors.shipping_phone }" />
                                                <small v-if="orderForm.errors.shipping_phone" class="p-error">{{
                                                    orderForm.errors.shipping_phone }}</small>
                                            </div>
                                        </template>
                                    </div>
                                </template>
                            </Card>

                            <Card>
                                <template #title>Order Notes</template>
                                <template #content>
                                    <Textarea v-model="orderForm.notes" rows="4" class="w-full"
                                        placeholder="Admin notes for this order..."
                                        :class="{ 'p-invalid': orderForm.errors.notes }" />
                                    <small v-if="orderForm.errors.notes" class="p-error">{{ orderForm.errors.notes
                                        }}</small>
                                </template>
                            </Card>
                        </div>

                        <div class="md:col-span-1 space-y-6">
                            <OrderProductionCard :order-id="order.id" :items="order.items"
                                :production="production" :preview="productionPreview" />

                            <Card v-if="order.payment_method === 'stripe'">
                                <template #title>
                                    <div class="flex justify-between items-center">
                                        <span class="flex items-center gap-2"><i class="pi pi-credit-card"></i>Stripe
                                            Payment</span>
                                        <Tag :value="formatStatus(order.payment_status)"
                                            :severity="paymentStatusSeverity(order.payment_status)" />
                                    </div>
                                </template>
                                <template #content>
                                    <div class="space-y-2 text-sm">
                                        <div v-if="order.card_summary" class="flex justify-between">
                                            <span class="text-gray-500">Card</span>
                                            <span class="font-medium capitalize">{{ order.card_summary }}</span>
                                        </div>
                                        <div v-if="order.paid_at" class="flex justify-between">
                                            <span class="text-gray-500">Paid at</span>
                                            <span>{{ order.paid_at }}</span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-gray-500">Amount</span>
                                            <span class="font-medium">{{ formatCurrency(order.total_amount) }}</span>
                                        </div>
                                        <div v-if="Number(order.refunded_amount) > 0" class="flex justify-between">
                                            <span class="text-gray-500">Refunded</span>
                                            <span class="font-medium text-red-600">-{{
                                                formatCurrency(order.refunded_amount) }}</span>
                                        </div>
                                        <div v-if="order.stripe_payment_intent_id" class="pt-2">
                                            <span class="text-gray-500 block">Payment Intent</span>
                                            <span class="font-mono text-xs break-all">{{ order.stripe_payment_intent_id
                                                }}</span>
                                        </div>
                                        <div v-else-if="order.stripe_checkout_session_id" class="pt-2">
                                            <span class="text-gray-500 block">Checkout Session</span>
                                            <span class="font-mono text-xs break-all">{{
                                                order.stripe_checkout_session_id }}</span>
                                        </div>
                                        <div class="flex flex-wrap gap-3 pt-2">
                                            <a v-if="order.stripe_dashboard_url" :href="order.stripe_dashboard_url"
                                                target="_blank" rel="noopener"
                                                class="text-primary-500 hover:underline"><i
                                                    class="pi pi-external-link text-xs mr-1"></i>Stripe dashboard</a>
                                            <a v-if="order.payment_details?.receipt_url"
                                                :href="order.payment_details.receipt_url" target="_blank"
                                                rel="noopener" class="text-primary-500 hover:underline"><i
                                                    class="pi pi-receipt text-xs mr-1"></i>Receipt</a>
                                        </div>
                                    </div>
                                </template>
                                <template #footer v-if="Number(order.refundable_amount) > 0">
                                    <Button type="button" label="Refund" icon="pi pi-replay" severity="danger"
                                        outlined size="small" class="w-full" @click="openRefundDialog" />
                                </template>
                            </Card>

                            <Card>
                                <template #title>Order Items ({{ order.items.length }})</template>
                                <template #content>
                                    <div v-if="order.items && order.items.length > 0" class="space-y-4">
                                        <div v-for="item in order.items" :key="item.id">
                                            <Divider />
                                            <div class="flex justify-between items-center">
                                                <div class="flex-shrink-0 w-16 sm:w-20">
                                                    <FramedArtworkPreview
                                                        :artwork-image="item.artwork_data?.img_thumb || item.artwork_data?.img_medium || '/images/placeholder.png'"
                                                        :frame="item.frame" :size="item.size" :type="item.type" />
                                                </div>
                                                <div class="flex-1 min-w-0">
                                                    <p class="font-medium text-sm text-surface-900 truncate">
                                                        {{ item.artwork_data?.title || 'Untitled' }}
                                                    </p>
                                                    <p class="text-xs text-surface-500">
                                                        ID: {{ item.artwork_id || item.pictufy_id || item.id }}
                                                    </p>
                                                    <p class="text-xs text-surface-500">
                                                        {{ item.type }} | {{
                                                            item.print_type === 'oil' ? 'Oil Print' : 'Mono Print' }} | {{
                                                        item.frame }} | {{ item.size }}
                                                    </p>
                                                    <p class="text-sm font-semibold text-surface-700 mt-1">
                                                        {{ item.quantity }} x {{ formatCurrency(item.artwork_data?.price
                                                            ||
                                                            0)
                                                        }}
                                                    </p>
                                                </div>
                                                <!-- High-res files are for production: platform admins only -->
                                                <a v-if="$page.props.auth.isPlatformAdmin"
                                                    :href="route('dashboard.orders.download-artwork', { order: order.id, item: item.id })"
                                                    target="_blank" rel="noopener noreferrer" class="desktop-download">
                                                    <Button icon="pi pi-download" label="High Res" size="small"
                                                        severity="info" outlined />
                                                </a>
                                            </div>
                                            <!-- Mobile: show download button as its own block below the item on narrow screens -->
                                            <div v-if="$page.props.auth.isPlatformAdmin" class="mobile-download mt-2">
                                                <a :href="route('dashboard.orders.download-artwork', { order: order.id, item: item.id })"
                                                    target="_blank" rel="noopener noreferrer">
                                                    <Button icon="pi pi-download" label="High Res" size="small"
                                                        severity="info" outlined class="w-full sm:w-auto" />
                                                </a>
                                            </div>
                                        </div>

                                    </div>
                                    <p v-else>No items found for this order.</p>
                                </template>
                            </Card>
                        </div>
                    </div>

                    <div class="mt-8 flex justify-end space-x-3">
                        <Link :href="route('dashboard.orders.index')">
                            <Button label="Back to Orders" severity="secondary" outlined icon="pi pi-arrow-left" />
                        </Link>
                        <Button type="submit" label="Save All Changes" icon="pi pi-check"
                            :loading="orderForm.processing" />
                    </div>
                </form>

                <Dialog v-model:visible="refundDialogVisible" modal header="Refund via Stripe"
                    :style="{ width: '28rem' }">
                    <div class="space-y-4">
                        <p class="text-sm text-gray-600">
                            Refundable: <strong>{{ formatCurrency(order.refundable_amount) }}</strong>.
                            The customer will be emailed and the money returned to their {{ order.card_summary ||
                                'payment method' }}.
                        </p>
                        <div>
                            <label for="refund_amount" class="block font-medium mb-1">Amount (€)</label>
                            <InputNumber inputId="refund_amount" v-model="refundForm.amount" mode="currency"
                                currency="EUR" locale="el-GR" :min="0.01" :max="Number(order.refundable_amount)"
                                class="w-full" :invalid="!!refundForm.errors.amount" />
                            <small v-if="refundForm.errors.amount" class="p-error">{{ refundForm.errors.amount
                                }}</small>
                        </div>
                        <div>
                            <label for="refund_reason" class="block font-medium mb-1">Reason</label>
                            <Select inputId="refund_reason" v-model="refundForm.reason" :options="refundReasons"
                                optionLabel="label" optionValue="value" class="w-full" showClear
                                placeholder="(optional)" />
                        </div>
                    </div>
                    <template #footer>
                        <Button label="Cancel" severity="secondary" text @click="refundDialogVisible = false" />
                        <Button :label="`Refund ${formatCurrency(refundForm.amount || 0)}`" icon="pi pi-replay"
                            severity="danger" :loading="refundForm.processing" :disabled="!refundForm.amount"
                            @click="submitRefund" />
                    </template>
                </Dialog>
                <!-- <div v-if="$page.props.flash.success"
                    class="mt-4 p-4 bg-green-100 text-green-700 border border-green-300 rounded">
                    {{ $page.props.flash.success }}
                </div>
                <div v-if="$page.props.flash.error"
                    class="mt-4 p-4 bg-red-100 text-red-700 border border-red-300 rounded">
                    {{ $page.props.flash.error }}
                </div> -->
            </div>
        </Container>
    </AdminLayout>
</template>

<script setup>
import { defineProps, ref, reactive, computed, onMounted, watch } from 'vue';
import { Head as InertiaHead, useForm, Link, usePage } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import Container from '@/components/Container.vue';
import PageTitleSection from '@/components/PageTitleSection.vue';
import FramedArtworkPreview from '@/components/FramedArtworkPreview.vue';
import OrderProductionCard from '@/components/dashboard/OrderProductionCard.vue';
import Card from 'primevue/card';
import Button from 'primevue/button';
import InputText from 'primevue/inputtext';
import Textarea from 'primevue/textarea';
import Select from 'primevue/select';
import Checkbox from 'primevue/checkbox';
import { useToast } from 'primevue/usetoast';
import { useCountries } from '@/composables/useCountries';

const props = defineProps({
    order: Object,
    production: { type: Object, default: null }, // sent to production: its progress
    productionPreview: { type: Object, default: null }, // not sent yet: what sending would do
});

const page = usePage();

const toast = useToast();

const { countries } = useCountries();

const editModes = reactive({
    billing: false,
    shipping: false,
});

const formatDate = (dateString) => {
    return new Date(dateString).toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'short',
        year: 'numeric'
    });
};

const toggleEditMode = (section) => {
    editModes[section] = !editModes[section];
    if (!editModes[section]) { // If toggling OFF edit mode
        // Reset form fields for that section to original prop values
        // This discards any un-submitted changes in that section
        if (section === 'billing') {
            orderForm.billing_first_name = props.order.billing_first_name;
            orderForm.billing_last_name = props.order.billing_last_name;
            orderForm.billing_email = props.order.billing_email;
            orderForm.billing_address = props.order.billing_address;
            orderForm.billing_city = props.order.billing_city;
            orderForm.billing_state_or_county = props.order.billing_state_or_county;
            orderForm.billing_country = props.order.billing_country; // code
            orderForm.billing_postal_code = props.order.billing_postal_code;
            orderForm.billing_phone = props.order.billing_phone;
            orderForm.wants_invoice = props.order.wants_invoice;
            orderForm.invoice_company_name = props.order.invoice_company_name;
            orderForm.invoice_vat_number = props.order.invoice_vat_number;
            orderForm.invoice_tax_office = props.order.invoice_tax_office;
            orderForm.invoice_profession = props.order.invoice_profession;
            // Re-initialize the _object part
            orderForm.billing_country_object = countries.value.find(c => c.code === props.order.billing_country) || null;
        }
        if (section === 'shipping') {
            orderForm.shipping_is_different = props.order.shipping_is_different;
            orderForm.shipping_first_name = props.order.shipping_first_name;
            orderForm.shipping_last_name = props.order.shipping_last_name;
            orderForm.shipping_email = props.order.shipping_email;
            orderForm.shipping_address = props.order.shipping_address;
            orderForm.shipping_city = props.order.shipping_city;
            orderForm.shipping_state_or_county = props.order.shipping_state_or_county;
            orderForm.shipping_country = props.order.shipping_country; // code
            orderForm.shipping_postal_code = props.order.shipping_postal_code;
            orderForm.shipping_phone = props.order.shipping_phone;
            // Re-initialize the _object part
            orderForm.shipping_country_object = countries.value.find(c => c.code === props.order.shipping_country) || null;
        }
    }
};

const orderForm = useForm({
    _method: 'PUT',
    order_number: props.order.order_number, // For display, not usually editable
    status: props.order.status,
    payment_status: props.order.payment_status,
    notes: props.order.notes || '',
    transaction_id: props.order.transaction_id || '',

    billing_first_name: props.order.billing_first_name,
    billing_last_name: props.order.billing_last_name,
    billing_email: props.order.billing_email,
    billing_address: props.order.billing_address,
    billing_city: props.order.billing_city,
    billing_state_or_county: props.order.billing_state_or_county,
    billing_country: props.order.billing_country,       // Stores the CODE 'AT'
    billing_country_object: null,                     // Stores the { name: 'Austria', code: 'AT' }
    billing_postal_code: props.order.billing_postal_code,
    billing_phone: props.order.billing_phone,

    wants_invoice: props.order.wants_invoice,
    invoice_company_name: props.order.invoice_company_name,
    invoice_vat_number: props.order.invoice_vat_number,
    invoice_tax_office: props.order.invoice_tax_office,
    invoice_profession: props.order.invoice_profession,

    shipping_is_different: props.order.shipping_is_different,
    shipping_first_name: props.order.shipping_first_name,
    shipping_last_name: props.order.shipping_last_name,
    shipping_email: props.order.shipping_email,
    shipping_address: props.order.shipping_address,
    shipping_city: props.order.shipping_city,
    shipping_state_or_county: props.order.shipping_state_or_county,
    shipping_country: props.order.shipping_country,     // Stores the CODE 'AT'
    shipping_country_object: null,                   // Stores the { name: 'Austria', code: 'AT' }
    shipping_postal_code: props.order.shipping_postal_code,
    shipping_phone: props.order.shipping_phone,
});

const orderStatusOptions = ref([
    { label: 'Pending', value: 'pending' }, { label: 'Processing', value: 'processing' },
    { label: 'Shipped', value: 'shipped' }, { label: 'Delivered', value: 'delivered' },
    { label: 'Completed', value: 'completed' }, { label: 'Cancelled', value: 'cancelled' },
    { label: 'Refunded', value: 'refunded' },
]);
const paymentStatusOptions = ref([
    { label: 'Pending', value: 'pending' }, { label: 'Paid', value: 'paid' },
    { label: 'Failed', value: 'failed' }, { label: 'Expired', value: 'expired' },
    { label: 'Cancelled', value: 'cancelled' }, { label: 'Partially refunded', value: 'partially_refunded' },
    { label: 'Refunded', value: 'refunded' },
]);

const formatStatus = (status) => (status || '').replace(/_/g, ' ');

const paymentStatusSeverity = (status) => {
    switch (status) {
        case 'paid': return 'success';
        case 'pending': return 'warn';
        case 'failed':
        case 'expired':
        case 'cancelled': return 'danger';
        case 'partially_refunded':
        case 'refunded': return 'secondary';
        default: return 'info';
    }
};

// --- Stripe refunds ---
const refundDialogVisible = ref(false);
const refundReasons = [
    { label: 'Requested by customer', value: 'requested_by_customer' },
    { label: 'Duplicate', value: 'duplicate' },
    { label: 'Fraudulent', value: 'fraudulent' },
];
const refundForm = useForm({ amount: null, reason: 'requested_by_customer' });

const openRefundDialog = () => {
    refundForm.clearErrors();
    refundForm.amount = Number(props.order.refundable_amount);
    refundDialogVisible.value = true;
};

const submitRefund = () => {
    refundForm.post(route('dashboard.orders.refund', props.order.id), {
        preserveScroll: true,
        onSuccess: () => {
            refundDialogVisible.value = false;
        },
    });
};

// Keep the editable status fields in sync when the server changes them (refunds, webhooks),
// otherwise "Save All Changes" would overwrite them with stale values.
watch(
    () => [props.order.status, props.order.payment_status, props.order.transaction_id],
    ([status, paymentStatus, transactionId]) => {
        orderForm.status = status;
        orderForm.payment_status = paymentStatus;
        orderForm.transaction_id = transactionId || '';
        orderForm.defaults({ status, payment_status: paymentStatus, transaction_id: transactionId || '' });
    }
);

const getCountryName = (code) => {
    const country = countries.value.find(c => c.code === code);
    return country ? country.name : code;
};

const initializeCountryObjects = () => {
    // Initialize billing_country_object
    if (orderForm.billing_country) { // Use orderForm's current code
        orderForm.billing_country_object = countries.value.find(c => c.code === orderForm.billing_country) || null;
    } else {
        orderForm.billing_country_object = null;
    }

    // Initialize shipping_country_object
    if (orderForm.shipping_country) { // Use orderForm's current code
        orderForm.shipping_country_object = countries.value.find(c => c.code === orderForm.shipping_country) || null;
    } else {
        orderForm.shipping_country_object = null;
    }
};

onMounted(() => {
    initializeCountryObjects(); // This will run after orderForm is initialized with props.order values
});

const onBillingCountryChange = (event) => {
    if (event.value) {
        orderForm.billing_country = event.value.code;
        orderForm.billing_country_object = event.value; // This is already done by v-model on Select
    } else {
        orderForm.billing_country = null;
        orderForm.billing_country_object = null;
    }
    // If shipping is same as billing, update that too
    if (!orderForm.shipping_is_different) {
        orderForm.shipping_country = orderForm.billing_country;
        orderForm.shipping_country_object = orderForm.billing_country_object;
    }
};

const onShippingCountryChange = (event) => {
    if (event.value) {
        orderForm.shipping_country = event.value.code;
        orderForm.shipping_country_object = event.value; // Done by v-model
    } else {
        orderForm.shipping_country = null;
        orderForm.shipping_country_object = null;
    }
};


const formatCurrency = (value) => {
    if (typeof value !== 'number' && value !== null && value !== undefined) value = parseFloat(value);
    if (isNaN(value)) return 'N/A';
    return new Intl.NumberFormat('en-US', { style: 'currency', currency: 'EUR' }).format(value); // Adjust currency
};

const updateOrderDetails = () => {
    // The orderForm already contains all fields.
    // The controller's validation will determine what's actually updatable.
    console.log("Updating order details:", orderForm.data());

    orderForm.put(route('dashboard.orders.update', props.order.id), {
        preserveScroll: true,
        onSuccess: () => {
            Object.keys(editModes).forEach(key => editModes[key] = false); // Close all edit modes on success
            // Flash message is handled by controller's redirect
            // Re-initialize country objects in case data was re-fetched and props updated
            // though Inertia's prop update should trigger watchers if setup correctly,
            // but explicit re-init after form success might be safer if not using watchers for this.
            // However, since the controller redirects, the page reloads with fresh props.
        },
        onError: (errors) => {
            console.error("Order update failed:", errors);
            toast.add({
                severity: 'error',
                summary: 'Error',
                detail: 'Fill in all required fields.',
                life: 5000
            });
            // Errors will be displayed by the <small> tags
        }
    });
};

// Watch for changes in shipping_is_different to copy/clear shipping details
watch(() => orderForm.shipping_is_different, (isDifferent, oldIsDifferent) => {
    if (!isDifferent) {
        // Copy billing to shipping
        orderForm.shipping_first_name = orderForm.billing_first_name;
        orderForm.shipping_last_name = orderForm.billing_last_name;
        orderForm.shipping_email = orderForm.billing_email;
        orderForm.shipping_address = orderForm.billing_address;
        orderForm.shipping_city = orderForm.billing_city;
        orderForm.shipping_state_or_county = orderForm.billing_state_or_county;
        orderForm.shipping_country = orderForm.billing_country;
        orderForm.shipping_country_object = orderForm.billing_country_object; // Copy the object
        orderForm.shipping_postal_code = orderForm.billing_postal_code;
        orderForm.shipping_phone = orderForm.billing_phone;
    } else if (isDifferent && !oldIsDifferent && editModes.shipping) { // Only clear if actively switched to "different" in edit mode
        // Optionally clear shipping fields, or pre-fill from original props if needed
        orderForm.shipping_first_name = props.order.shipping_first_name || ''; // Reset to original or empty
        orderForm.shipping_last_name = props.order.shipping_last_name || '';
        orderForm.shipping_email = props.order.shipping_email || '';
        orderForm.shipping_address = props.order.shipping_address || '';
        orderForm.shipping_city = props.order.shipping_city || '';
        orderForm.shipping_state_or_county = props.order.shipping_state_or_county || '';
        orderForm.shipping_country = props.order.shipping_country || null;
        orderForm.shipping_country_object = countries.value.find(c => c.code === (props.order.shipping_country || '')) || null;
        orderForm.shipping_postal_code = props.order.shipping_postal_code || '';
        orderForm.shipping_phone = props.order.shipping_phone || '';
    }
});

// If an admin changes a billing field, and shipping_is_different is false,
// ensure the corresponding shipping field also updates.
Object.keys(orderForm.data()).forEach(key => {
    if (key.startsWith('billing_')) {
        watch(() => orderForm[key], (newValue) => {
            if (!orderForm.shipping_is_different) {
                const correspondingShippingKey = key.replace('billing_', 'shipping_');
                if (orderForm.hasOwnProperty(correspondingShippingKey)) {
                    orderForm[correspondingShippingKey] = newValue;
                    // Special handling for country object
                    if (key === 'billing_country') {
                        orderForm.shipping_country_object = countries.value.find(c => c.code === newValue) || null;
                    }
                }
            }
        });
    }
});

// If billing details change AND shipping is not different, update shipping
watch(() => ({ ...orderForm.billingInfo }), (newBilling) => { // Watch a copy of the object
    if (!orderForm.shipping_is_different) {
        orderForm.shipping_first_name = newBilling.first_name; // Adjust keys if billingInfo is nested
        orderForm.shipping_last_name = newBilling.last_name;
        // ... and so on for all shipping fields derived from billing
        orderForm.shipping_country = newBilling.country;
        orderForm.shipping_country_object = countries.value.find(c => c.code === newBilling.country) || null;

    }
}, { deep: true });


</script>

<style scoped>
/* Add any specific styles if needed */
/* label {
    @apply block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1;
}

.p-card .p-card-title {
    /* Ensure title has good spacing if edit icon is added 
    @apply flex justify-between items-center;
} */
/* Responsive visibility for download button: hide mobile block on wide screens and show under 1200px */
.desktop-download {
    display: inline-block;
}

.mobile-download {
    display: none;
}

@media (max-width: 1200px) {
    .desktop-download {
        display: none !important;
    }

    .mobile-download {
        display: block !important;
    }
}
</style>