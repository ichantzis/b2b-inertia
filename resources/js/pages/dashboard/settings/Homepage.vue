<template>
    <InertiaHead title="Settings" />
    <Container>
        <PageTitleSection title="Homepage Settings" />

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <!-- Hero Banner Settings Card -->
            <Card class="lg:col-span-2 overflow-hidden border border-gray-200 shadow-sm">
                <template #title>
                    <div class="flex items-center gap-2 pb-2 border-b border-gray-100">
                        <i class="pi pi-image text-xl text-primary"></i>
                        <span class="font-bold text-gray-800">Hero Banner Configuration</span>
                    </div>
                </template>
                <template #content>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mt-4">

                        <!-- Αριστερή Στήλη: Κείμενα -->
                        <div class="flex flex-col gap-4">
                            <div class="field">
                                <label for="hero_title" class="block font-medium mb-1 text-sm text-gray-700">Hero
                                    Title</label>
                                <InputText id="hero_title" v-model="heroForm.hero_title"
                                    class="w-full p-inputtext-sm" />
                            </div>
                            <div class="field">
                                <label for="hero_subtitle" class="block font-medium mb-1 text-sm text-gray-700">Hero
                                    Subtitle</label>
                                <InputText id="hero_subtitle" v-model="heroForm.hero_subtitle"
                                    class="w-full p-inputtext-sm" />
                            </div>

                            <div class="grid grid-cols-2 gap-4 bg-gray-50 p-3 rounded border border-gray-100">
                                <div class="field">
                                    <label for="hero_button1_text"
                                        class="block font-medium mb-1 text-xs text-gray-600">Button 1 Text</label>
                                    <InputText id="hero_button1_text" v-model="heroForm.hero_button1_text"
                                        class="w-full p-inputtext-sm" />
                                </div>
                                <div class="field">
                                    <label for="hero_button1_link"
                                        class="block font-medium mb-1 text-xs text-gray-600">Button 1 Link</label>
                                    <InputText id="hero_button1_link" v-model="heroForm.hero_button1_link"
                                        class="w-full p-inputtext-sm" />
                                </div>
                                <div class="field">
                                    <label for="hero_button2_text"
                                        class="block font-medium mb-1 text-xs text-gray-600">Button 2 Text</label>
                                    <InputText id="hero_button2_text" v-model="heroForm.hero_button2_text"
                                        class="w-full p-inputtext-sm" />
                                </div>
                                <div class="field">
                                    <label for="hero_button2_link"
                                        class="block font-medium mb-1 text-xs text-gray-600">Button 2 Link</label>
                                    <InputText id="hero_button2_link" v-model="heroForm.hero_button2_link"
                                        class="w-full p-inputtext-sm" />
                                </div>
                            </div>
                        </div>

                        <!-- Δεξιά Στήλη: Διαχείριση Εικόνας & Thumbnail -->
                        <div class="flex flex-col gap-4">
                            <div class="field">
                                <label for="hero_image" class="block font-medium mb-1 text-sm text-gray-700">Update
                                    Background Image</label>
                                <input type="file" id="hero_image" @input="heroForm.hero_image = $event.target.files[0]"
                                    class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded file:border-0 file:text-sm file:font-semibold file:bg-gray-100 file:text-gray-700 hover:file:bg-gray-200 border border-gray-300 rounded cursor-pointer"
                                    accept="image/*" />
                                <small class="text-gray-500 mt-1 block">Leave empty to keep current image.
                                    Recommended size: 1920x1080px.</small>
                            </div>

                            <!-- Προβολή τρέχουσας εικόνας (Thumbnail) -->
                            <div v-if="props.settings.hero_image"
                                class="p-3 bg-gray-50 rounded border border-gray-200 flex flex-col gap-2">
                                <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Current
                                    Image Preview</span>
                                <div
                                    class="w-full h-40 overflow-hidden rounded border border-gray-300 shadow-inner bg-white flex items-center justify-center">
                                    <img :src="props.settings.hero_image" alt="Current Hero Banner"
                                        class="w-full h-full object-contain" />
                                </div>
                            </div>

                            <!-- ΠΡΟΣΘΗΚΗ: Mobile Image -->
                            <div class="field mt-4 border-t border-gray-100 pt-4">
                                <label for="hero_mobile_image" class="block font-medium mb-1 text-sm text-gray-700">Update Mobile Background Image</label>
                                <input type="file" id="hero_mobile_image" @input="heroForm.hero_mobile_image = $event.target.files[0]"
                                    class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded file:border-0 file:text-sm file:font-semibold file:bg-gray-100 file:text-gray-700 hover:file:bg-gray-200 border border-gray-300 rounded cursor-pointer"
                                    accept="image/*" />
                                <small class="text-gray-500 mt-1 block">Leave empty to use desktop image on mobile. Recommended size: 1080x1350px.</small>
                            </div>

                            <!-- Προβολή τρέχουσας Mobile εικόνας (Thumbnail) -->
                            <div v-if="props.settings.hero_mobile_image"
                                class="p-3 bg-gray-50 rounded border border-gray-200 flex flex-col gap-2">
                                <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Mobile Image Preview</span>
                                <div class="w-full h-40 overflow-hidden rounded border border-gray-300 shadow-inner bg-white flex items-center justify-center">
                                    <img :src="props.settings.hero_mobile_image" alt="Current Mobile Banner"
                                        class="w-full h-full object-contain" />
                                </div>
                            </div>
                        </div>
                    </div>
                </template>
                <template #footer>
                    <div class="flex justify-end pt-4 border-t border-gray-100">
                        <Button label="Save Hero Settings" icon="pi pi-save" size="small" :loading="heroForm.processing"
                            @click="submitHeroSettings" />
                    </div>
                </template>
            </Card>

            <!-- Featured Columns (3 Images Layout) Card -->
            <Card class="lg:col-span-2 overflow-hidden border border-gray-200 shadow-sm mt-6">
                <template #title>
                    <div class="flex items-center gap-2 pb-2 border-b border-gray-100">
                        <i class="pi pi-th-large text-xl text-primary"></i>
                        <span class="font-bold text-gray-800">Featured Layout (3 Columns)</span>
                    </div>
                </template>
                <template #content>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mt-4">

                        <!-- Στήλη 1 -->
                        <div class="flex flex-col gap-3 p-4 border border-gray-200 rounded-lg bg-gray-50">
                            <h4 class="font-bold text-gray-800 border-b border-gray-200 pb-2">Column 1</h4>

                            <!-- Thumbnail -->
                            <div v-if="props.settings.col1_image"
                                class="w-full aspect-[4/5] rounded overflow-hidden shadow-sm border border-gray-300 mb-2">
                                <img :src="props.settings.col1_image" class="w-full h-full object-cover" alt="Col 1" />
                            </div>

                            <div>
                                <label class="block text-xs font-medium mb-1 text-gray-600">Image</label>
                                <input type="file" id="col1_image"
                                    @input="columnsForm.col1_image = $event.target.files[0]"
                                    class="w-full text-xs p-1 border border-gray-300 rounded bg-white"
                                    accept="image/*" />
                            </div>
                            <div>
                                <label class="block text-xs font-medium mb-1 text-gray-600">Title</label>
                                <InputText v-model="columnsForm.col1_title" class="w-full p-inputtext-sm" />
                            </div>
                            <div>
                                <label class="block text-xs font-medium mb-1 text-gray-600">Link URL</label>
                                <InputText v-model="columnsForm.col1_link" class="w-full p-inputtext-sm" />
                            </div>
                        </div>

                        <!-- Στήλη 2 -->
                        <div class="flex flex-col gap-3 p-4 border border-gray-200 rounded-lg bg-gray-50">
                            <h4 class="font-bold text-gray-800 border-b border-gray-200 pb-2">Column 2</h4>

                            <div v-if="props.settings.col2_image"
                                class="w-full aspect-[4/5] rounded overflow-hidden shadow-sm border border-gray-300 mb-2">
                                <img :src="props.settings.col2_image" class="w-full h-full object-cover" alt="Col 2" />
                            </div>

                            <div>
                                <label class="block text-xs font-medium mb-1 text-gray-600">Image</label>
                                <input type="file" id="col2_image"
                                    @input="columnsForm.col2_image = $event.target.files[0]"
                                    class="w-full text-xs p-1 border border-gray-300 rounded bg-white"
                                    accept="image/*" />
                            </div>
                            <div>
                                <label class="block text-xs font-medium mb-1 text-gray-600">Title</label>
                                <InputText v-model="columnsForm.col2_title" class="w-full p-inputtext-sm" />
                            </div>
                            <div>
                                <label class="block text-xs font-medium mb-1 text-gray-600">Link URL</label>
                                <InputText v-model="columnsForm.col2_link" class="w-full p-inputtext-sm" />
                            </div>
                        </div>

                        <!-- Στήλη 3 -->
                        <div class="flex flex-col gap-3 p-4 border border-gray-200 rounded-lg bg-gray-50">
                            <h4 class="font-bold text-gray-800 border-b border-gray-200 pb-2">Column 3</h4>

                            <div v-if="props.settings.col3_image"
                                class="w-full aspect-[4/5] rounded overflow-hidden shadow-sm border border-gray-300 mb-2">
                                <img :src="props.settings.col3_image" class="w-full h-full object-cover" alt="Col 3" />
                            </div>

                            <div>
                                <label class="block text-xs font-medium mb-1 text-gray-600">Image</label>
                                <input type="file" id="col3_image"
                                    @input="columnsForm.col3_image = $event.target.files[0]"
                                    class="w-full text-xs p-1 border border-gray-300 rounded bg-white"
                                    accept="image/*" />
                            </div>
                            <div>
                                <label class="block text-xs font-medium mb-1 text-gray-600">Title</label>
                                <InputText v-model="columnsForm.col3_title" class="w-full p-inputtext-sm" />
                            </div>
                            <div>
                                <label class="block text-xs font-medium mb-1 text-gray-600">Link URL</label>
                                <InputText v-model="columnsForm.col3_link" class="w-full p-inputtext-sm" />
                            </div>
                        </div>

                    </div>
                </template>
                <template #footer>
                    <div class="flex justify-end pt-4 border-t border-gray-100">
                        <Button label="Save Columns" icon="pi pi-save" size="small" :loading="columnsForm.processing"
                            @click="submitColumnsSettings" />
                    </div>
                </template>
            </Card>

            <!-- Editor's Pick Section Card -->
            <Card class="lg:col-span-2 overflow-hidden border border-gray-200 shadow-sm mt-6">
                <template #title>
                    <div class="flex items-center gap-2 pb-2 border-b border-gray-100">
                        <i class="pi pi-star text-xl text-primary"></i>
                        <span class="font-bold text-gray-800">Editor's Pick Configuration</span>
                    </div>
                </template>
                <template #content>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mt-4">

                        <!-- Αριστερή Στήλη: Κείμενα & Κουμπί -->
                        <div class="flex flex-col gap-4">
                            <div class="field">
                                <label for="editor_title" class="block font-medium mb-1 text-sm text-gray-700">Section
                                    Title</label>
                                <InputText id="editor_title" v-model="editorForm.editor_title"
                                    class="w-full p-inputtext-sm" placeholder="THE EDITOR'S PICK - MAY" />
                            </div>

                            <div class="field">
                                <label for="editor_description"
                                    class="block font-medium mb-1 text-sm text-gray-700">Description</label>
                                <textarea id="editor_description" v-model="editorForm.editor_description"
                                    class="w-full border border-gray-300 rounded-md p-2 text-sm focus:ring-primary focus:border-primary"
                                    rows="4" placeholder="Discover the world's top posters...">
                    </textarea>
                            </div>

                            <div class="grid grid-cols-2 gap-4 bg-gray-50 p-3 rounded border border-gray-100">
                                <div class="field">
                                    <label for="editor_button_text"
                                        class="block font-medium mb-1 text-xs text-gray-600">Button Text</label>
                                    <InputText id="editor_button_text" v-model="editorForm.editor_button_text"
                                        class="w-full p-inputtext-sm" placeholder="Shop Collection" />
                                </div>
                                <div class="field">
                                    <label for="editor_button_link"
                                        class="block font-medium mb-1 text-xs text-gray-600">Button Link</label>
                                    <InputText id="editor_button_link" v-model="editorForm.editor_button_link"
                                        class="w-full p-inputtext-sm" placeholder="/category/editors-pick" />
                                </div>
                            </div>
                        </div>

                        <!-- Δεξιά Στήλη: Διαχείριση Εικόνας & Thumbnail -->
                        <div class="flex flex-col gap-4">
                            <div class="field">
                                <label for="editor_image" class="block font-medium mb-1 text-sm text-gray-700">Update
                                    Editor's
                                    Image</label>
                                <input type="file" id="editor_image"
                                    @input="editorForm.editor_image = $event.target.files[0]"
                                    class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded file:border-0 file:text-sm file:font-semibold file:bg-gray-100 file:text-gray-700 hover:file:bg-gray-200 border border-gray-300 rounded cursor-pointer"
                                    accept="image/*" />
                                <small class="text-gray-500 mt-1 block">Leave empty to keep current image.
                                    Recommended size portrait.</small>
                            </div>

                            <!-- Προβολή τρέχουσας εικόνας (Thumbnail) -->
                            <div v-if="props.settings.editor_image"
                                class="p-3 bg-gray-50 rounded border border-gray-200 flex flex-col gap-2">
                                <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Current
                                    Image Preview</span>
                                <div
                                    class="w-full h-48 overflow-hidden rounded border border-gray-300 shadow-inner bg-white flex items-center justify-center">
                                    <img :src="props.settings.editor_image" alt="Current Editor's Pick"
                                        class="w-full h-full object-contain" />
                                </div>
                            </div>
                        </div>
                    </div>
                </template>
                <template #footer>
                    <div class="flex justify-end pt-4 border-t border-gray-100">
                        <Button label="Save Editor's Pick" icon="pi pi-save" size="small"
                            :loading="editorForm.processing" @click="submitEditorSettings" />
                    </div>
                </template>
            </Card>

            <!-- Trust Icons Card -->
            <Card class="lg:col-span-2 overflow-hidden border border-gray-200 shadow-sm mt-6">
                <template #title>
                    <div class="flex items-center gap-2 pb-2 border-b border-gray-100">
                        <i class="pi pi-verified text-xl text-primary"></i>
                        <span class="font-bold text-gray-800">Trust Icons</span>
                    </div>
                </template>
                <template #subtitle>
                    The strip of icons under the featured columns. Square images (PNG, JPG or WebP, up to 1 MB) look best.
                </template>
                <template #content>
                    <HomepageItemsEditor v-model="trustForm.items" :max="sections.maxTrustIcons" :errors="trustForm.errors"
                        :library="sections.iconLibrary" :blank="{ text: '' }" add-label="Add icon" class="mt-4">
                        <template #default="{ item, index, error }">
                            <label :for="`trust_text_${index}`" class="block text-xs font-medium text-gray-600">Text</label>
                            <InputText :id="`trust_text_${index}`" v-model="item.text" class="w-full p-inputtext-sm"
                                maxlength="60" :invalid="!!error('text')" />
                            <Message v-if="error('text')" severity="error" size="small" variant="simple">{{ error('text') }}</Message>
                        </template>
                    </HomepageItemsEditor>
                </template>
                <template #footer>
                    <div class="flex justify-end pt-4 border-t border-gray-100">
                        <Button label="Save Trust Icons" icon="pi pi-save" size="small" :loading="trustForm.processing"
                            @click="submitTrustIcons" />
                    </div>
                </template>
            </Card>

            <!-- Curated Lists Heading Card -->
            <Card class="lg:col-span-2 overflow-hidden border border-gray-200 shadow-sm mt-6">
                <template #title>
                    <div class="flex items-center gap-2 pb-2 border-b border-gray-100">
                        <i class="pi pi-list text-xl text-primary"></i>
                        <span class="font-bold text-gray-800">Curated Lists</span>
                    </div>
                </template>
                <template #content>
                    <div class="field mt-4 max-w-xl">
                        <label for="lists_title" class="block font-medium mb-1 text-sm text-gray-700">Heading</label>
                        <InputText id="lists_title" v-model="listsForm.lists_title" class="w-full p-inputtext-sm"
                            maxlength="100" :invalid="!!listsForm.errors.lists_title" />
                        <small class="text-gray-500 mt-1 block">Shown above the curated lists. Leave empty for no heading.</small>
                        <Message v-if="listsForm.errors.lists_title" severity="error" size="small" variant="simple">{{ listsForm.errors.lists_title }}</Message>
                    </div>
                </template>
                <template #footer>
                    <div class="flex justify-end pt-4 border-t border-gray-100">
                        <Button label="Save Heading" icon="pi pi-save" size="small" :loading="listsForm.processing"
                            @click="submitListsTitle" />
                    </div>
                </template>
            </Card>

            <!-- Clients and Projects Card -->
            <Card class="lg:col-span-2 overflow-hidden border border-gray-200 shadow-sm mt-6">
                <template #title>
                    <div class="flex items-center gap-2 pb-2 border-b border-gray-100">
                        <i class="pi pi-briefcase text-xl text-primary"></i>
                        <span class="font-bold text-gray-800">Clients and Projects</span>
                    </div>
                </template>
                <template #subtitle>
                    Logos of your clients, near the bottom of the homepage (shown in grey, in colour on hover).
                    Wide PNG or WebP logos with a transparent background look best.
                </template>
                <template #content>
                    <div class="field mt-4 mb-4 max-w-xl">
                        <label for="clients_title" class="block font-medium mb-1 text-sm text-gray-700">Section title</label>
                        <InputText id="clients_title" v-model="clientsForm.title" class="w-full p-inputtext-sm"
                            maxlength="100" :invalid="!!clientsForm.errors.title" />
                        <Message v-if="clientsForm.errors.title" severity="error" size="small" variant="simple">{{ clientsForm.errors.title }}</Message>
                    </div>
                    <HomepageItemsEditor v-model="clientsForm.items" :max="sections.maxClientLogos" :errors="clientsForm.errors"
                        :blank="{ name: '', url: '' }" add-label="Add logo" image-class="h-16 w-32">
                        <template #default="{ item, index, error }">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                <div>
                                    <label :for="`client_name_${index}`" class="block text-xs font-medium text-gray-600">Client name</label>
                                    <InputText :id="`client_name_${index}`" v-model="item.name" class="w-full p-inputtext-sm"
                                        maxlength="100" :invalid="!!error('name')" />
                                    <Message v-if="error('name')" severity="error" size="small" variant="simple">{{ error('name') }}</Message>
                                </div>
                                <div>
                                    <label :for="`client_url_${index}`" class="block text-xs font-medium text-gray-600">Link (optional)</label>
                                    <InputText :id="`client_url_${index}`" v-model="item.url" class="w-full p-inputtext-sm"
                                        placeholder="https://" :invalid="!!error('url')" />
                                    <Message v-if="error('url')" severity="error" size="small" variant="simple">{{ error('url') }}</Message>
                                </div>
                            </div>
                        </template>
                    </HomepageItemsEditor>
                </template>
                <template #footer>
                    <div class="flex justify-end pt-4 border-t border-gray-100">
                        <Button label="Save Clients" icon="pi pi-save" size="small" :loading="clientsForm.processing"
                            @click="submitClients" />
                    </div>
                </template>
            </Card>
        </div>
    </Container>
