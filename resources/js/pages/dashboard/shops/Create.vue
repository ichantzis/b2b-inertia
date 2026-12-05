<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';

const form = useForm({
    name: '',
    domain: '',
    admin_name: '',
    admin_email: '',
    allow_public_registration: true,
    require_login_for_prices: false,
});

const submit = () => form.post(route('dashboard.shops.store'));
</script>

<template>
    <AdminLayout>
        <InertiaHead title="Admin - New shop" />
        <Container>
            <div class="mb-6">
                <Link :href="route('dashboard.shops.index')" class="text-sm text-surface-500 hover:underline">
                    <i class="pi pi-arrow-left text-xs mr-1"></i>Shops
                </Link>
                <h1 class="text-2xl font-semibold mt-1">New shop</h1>
            </div>

            <form class="grid grid-cols-1 lg:grid-cols-3 gap-6" @submit.prevent="submit">
                <div class="lg:col-span-2 space-y-6">
                    <Card>
                        <template #title>Shop</template>
                        <template #content>
                            <div class="space-y-4">
                                <div>
                                    <label for="name" class="block text-sm font-medium mb-1">Shop name</label>
                                    <InputText id="name" v-model="form.name" class="w-full" :invalid="!!form.errors.name" autofocus />
                                    <small class="text-surface-500">Shown in the header, the browser tab and the emails. The shop can change it later.</small>
                                    <Message v-if="form.errors.name" severity="error" size="small" variant="simple">{{ form.errors.name }}</Message>
                                </div>
                                <div>
                                    <label for="domain" class="block text-sm font-medium mb-1">Domain</label>
                                    <InputText id="domain" v-model="form.domain" class="w-full" placeholder="myshop.gr" :invalid="!!form.errors.domain" />
                                    <small class="text-surface-500">Without "www." or "https://". The www. version works too.</small>
                                    <Message v-if="form.errors.domain" severity="error" size="small" variant="simple">{{ form.errors.domain }}</Message>
                                </div>
                                <div class="flex items-center gap-2">
                                    <Checkbox v-model="form.allow_public_registration" input-id="allow_public_registration" binary />
                                    <label for="allow_public_registration" class="text-sm">Customers can create an account (needed to check out)</label>
                                </div>
                                <div class="flex items-center gap-2">
                                    <Checkbox v-model="form.require_login_for_prices" input-id="require_login_for_prices" binary />
                                    <label for="require_login_for_prices" class="text-sm">Show prices only to signed-in customers</label>
                                </div>
                            </div>
                        </template>
                    </Card>

                    <Card>
                        <template #title>First admin</template>
                        <template #subtitle>The shop owner. They get an email with a link to set their password on the shop's domain.</template>
                        <template #content>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label for="admin_name" class="block text-sm font-medium mb-1">Name</label>
                                    <InputText id="admin_name" v-model="form.admin_name" class="w-full" :invalid="!!form.errors.admin_name" />
                                    <Message v-if="form.errors.admin_name" severity="error" size="small" variant="simple">{{ form.errors.admin_name }}</Message>
                                </div>
                                <div>
                                    <label for="admin_email" class="block text-sm font-medium mb-1">Email</label>
                                    <InputText id="admin_email" v-model="form.admin_email" type="email" class="w-full" :invalid="!!form.errors.admin_email" />
                                    <Message v-if="form.errors.admin_email" severity="error" size="small" variant="simple">{{ form.errors.admin_email }}</Message>
                                </div>
                            </div>
                        </template>
                    </Card>

                    <div class="flex justify-end gap-2">
                        <Link :href="route('dashboard.shops.index')">
                            <Button label="Cancel" severity="secondary" text type="button" />
                        </Link>
                        <Button type="submit" label="Create shop" icon="pi pi-check" :loading="form.processing" />
                    </div>
                </div>

                <div>
                    <Card>
                        <template #title>What the shop starts with</template>
                        <template #content>
                            <ul class="text-sm space-y-2 list-disc pl-5">
                                <li>The whole catalog, shared with every shop.</li>
                                <li>A copy of your retail price list. The shop changes its prices in Settings &gt; Pricing.</li>
                                <li>A copy of your homepage (hero, featured tiles, editor's pick and trust icons), which they change in Settings &gt; Homepage Design.</li>
                                <li>Not your client logos: that section stays hidden until they add their own.</li>
                                <li>No logo, colours or contact details: the shop name is shown until they add them in Settings &gt; Branding.</li>
                                <li>Template About and policy pages, filled with the legal details they enter in Branding.</li>
                                <li>Bank transfer as the payment method; Stripe once they add their keys.</li>
                            </ul>
                            <Message severity="info" :closable="false" class="mt-4">
                                The shop answers only after its domain is added in hPanel (next page).
                            </Message>
                        </template>
                    </Card>
                </div>
            </form>
        </Container>
    </AdminLayout>
</template>
