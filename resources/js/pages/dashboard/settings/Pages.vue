<template>
    <InertiaHead title="Pages" />
    <Container>
        <PageTitleSection title="Pages" />

        <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
            <Card class="xl:col-span-2 border border-gray-200 shadow-sm">
                <template #content>
                    <Tabs v-model:value="activeKey" scrollable>
                        <TabList>
                            <Tab v-for="p in pages" :key="p.key" :value="p.key">
                                {{ p.title }}
                                <i v-if="forms[p.key].isDirty" class="pi pi-circle-fill text-[6px] align-middle ml-1 text-orange-500"
                                    title="Unsaved changes"></i>
                            </Tab>
                        </TabList>
                        <TabPanels>
                            <TabPanel v-for="p in pages" :key="p.key" :value="p.key">
                                <form class="flex flex-col gap-3" @submit.prevent="save(p)">
                                    <Message :severity="p.text ? 'success' : 'secondary'" :closable="false">
                                        <template v-if="p.text">Visitors see the text below.</template>
                                        <template v-else-if="p.fallback === 'original'">
                                            No text of your own yet: visitors see the original page.
                                        </template>
                                        <template v-else-if="p.fallback === 'template'">
                                            No text of your own yet: visitors see the standard template
                                            (“Insert template” to edit it).
                                        </template>
                                        <template v-else>
                                            No text yet: this page and its link in the header are hidden.
                                        </template>
                                    </Message>

                                    <Textarea v-model="forms[p.key].text" rows="22" class="w-full font-mono text-sm"
                                        :invalid="!!forms[p.key].errors.text"
                                        :placeholder="`Markdown text of the ${p.title} page. The title is added automatically.`" />
                                    <div class="flex justify-between text-xs">
                                        <small v-if="forms[p.key].errors.text" class="text-red-600">{{ forms[p.key].errors.text }}</small>
                                        <span v-else></span>
                                        <span :class="forms[p.key].text.length > maxLength ? 'text-red-600' : 'text-gray-400'">
                                            {{ forms[p.key].text.length.toLocaleString() }} / {{ maxLength.toLocaleString() }}
                                        </span>
                                    </div>

                                    <div class="flex flex-wrap items-center gap-2">
                                        <Button type="submit" label="Save" icon="pi pi-check"
                                            :loading="forms[p.key].processing" :disabled="!forms[p.key].isDirty" />
                                        <Button v-if="p.template" type="button" label="Insert template" icon="pi pi-file-import"
                                            severity="secondary" outlined @click="insertTemplate(p)" />
                                        <Button type="button" label="Clear" icon="pi pi-eraser" severity="secondary" text
                                            :disabled="!forms[p.key].text" @click="forms[p.key].text = ''" />
                                        <a :href="p.url" target="_blank" rel="noopener" class="ml-auto text-sm underline text-gray-600">
                                            View page <i class="pi pi-external-link text-xs"></i>
                                        </a>
                                    </div>
                                    <small class="text-gray-500">
                                        Saving an empty text brings back the default described above.
                                    </small>
                                </form>
                            </TabPanel>
                        </TabPanels>
                    </Tabs>
                </template>
            </Card>

            <div class="flex flex-col gap-6">
                <Card class="border border-gray-200 shadow-sm">
                    <template #title><span class="font-bold text-gray-800 text-base">Placeholders</span></template>
                    <template #content>
                        <p class="text-sm text-gray-600 mb-3">
                            Replaced with your details when the page is shown. Edit them in
                            <Link :href="route('dashboard.settings.branding')" class="underline">Branding</Link>.
                        </p>
                        <ul class="text-sm flex flex-col gap-2">
                            <li v-for="(value, placeholder) in placeholders" :key="placeholder" class="flex flex-col">
                                <code class="text-xs font-mono text-gray-800">{{ placeholder }}</code>
                                <span v-if="value" class="text-gray-600 break-words">{{ value }}</span>
                                <span v-else class="text-red-600">Not set: shown as {{ placeholder }}</span>
                            </li>
                        </ul>
                    </template>
                </Card>

                <Card class="border border-gray-200 shadow-sm">
                    <template #title><span class="font-bold text-gray-800 text-base">Formatting (Markdown)</span></template>
                    <template #content>
                        <ul class="text-sm text-gray-700 flex flex-col gap-1.5 font-mono">
                            <li>## Section heading</li>
                            <li>**bold** &nbsp; *italic*</li>
                            <li>- list item</li>
                            <li>[link text](https://example.com)</li>
                            <li class="font-sans text-gray-500">An empty line starts a new paragraph. HTML is not allowed.</li>
                        </ul>
                    </template>
                </Card>

                <Message severity="warn" :closable="false">
                    The templates are a starting point. Have your Terms of Service and Privacy Policy reviewed by your
                    legal advisor.
                </Message>
            </div>
        </div>
    </Container>

    <ConfirmDialog group="pageTemplate" />
</template>

<script setup>
import { ref } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import AdminLayout from '@/layouts/AdminLayout.vue';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    pages: { type: Array, required: true },
    placeholders: { type: Object, required: true },
    maxLength: { type: Number, required: true },
});

const confirm = useConfirm();

const activeKey = ref(props.pages[0]?.key);

const forms = Object.fromEntries(props.pages.map((p) => [p.key, useForm({ text: p.text ?? '' })]));

const insertTemplate = (p) => {
    const insert = () => { forms[p.key].text = p.template; };

    if (!forms[p.key].text.trim()) {
        insert();
        return;
    }

    confirm.require({
        group: 'pageTemplate',
        message: `Replace the current ${p.title} text with the template?`,
        header: 'Insert template',
        icon: 'pi pi-exclamation-triangle',
        acceptLabel: 'Replace',
        rejectLabel: 'Cancel',
        accept: insert,
    });
};

const save = (p) => {
    forms[p.key].post(route('dashboard.settings.pages.update', p.key), {
        preserveScroll: true,
    });
};
</script>