</template>

<script setup>
import { useForm } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { Head as InertiaHead } from '@inertiajs/vue3';
import Card from 'primevue/card';
import InputText from 'primevue/inputtext';
import Button from 'primevue/button';
import { useToast } from 'primevue/usetoast';
import Container from '@/components/Container.vue';
import PageTitleSection from '@/components/PageTitleSection.vue';
import HomepageItemsEditor from '@/components/dashboard/HomepageItemsEditor.vue';

defineOptions({
    layout: AdminLayout
});

const props = defineProps({
    settings: Object,
    // Trust icons, client logos, headings (App\Services\HomepageSections).
    sections: Object,
});

const toast = useToast();

// ----------------------------------------------------------------
// 1. Hero Banner Form (NEW)
// ----------------------------------------------------------------
const heroForm = useForm({
    hero_title: props.settings.hero_title || '',
    hero_subtitle: props.settings.hero_subtitle || '',
    hero_button1_text: props.settings.hero_button1_text || '',
    hero_button1_link: props.settings.hero_button1_link || '',
    hero_button2_text: props.settings.hero_button2_text || '',
    hero_button2_link: props.settings.hero_button2_link || '',
    hero_image: null, // Το πεδίο για το αρχείο
    hero_mobile_image: null,
});

const submitHeroSettings = () => {
    heroForm.post(route('dashboard.settings.update'), {
        preserveScroll: true,
        forceFormData: true, // Πολύ σημαντικό για την αποστολή αρχείων μέσω FormData
        onSuccess: () => {
            // Μηδενίζουμε το αρχείο μετά από επιτυχή αποθήκευση, ώστε να μη ξανασταλεί άσκοπα στο επόμενο save
            heroForm.hero_image = null;
            heroForm.hero_mobile_image = null;
            // Κάνουμε reset και το input type="file" του DOM 
            const fileInput = document.getElementById('hero_image');
            if (fileInput) fileInput.value = '';

            const mobileFileInput = document.getElementById('hero_mobile_image');
            if (mobileFileInput) mobileFileInput.value = '';

            toast.add({ severity: 'success', summary: 'Saved', detail: 'Hero banner settings updated.', life: 3000 });
        },
        onError: () => {
            toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to update hero settings. Check validation errors.', life: 3000 });
        }
    });
};

