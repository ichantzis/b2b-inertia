<template>
    <InertiaHead title="Wholesale prices" />
    <Container>
        <PageTitleSection title="Wholesale Prices" />

        <Card class="overflow-hidden">
            <template #title>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-2">
                        <i class="pi pi-building text-xl"></i>
                        <span>What retail shops pay you</span>
                    </div>
                    <Button label="Start from your retail price list" icon="pi pi-copy" size="small" outlined
                        severity="secondary" @click="confirmCopyRetail" />
                </div>
            </template>
            <template #subtitle>
                Each item of an order a shop sends to production is priced from this list, when it is sent.
                Items missing from the list are left unpriced until you add them and recalculate the order.
                Shops see this list on their Pricing page.
            </template>
            <template #content>
                <div class="overflow-x-auto">
                    <Tabs value="canvas_framed">
                        <TabList>
                            <Tab value="canvas_framed">Canvas (Framed)</Tab>
                            <Tab value="canvas_noframe">Canvas (No Frame)</Tab>
                            <Tab value="poster_framed">Poster (Framed)</Tab>
                        </TabList>
                        <TabPanels>
                            <TabPanel value="canvas_framed">
                                <PricingListEditor v-model="form.wholesale_config.canvas_framed"
                                    :is-saving="form.processing" :show-oil-price="true" @save="submit" />
                            </TabPanel>
                            <TabPanel value="canvas_noframe">
                                <PricingListEditor v-model="form.wholesale_config.canvas_noframe"
                                    :is-saving="form.processing" :show-oil-price="true" @save="submit" />
                            </TabPanel>
                            <TabPanel value="poster_framed">
                                <PricingListEditor v-model="form.wholesale_config.poster_framed"
                                    :is-saving="form.processing" :show-oil-price="false" @save="submit" />
                            </TabPanel>
                        </TabPanels>
                    </Tabs>
                </div>
            </template>
            <template #footer>
                <div class="flex justify-end">
                    <Button label="Save Prices" icon="pi pi-save" severity="success" size="small"
                        :loading="form.processing" @click="submit" />
                </div>
            </template>
        </Card>
    </Container>

    <ConfirmDialog group="wholesale" />
</template>

<script setup>
import { useForm } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import { useToast } from 'primevue/usetoast';
import AdminLayout from '@/layouts/AdminLayout.vue';
import PricingListEditor from '@/components/dashboard/PricingListEditor.vue';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    wholesaleConfig: Object,
    retailConfig: Object, // the platform's own retail list, to start from
});

const toast = useToast();
const confirm = useConfirm();

const clone = (config) => JSON.parse(JSON.stringify(config || {}));

const form = useForm({
    wholesale_config: clone(props.wholesaleConfig),
});

const submit = (message) => {
    const detail = typeof message === 'string' ? message : 'Wholesale prices saved.';

    form.post(route('dashboard.settings.wholesale.update'), {
        preserveScroll: true,
        onSuccess: (page) => {
            form.wholesale_config = clone(page.props.wholesaleConfig);
            form.defaults({ wholesale_config: clone(page.props.wholesaleConfig) });
            toast.add({ severity: 'success', summary: 'Updated', detail, life: 3000 });
        },
        onError: () => {
            toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to save prices.', life: 3000 });
        },
    });
};

const confirmCopyRetail = () => {
    confirm.require({
        group: 'wholesale',
        header: 'Start from your retail prices',
        message: 'Replace every wholesale list with a copy of your retail price lists? Lower the prices, then save. Nothing is saved until you press Save.',
        icon: 'pi pi-copy',
        rejectProps: { label: 'Cancel', severity: 'secondary', text: true },
        acceptProps: { label: 'Copy' },
        accept: () => {
            form.wholesale_config = clone(props.retailConfig);
        },
    });
};
</script>
