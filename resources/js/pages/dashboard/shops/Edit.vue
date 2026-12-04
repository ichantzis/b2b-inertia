<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { roleLabel, roleSeverity } from '@/composables/useRoles';

const props = defineProps({
    managedShop: Object,
    domains: Array,
    admins: Array,
    mailFrom: Object,
});

const confirm = useConfirm();

// --- Details ---
const detailsForm = useForm({
    name: props.managedShop.name,
    is_active: props.managedShop.is_active,
    mail_from_address: props.managedShop.mail_from_address,
    mail_from_name: props.managedShop.mail_from_name,
});

const saveDetails = () => detailsForm.put(route('dashboard.shops.update', props.managedShop.id), { preserveScroll: true });

// --- Domains ---
const domainForm = useForm({ domain: '' });

const addDomain = () => domainForm.post(route('dashboard.shops.domains.store', props.managedShop.id), {
    preserveScroll: true,
    onSuccess: () => domainForm.reset(),
});

const makePrimary = (domain) => router.patch(
    route('dashboard.shops.domains.primary', [props.managedShop.id, domain.id]),
    {},
    { preserveScroll: true },
);

const removeDomain = (domain) => {
    confirm.require({
        group: 'shop-domains',
        header: 'Remove domain',
        message: `Stop serving this shop on ${domain.domain}? Visitors of that domain will get "not found".`,
        icon: 'pi pi-exclamation-triangle',
        rejectProps: { label: 'Keep it', severity: 'secondary', text: true },
        acceptProps: { label: 'Remove', severity: 'danger' },
        accept: () => router.delete(route('dashboard.shops.domains.destroy', [props.managedShop.id, domain.id]), { preserveScroll: true }),
    });
};

// --- Admins ---
const adminForm = useForm({ name: '', email: '' });

const inviteAdmin = () => adminForm.post(route('dashboard.shops.admins.store', props.managedShop.id), {
    preserveScroll: true,
    onSuccess: () => adminForm.reset(),
});

const resend = (admin) => router.post(
    route('dashboard.shops.admins.invite', [props.managedShop.id, admin.id]),
    {},
    { preserveScroll: true },
);
</script>