// ----------------------------------------------------------------
// Three Columns Configuration
// ----------------------------------------------------------------
const columnsForm = useForm({
    col1_title: props.settings.col1_title || '',
    col1_link: props.settings.col1_link || '',
    col1_image: null,

    col2_title: props.settings.col2_title || '',
    col2_link: props.settings.col2_link || '',
    col2_image: null,

    col3_title: props.settings.col3_title || '',
    col3_link: props.settings.col3_link || '',
    col3_image: null,
});

const submitColumnsSettings = () => {
    columnsForm.post(route('dashboard.settings.update'), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            columnsForm.col1_image = null;
            columnsForm.col2_image = null;
            columnsForm.col3_image = null;

            // Επαναφορά των input file στο DOM
            ['col1_image', 'col2_image', 'col3_image'].forEach(id => {
                const fileInput = document.getElementById(id);
                if (fileInput) fileInput.value = '';
            });

            toast.add({ severity: 'success', summary: 'Saved', detail: 'Columns settings updated.', life: 3000 });
        },
        onError: () => {
            toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to update columns. Check validation errors.', life: 3000 });
        }
    });
};

// ----------------------------------------------------------------
// Editor's Pick Configuration
// ----------------------------------------------------------------

const editorForm = useForm({
    editor_title: props.settings.editor_title || '',
    editor_description: props.settings.editor_description || '',
    editor_button_text: props.settings.editor_button_text || '',
    editor_button_link: props.settings.editor_button_link || '',
    editor_image: null,
});