<template>
    <AdminLayout>
        <InertiaHead :title="`Admin - ${managedShop.name}`" />
        <ConfirmDialog group="shop-domains" />
        <Container>
            <div class="flex flex-col md:flex-row md:justify-between md:items-center gap-4 mb-6">
                <div>
                    <Link :href="route('dashboard.shops.index')" class="text-sm text-surface-500 hover:underline">
                        <i class="pi pi-arrow-left text-xs mr-1"></i>Shops
                    </Link>
                    <h1 class="text-2xl font-semibold mt-1 flex flex-wrap items-center gap-3">
                        {{ managedShop.name }}
                        <Tag v-if="managedShop.is_platform" value="Platform" severity="contrast" />
                        <Tag :value="managedShop.is_active ? 'Active' : 'Offline'" :severity="managedShop.is_active ? 'success' : 'danger'" />
                    </h1>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a :href="managedShop.url" target="_blank" rel="noopener noreferrer">
                        <Button label="Open shop" icon="pi pi-external-link" outlined />
                    </a>
                    <a :href="`${managedShop.url}/dashboard`" target="_blank" rel="noopener noreferrer">
                        <Button label="Open its dashboard" icon="pi pi-th-large" outlined />
                    </a>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <div class="lg:col-span-2 space-y-6">
                    <!-- Domains -->
                    <Card>
                        <template #title>Domains</template>
                        <template #content>
                            <div class="divide-y divide-surface-100 mb-4">
                                <div v-for="domain in domains" :key="domain.id" class="flex flex-wrap items-center justify-between gap-3 py-3">
                                    <div class="flex items-center gap-2">
                                        <span class="font-mono">{{ domain.domain }}</span>
                                        <Tag v-if="domain.is_primary" value="Primary" severity="info" />
                                    </div>
                                    <div v-if="!domain.is_primary" class="flex gap-2">
                                        <Button label="Make primary" size="small" text @click="makePrimary(domain)" />
                                        <Button icon="pi pi-trash" size="small" severity="danger" text aria-label="Remove"
                                            @click="removeDomain(domain)" />
                                    </div>
                                </div>
                                <p v-if="!domains.length" class="py-3 text-sm text-orange-600">This shop has no domain: it cannot be reached.</p>
                            </div>

                            <form class="flex flex-col sm:flex-row gap-2 sm:items-start" @submit.prevent="addDomain">
                                <div class="flex-1">
                                    <InputText v-model="domainForm.domain" placeholder="another-domain.gr" class="w-full"
                                        aria-label="New domain" :invalid="!!domainForm.errors.domain" />
                                    <Message v-if="domainForm.errors.domain" severity="error" size="small" variant="simple">{{ domainForm.errors.domain }}</Message>
                                </div>
                                <Button type="submit" label="Add domain" icon="pi pi-plus" outlined :loading="domainForm.processing" />
                            </form>

                            <Message severity="secondary" :closable="false" class="mt-4">
                                <p class="font-medium mb-1">Each domain must also be set up in hPanel:</p>
                                <ol class="list-decimal pl-5 space-y-1 text-sm">
                                    <li>Websites → this site → Domains: add it as a <strong>parked</strong> (alias) domain.</li>
                                    <li>Point the domain's DNS to Hostinger (nameservers or A record), if it is registered elsewhere.</li>
                                    <li>Security → SSL: install the free certificate for the domain and its www. version.</li>
                                </ol>
                                <p class="text-sm mt-1">The shop answers on the domain once DNS has spread, usually within a few hours. Links in emails use the primary domain.</p>
                            </Message>
                        </template>
                    </Card>

                    <!-- Admins -->
                    <Card>
                        <template #title>Admins</template>
                        <template #subtitle>They sign in on the shop's own domain and manage its orders, prices, branding and pages.</template>
                        <template #content>
                            <DataTable :value="admins" data-key="id" class="mb-4">
                                <Column field="name" header="Name" />
                                <Column field="email" header="Email" />
                                <Column header="Role">
                                    <template #body="{ data }">
                                        <Tag :value="roleLabel(data.role)" :severity="roleSeverity(data.role)" />
                                    </template>
                                </Column>
                                <Column field="created_at" header="Since" />
                                <Column header="">
                                    <template #body="{ data }">
                                        <Button label="Resend invitation" icon="pi pi-envelope" size="small" text @click="resend(data)" />
                                    </template>
                                </Column>
                                <template #empty>
                                    <span class="text-orange-600">No admin yet: invite one below.</span>
                                </template>
                            </DataTable>

                            <form class="grid grid-cols-1 md:grid-cols-[1fr_1fr_auto] gap-2 items-start" @submit.prevent="inviteAdmin">
                                <div>
                                    <InputText v-model="adminForm.name" placeholder="Name" class="w-full" aria-label="Name"
                                        :invalid="!!adminForm.errors.name" />
                                    <Message v-if="adminForm.errors.name" severity="error" size="small" variant="simple">{{ adminForm.errors.name }}</Message>
                                </div>
                                <div>
                                    <InputText v-model="adminForm.email" type="email" placeholder="Email" class="w-full" aria-label="Email"
                                        :invalid="!!adminForm.errors.email" />
                                    <Message v-if="adminForm.errors.email" severity="error" size="small" variant="simple">{{ adminForm.errors.email }}</Message>
                                </div>
                                <Button type="submit" label="Invite admin" icon="pi pi-user-plus" outlined :loading="adminForm.processing" />
                            </form>
                            <small class="block text-surface-500 mt-2">
                                An existing customer of this shop becomes an admin. To set up the shop yourself, invite your own email:
                                you get a separate account on this shop.
                            </small>
                        </template>
                    </Card>
                </div>

                <div class="space-y-6">
                    <!-- Details -->
                    <Card>
                        <template #title>Details</template>
                        <template #content>
                            <form class="space-y-4" @submit.prevent="saveDetails">
                                <div>
                                    <label for="name" class="block text-sm font-medium mb-1">Shop name</label>
                                    <InputText id="name" v-model="detailsForm.name" class="w-full" :invalid="!!detailsForm.errors.name" />
                                    <Message v-if="detailsForm.errors.name" severity="error" size="small" variant="simple">{{ detailsForm.errors.name }}</Message>
                                </div>
                                <div class="flex items-center gap-3">
                                    <ToggleSwitch v-model="detailsForm.is_active" input-id="is_active" :disabled="managedShop.is_platform" />
                                    <label for="is_active" class="text-sm">Online</label>
                                </div>
                                <small v-if="!managedShop.is_platform" class="block text-surface-500 -mt-2">
                                    Offline: its domains answer "not found". Orders, customers and settings are kept.
                                </small>
                                <div>
                                    <label for="mail_from_name" class="block text-sm font-medium mb-1">Email sender name</label>
                                    <InputText id="mail_from_name" v-model="detailsForm.mail_from_name" class="w-full"
                                        :placeholder="mailFrom.name || managedShop.name" :invalid="!!detailsForm.errors.mail_from_name" />
                                    <Message v-if="detailsForm.errors.mail_from_name" severity="error" size="small" variant="simple">{{ detailsForm.errors.mail_from_name }}</Message>
                                </div>
                                <div>
                                    <label for="mail_from_address" class="block text-sm font-medium mb-1">Email sender address</label>
                                    <InputText id="mail_from_address" v-model="detailsForm.mail_from_address" type="email" class="w-full"
                                        :placeholder="mailFrom.address" :invalid="!!detailsForm.errors.mail_from_address" />
                                    <small class="text-surface-500">
                                        Empty: the platform's address. An address on the shop's domain needs that domain's email
                                        (SPF/DKIM) set up in hPanel, or the emails may land in spam.
                                    </small>
                                    <Message v-if="detailsForm.errors.mail_from_address" severity="error" size="small" variant="simple">{{ detailsForm.errors.mail_from_address }}</Message>
                                </div>
                                <Button type="submit" label="Save" icon="pi pi-check" :loading="detailsForm.processing" />
                            </form>
                        </template>
                    </Card>

                    <!-- Numbers -->
                    <Card>
                        <template #title>Activity</template>
                        <template #content>
                            <dl class="text-sm grid grid-cols-2 gap-y-2">
                                <dt class="text-surface-500">Created</dt>
                                <dd>{{ managedShop.created_at }}</dd>
                                <dt class="text-surface-500">Customers</dt>
                                <dd>{{ managedShop.customers_count }}</dd>
                                <dt class="text-surface-500">Orders</dt>
                                <dd>{{ managedShop.orders_count }}</dd>
                                <dt class="text-surface-500">Sent to production</dt>
                                <dd>{{ managedShop.production_count }} <span v-if="managedShop.open_production_count" class="text-surface-500">({{ managedShop.open_production_count }} open)</span></dd>
                            </dl>
                            <Link v-if="managedShop.production_count" :href="route('dashboard.production.index', { shop_id: managedShop.id, status: 'all' })"
                                class="inline-block mt-3 text-sm text-primary-600 hover:underline">
                                Its production orders <i class="pi pi-arrow-right text-xs"></i>
                            </Link>
                        </template>
                    </Card>
                </div>
            </div>
        </Container>
    </AdminLayout>
</template>