const submitEditorSettings = () => {
    editorForm.post(route('dashboard.settings.update'), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            editorForm.editor_image = null;
            toast.add({ severity: 'success', summary: 'Saved', detail: 'Editor section updated.', life: 3000 });
        }
    });
};

// ----------------------------------------------------------------
// Trust icons, client logos (HomepageItemsEditor rows) and the lists heading
// ----------------------------------------------------------------

/** Editor rows from stored items. */
const toRows = (stored) => (stored || []).map((item) => ({ ...item, upload: null, preview: null, uid: Math.random() }));

/** Only what the server reads: the row key and the preview stay here. */
const toPayload = (rows, fields) => rows.map((row) => Object.fromEntries(
    ['image', 'upload', ...fields].map((field) => [field, row[field] ?? null]),
));

const trustForm = useForm({ items: toRows(props.sections.trustIcons) });

const submitTrustIcons = () => {
    trustForm
        .transform((data) => ({ items: toPayload(data.items, ['text']) }))
        .post(route('dashboard.settings.homepage.trust-icons'), {
            preserveScroll: true,
            forceFormData: true,
            // Show what was stored (uploads now have their /storage path).
            onSuccess: () => { trustForm.items = toRows(props.sections.trustIcons); },
        });
};

const clientsForm = useForm({
    title: props.sections.clientsTitle || '',
    items: toRows(props.sections.clientLogos),
});

const submitClients = () => {
    clientsForm
        .transform((data) => ({ title: data.title, items: toPayload(data.items, ['name', 'url']) }))
        .post(route('dashboard.settings.homepage.clients'), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => { clientsForm.items = toRows(props.sections.clientLogos); },
        });
};

const listsForm = useForm({ lists_title: props.sections.listsTitle || '' });

const submitListsTitle = () => {
    listsForm.post(route('dashboard.settings.update'), {
        preserveScroll: true,
        onSuccess: () => toast.add({ severity: 'success', summary: 'Saved', detail: 'Heading saved.', life: 3000 }),
    });
};

</script>