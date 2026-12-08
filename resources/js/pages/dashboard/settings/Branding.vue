<template>
    <InertiaHead title="Branding" />
    <Container>
        <PageTitleSection title="Branding" />

        <form class="grid grid-cols-1 lg:grid-cols-2 gap-6" @submit.prevent="submit">
            <!-- Identity -->
            <Card class="border border-gray-200 shadow-sm">
                <template #title>
                    <div class="flex items-center gap-2 pb-2 border-b border-gray-100">
                        <i class="pi pi-id-card text-xl text-primary"></i>
                        <span class="font-bold text-gray-800">Shop identity</span>
                    </div>
                </template>
                <template #content>
                    <div class="flex flex-col gap-4 mt-2">
                        <div>
                            <label for="name" class="block font-medium mb-1 text-sm text-gray-700">Shop name *</label>
                            <InputText id="name" v-model="form.name" class="w-full" :invalid="!!form.errors.name" />
                            <small class="text-gray-500">Browser tabs, emails, footer and copyright.</small>
                            <small v-if="form.errors.name" class="block text-red-600">{{ form.errors.name }}</small>
                        </div>
                        <div>
                            <label for="header_text" class="block font-medium mb-1 text-sm text-gray-700">Header text</label>
                            <InputText id="header_text" v-model="form.header_text" class="w-full"
                                :placeholder="form.name" :invalid="!!form.errors.header_text" />
                            <small class="text-gray-500">The name in the site header. Empty: the shop name.</small>
                            <small v-if="form.errors.header_text" class="block text-red-600">{{ form.errors.header_text }}</small>
                        </div>
                        <div class="flex items-center gap-3">
                            <ToggleSwitch v-model="form.header_logo" inputId="header_logo" :disabled="!hasLogo" />
                            <label for="header_logo" class="text-sm text-gray-700">
                                Show the logo in the site header instead of the text
                                <span v-if="!hasLogo" class="text-gray-400">(upload a logo first)</span>
                            </label>
                        </div>
                        <div>
                            <label for="topbar_text" class="block font-medium mb-1 text-sm text-gray-700">Top bar text</label>
                            <InputText id="topbar_text" v-model="form.topbar_text" class="w-full"
                                :invalid="!!form.errors.topbar_text" />
                            <small class="text-gray-500">The short line in the thin bar above the header.</small>
                            <small v-if="form.errors.topbar_text" class="block text-red-600">{{ form.errors.topbar_text }}</small>
                        </div>
                        <div>
                            <label for="tagline" class="block font-medium mb-1 text-sm text-gray-700">Footer text</label>
                            <Textarea id="tagline" v-model="form.tagline" rows="4" class="w-full" autoResize
                                :invalid="!!form.errors.tagline" />
                            <small class="text-gray-500">Under the shop name in the footer. Line breaks are kept.</small>
                            <small v-if="form.errors.tagline" class="block text-red-600">{{ form.errors.tagline }}</small>
                        </div>
                    </div>
                </template>
            </Card>

            <!-- Logo, favicon, colour -->
            <Card class="border border-gray-200 shadow-sm">
                <template #title>
                    <div class="flex items-center gap-2 pb-2 border-b border-gray-100">
                        <i class="pi pi-palette text-xl text-primary"></i>
                        <span class="font-bold text-gray-800">Logo &amp; colours</span>
                    </div>
                </template>
                <template #content>
                    <div class="flex flex-col gap-6 mt-2">
                        <div v-for="image in images" :key="image.field">
                            <label :for="image.field" class="block font-medium mb-1 text-sm text-gray-700">{{ image.label }}</label>
                            <div class="flex items-center gap-4">
                                <div class="flex items-center justify-center shrink-0 bg-gray-50 border border-gray-200 rounded"
                                    :class="image.boxClass">
                                    <img v-if="preview(image.field)" :src="preview(image.field)" :alt="image.label"
                                        class="max-w-full max-h-full object-contain" />
                                    <span v-else class="text-xs text-gray-400">None</span>
                                </div>
                                <div class="flex flex-col gap-2 min-w-0">
                                    <input :id="image.field" type="file" accept="image/png,image/jpeg,image/webp"
                                        class="text-sm" @input="pickImage(image.field, $event)" />
                                    <Button v-if="preview(image.field)" type="button" label="Remove" icon="pi pi-trash"
                                        severity="danger" text size="small" class="self-start"
                                        @click="removeImage(image.field)" />
                                </div>
                            </div>
                            <small class="text-gray-500">{{ image.help }}</small>
                            <small v-if="form.errors[image.field]" class="block text-red-600">{{ form.errors[image.field] }}</small>
                        </div>

                        <div>
                            <label for="primary_color" class="block font-medium mb-1 text-sm text-gray-700">Accent colour</label>
                            <div class="flex items-center gap-3">
                                <ColorPicker v-model="pickerColor" format="hex" />
                                <InputText id="primary_color" v-model="form.primary_color" placeholder="#1a2b3c"
                                    class="w-32 font-mono" :invalid="!!form.errors.primary_color" />
                                <Button v-if="form.primary_color" type="button" label="Use default" icon="pi pi-undo"
                                    severity="secondary" text size="small" @click="form.primary_color = ''" />
                            </div>
                            <small class="text-gray-500">
                                Buttons, links and highlights. Empty: the default black and white look.
                            </small>
                            <small v-if="form.errors.primary_color" class="block text-red-600">{{ form.errors.primary_color }}</small>
                            <div v-if="validColor" class="mt-3 flex items-center gap-3">
                                <span class="inline-block px-5 py-2 rounded text-sm font-medium"
                                    :style="{ background: form.primary_color, color: contrastColor(form.primary_color) }">
                                    Add to cart
                                </span>
                                <span class="text-xs text-gray-500">Preview</span>
                            </div>
                        </div>
                    </div>
                </template>
            </Card>

            <!-- Fonts -->
            <Card class="border border-gray-200 shadow-sm lg:col-span-2">
                <template #title>
                    <div class="flex items-center gap-2 pb-2 border-b border-gray-100">
                        <i class="pi pi-align-left text-xl text-primary"></i>
                        <span class="font-bold text-gray-800">Fonts</span>
                    </div>
                </template>
                <template #content>
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mt-2">
                        <div class="flex flex-col gap-4">
                            <div v-for="picker in fontPickers" :key="picker.field">
                                <label :for="picker.field" class="block font-medium mb-1 text-sm text-gray-700">{{ picker.label }}</label>
                                <Select :inputId="picker.field" v-model="form[picker.field]" :options="picker.options"
                                    optionLabel="family" optionValue="key" optionGroupLabel="label"
                                    optionGroupChildren="items" :placeholder="picker.placeholder" showClear
                                    class="w-full" :invalid="!!form.errors[picker.field]">
                                    <template #option="{ option }">
                                        <span :style="{ fontFamily: fontStack(option.key) }" class="text-base">{{ option.family }}</span>
                                    </template>
                                </Select>
                                <small class="text-gray-500">{{ picker.help }}</small>
                                <small v-if="form.errors[picker.field]" class="block text-red-600">{{ form.errors[picker.field] }}</small>

                                <div class="mt-2">
                                    <SelectButton v-model="form[picker.weightField]" :options="weightOptions(picker)"
                                        optionLabel="label" optionValue="value" optionDisabled="disabled"
                                        :allowEmpty="false" size="small" :aria-label="`${picker.label} weight`" />
                                    <small v-if="weightNote(picker)" class="block text-gray-500 mt-1">{{ weightNote(picker) }}</small>
                                    <small v-if="form.errors[picker.weightField]" class="block text-red-600">{{ form.errors[picker.weightField] }}</small>
                                </div>
                            </div>

                            <div>
                                <span class="block font-medium mb-1 text-sm text-gray-700">Text size</span>
                                <SelectButton v-model="form.text_size" :options="textSizes" optionLabel="label"
                                    optionValue="value" :allowEmpty="false" size="small" aria-label="Text size" />
                                <small class="block text-gray-500 mt-1">
                                    Scales the whole site evenly. Larger suits serif fonts, which look smaller.
                                </small>
                                <small v-if="form.errors.text_size" class="block text-red-600">{{ form.errors.text_size }}</small>
                            </div>

                            <small class="text-gray-500">
                                Every font here has Greek letters. Customer emails keep a standard font,
                                since most email apps don't load web fonts.
                            </small>
                        </div>

                        <div class="self-start rounded border border-gray-200 bg-gray-50 p-5"
                            :style="{ fontFamily: previewBody, fontWeight: previewBodyWeight, zoom: previewZoom }">
                            <span class="text-xs uppercase tracking-wider text-gray-400">Preview</span>
                            <p class="text-2xl md:text-3xl text-gray-900 mt-2 mb-1"
                                :style="{ fontFamily: previewHeading, fontWeight: previewHeadingWeight }">
                                Art for every space
                            </p>
                            <p class="text-xl text-gray-900 mb-3"
                                :style="{ fontFamily: previewHeading, fontWeight: previewHeadingWeight }">
                                Τέχνη για κάθε χώρο
                            </p>
                            <p class="text-sm text-gray-700 leading-relaxed">
                                Museum-quality prints on canvas, made by hand in our workshop.
                                Εκτυπώσεις μουσειακής ποιότητας σε καμβά, φτιαγμένες στο χέρι.
                            </p>
                            <p class="text-sm text-gray-700 mt-2"><strong>91,00 €</strong> · <em>50×70 cm</em></p>
                        </div>
                    </div>
                </template>
            </Card>

            <!-- Contact & social -->
            <Card class="border border-gray-200 shadow-sm">
                <template #title>
                    <div class="flex items-center gap-2 pb-2 border-b border-gray-100">
                        <i class="pi pi-envelope text-xl text-primary"></i>
                        <span class="font-bold text-gray-800">Contact &amp; social</span>
                    </div>
                </template>
                <template #content>
                    <div class="flex flex-col gap-4 mt-2">
                        <div>
                            <label for="contact_email" class="block font-medium mb-1 text-sm text-gray-700">Contact email</label>
                            <InputText id="contact_email" v-model="form.contact_email" type="email" class="w-full"
                                :invalid="!!form.errors.contact_email" />
                            <small class="text-gray-500">Shown in the footer, the contact page and customer emails.</small>
                            <small v-if="form.errors.contact_email" class="block text-red-600">{{ form.errors.contact_email }}</small>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label for="contact_phone" class="block font-medium mb-1 text-sm text-gray-700">Phone</label>
                                <InputText id="contact_phone" v-model="form.contact_phone" class="w-full"
                                    :invalid="!!form.errors.contact_phone" />
                                <small v-if="form.errors.contact_phone" class="block text-red-600">{{ form.errors.contact_phone }}</small>
                            </div>
                            <div>
                                <label for="contact_address" class="block font-medium mb-1 text-sm text-gray-700">Address</label>
                                <InputText id="contact_address" v-model="form.contact_address" class="w-full"
                                    :invalid="!!form.errors.contact_address" />
                                <small v-if="form.errors.contact_address" class="block text-red-600">{{ form.errors.contact_address }}</small>
                            </div>
                        </div>
                        <div v-for="network in socialNetworks" :key="network.key">
                            <label :for="`social_${network.key}`" class="block font-medium mb-1 text-sm text-gray-700">
                                <i :class="['pi', network.icon, 'mr-1']"></i>{{ network.label }}
                            </label>
                            <InputText :id="`social_${network.key}`" v-model="form.social[network.key]" class="w-full"
                                :placeholder="`https://www.${network.key}.com/…`"
                                :invalid="!!form.errors[`social.${network.key}`]" />
                            <small v-if="form.errors[`social.${network.key}`]" class="block text-red-600">
                                {{ form.errors[`social.${network.key}`] }}
                            </small>
                        </div>
                        <small class="text-gray-500">Only the networks filled in are shown on the site.</small>
                    </div>
                </template>
            </Card>

            <!-- Legal -->
            <Card class="border border-gray-200 shadow-sm">
                <template #title>
                    <div class="flex items-center gap-2 pb-2 border-b border-gray-100">
                        <i class="pi pi-briefcase text-xl text-primary"></i>
                        <span class="font-bold text-gray-800">Legal details</span>
                    </div>
                </template>
                <template #content>
                    <div class="flex flex-col gap-4 mt-2">
                        <Message severity="secondary" :closable="false">
                            Used in your Terms of Service and Privacy Policy
                            (<Link :href="route('dashboard.settings.pages')" class="underline">Pages</Link>).
                        </Message>
                        <div v-for="field in legalFields" :key="field.key">
                            <label :for="`legal_${field.key}`" class="block font-medium mb-1 text-sm text-gray-700">{{ field.label }}</label>
                            <InputText :id="`legal_${field.key}`" v-model="form.legal[field.key]" class="w-full"
                                :placeholder="field.placeholder" :invalid="!!form.errors[`legal.${field.key}`]" />
                            <small v-if="form.errors[`legal.${field.key}`]" class="block text-red-600">
                                {{ form.errors[`legal.${field.key}`] }}
                            </small>
                        </div>
                    </div>
                </template>
            </Card>

            <div class="lg:col-span-2 flex justify-end">
                <Button type="submit" label="Save branding" icon="pi pi-check" :loading="form.processing" />
            </div>
        </form>
    </Container>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { applyShopTheme } from '@/theme/shopTheme';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    branding: { type: Object, required: true },
    fontOptions: { type: Array, required: true },
    typography: { type: Object, required: true },
});

const page = usePage();

const images = [
    { field: 'logo', label: 'Logo', boxClass: 'w-40 h-16 p-1', help: 'PNG, JPG or WebP, up to 2 MB. A transparent PNG about 400×120 px works best.' },
    { field: 'favicon', label: 'Browser icon (favicon)', boxClass: 'w-16 h-16 p-1', help: 'Square PNG, at least 64×64 px, up to 512 KB.' },
];

const socialNetworks = [
    { key: 'facebook', label: 'Facebook', icon: 'pi-facebook' },
    { key: 'instagram', label: 'Instagram', icon: 'pi-instagram' },
    { key: 'linkedin', label: 'LinkedIn', icon: 'pi-linkedin' },
    { key: 'pinterest', label: 'Pinterest', icon: 'pi-pinterest' },
];

const legalFields = [
    { key: 'name', label: 'Company / legal name', placeholder: 'e.g. JOHN PAPADOPOULOS' },
    { key: 'address', label: 'Registered address', placeholder: 'e.g. 1 Ermou Street, Athens' },
    { key: 'vat', label: 'VAT number', placeholder: 'e.g. 123456789' },
    { key: 'jurisdiction', label: 'Courts (jurisdiction)', placeholder: 'e.g. Athens' },
];

const form = useForm({
    name: props.branding.name ?? '',
    header_text: props.branding.header_text ?? '',
    header_logo: Boolean(props.branding.header_logo),
    topbar_text: props.branding.topbar_text ?? '',
    tagline: props.branding.tagline ?? '',
    logo: null,
    favicon: null,
    remove_logo: false,
    remove_favicon: false,
    primary_color: props.branding.primary_color ?? '',
    font_body: props.branding.font_body ?? null,
    font_heading: props.branding.font_heading ?? null,
    font_body_weight: props.branding.font_body_weight ?? props.typography.defaultBodyWeight,
    font_heading_weight: props.branding.font_heading_weight ?? props.typography.defaultHeadingWeight,
    text_size: props.branding.text_size ?? props.typography.defaultTextSize,
    contact_email: props.branding.contact_email ?? '',
    contact_phone: props.branding.contact_phone ?? '',
    contact_address: props.branding.contact_address ?? '',
    social: Object.fromEntries(socialNetworks.map(n => [n.key, props.branding.social?.[n.key] ?? ''])),
    legal: Object.fromEntries(legalFields.map(f => [f.key, props.branding.legal?.[f.key] ?? ''])),
});

// --- Images: a picked file previews locally until saved ---------------------------------
const localPreviews = ref({ logo: null, favicon: null });

const preview = (field) => {
    if (form[`remove_${field}`]) return null;
    return localPreviews.value[field] ?? props.branding[field];
};

const hasLogo = computed(() => Boolean(preview('logo')));

watch(hasLogo, (has) => {
    if (!has) form.header_logo = false;
});

const pickImage = (field, event) => {
    const file = event.target.files[0] ?? null;
    form[field] = file;
    form[`remove_${field}`] = false;
    if (localPreviews.value[field]) URL.revokeObjectURL(localPreviews.value[field]);
    localPreviews.value[field] = file ? URL.createObjectURL(file) : null;
};

const removeImage = (field) => {
    form[field] = null;
    form[`remove_${field}`] = true;
    localPreviews.value[field] = null;
    const input = document.getElementById(field);
    if (input) input.value = '';
};

// --- Colour: the picker works without "#", the text field and the server with it --------
const HEX = /^#[0-9a-fA-F]{6}$/;
const validColor = computed(() => HEX.test(form.primary_color));
const pickerColor = ref(validColor.value ? form.primary_color.slice(1) : '000000');

watch(pickerColor, (value) => {
    const hex = `#${String(value).replace('#', '')}`.toLowerCase();
    if (HEX.test(hex) && hex !== form.primary_color.toLowerCase()) form.primary_color = hex;
});

watch(() => form.primary_color, (value) => {
    if (HEX.test(value) && value.slice(1).toLowerCase() !== String(pickerColor.value).toLowerCase()) {
        pickerColor.value = value.slice(1);
    }
});

/** Same rule as ShopBranding::contrastColor(): black or white text on the colour. */
const contrastColor = (hex) => {
    const [r, g, b] = [1, 3, 5].map((i) => {
        const c = parseInt(hex.slice(i, i + 2), 16) / 255;
        return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    });
    const luminance = 0.2126 * r + 0.7152 * g + 0.0722 * b;
    return 1.05 / (luminance + 0.05) >= (luminance + 0.05) / 0.05 ? '#ffffff' : '#000000';
};

// --- Fonts (App\Services\ShopFonts): the pickers and the preview load them from Google Fonts --
const DEFAULT_FONT = 'inter';
const fontsByKey = Object.fromEntries(props.fontOptions.map((font) => [font.key, font]));

const fontStack = (key) => {
    const font = fontsByKey[key] ?? fontsByKey[DEFAULT_FONT];
    return `'${font.family}', ${font.fallback}`;
};

const fontGroups = (fonts) => [
    { label: 'Sans-serif', items: fonts.filter((f) => f.body && f.fallback === 'sans-serif') },
    { label: 'Serif', items: fonts.filter((f) => f.body && f.fallback === 'serif') },
    { label: 'Display (headings only)', items: fonts.filter((f) => !f.body) },
].filter((group) => group.items.length);

const fontPickers = [
    {
        field: 'font_body', label: 'Body text', placeholder: 'Inter (default)',
        help: 'Text, menus, buttons and forms.',
        options: fontGroups(props.fontOptions.filter((f) => f.body)),
        weightField: 'font_body_weight', weights: props.typography.bodyWeights,
    },
    {
        field: 'font_heading', label: 'Headings', placeholder: 'Same as body text',
        help: 'Page titles, section headings and the shop name in the header.',
        options: fontGroups(props.fontOptions),
        weightField: 'font_heading_weight', weights: props.typography.headingWeights,
    },
];

const previewBodyKey = computed(() => form.font_body || DEFAULT_FONT);
const previewHeadingKey = computed(() => form.font_heading || previewBodyKey.value);
const previewBody = computed(() => fontStack(previewBodyKey.value));
const previewHeading = computed(() => fontStack(previewHeadingKey.value));

// --- Weights and text size: same rules as ShopFonts::effectiveWeight() / rootSize() ---------
const weightLabel = (weight) => props.typography.weights[weight] ?? String(weight);
const pickerFont = (picker) => fontsByKey[picker.field === 'font_body' ? previewBodyKey.value : previewHeadingKey.value];

/** The weight the font can show: the nearest one it has. */
const effectiveWeight = (font, weight) => Math.max(font.min_weight, Math.min(font.max_weight, Number(weight)));

const weightOptions = (picker) => {
    const font = pickerFont(picker);
    return picker.weights.map((weight) => ({
        value: weight,
        label: weightLabel(weight),
        disabled: weight < font.min_weight || weight > font.max_weight,
    }));
};

const weightNote = (picker) => {
    const font = pickerFont(picker);
    const chosen = Number(form[picker.weightField]);
    const shown = effectiveWeight(font, chosen);
    return shown === chosen ? '' : `${font.family} has no ${weightLabel(chosen)}: ${weightLabel(shown)} is used.`;
};

const previewBodyWeight = computed(() => effectiveWeight(fontsByKey[previewBodyKey.value], form.font_body_weight));
const previewHeadingWeight = computed(() => effectiveWeight(fontsByKey[previewHeadingKey.value], form.font_heading_weight));

const textSizes = Object.keys(props.typography.textSizes).map((value) => ({
    value,
    label: { standard: 'Standard', large: 'Larger' }[value] ?? value,
}));
// rem sizes can't be scaled inside one box, so the preview is zoomed instead.
const previewZoom = computed(() => (props.typography.textSizes[form.text_size] ?? 14)
    / props.typography.textSizes[props.typography.defaultTextSize]);

/** Same URL as ShopFonts::stylesheetUrl(). */
const stylesheetUrl = (fonts, withAxes = true) => 'https://fonts.googleapis.com/css2?'
    + fonts.map((font) => `family=${font.family.replaceAll(' ', '+')}${withAxes && font.axes ? `:${font.axes}` : ''}`).join('&')
    + '&display=swap';

/** A stylesheet for this page only (removed when leaving it). */
const pageStylesheets = [];
const addStylesheet = (href) => {
    const link = document.createElement('link');
    link.rel = 'stylesheet';
    link.href = href;
    document.head.appendChild(link);
    pageStylesheets.push(link);
    return link;
};

// Every font at its regular weight for the dropdowns (files download only when a list opens),
// and the chosen pair with all its weights for the preview.
const previewUrl = computed(() => stylesheetUrl(
    [...new Set([previewBodyKey.value, previewHeadingKey.value])].map((key) => fontsByKey[key]).filter(Boolean),
));
addStylesheet(stylesheetUrl(props.fontOptions, false));
const previewLink = addStylesheet(previewUrl.value);
watch(previewUrl, (href) => { previewLink.href = href; });

onBeforeUnmount(() => pageStylesheets.forEach((link) => link.remove()));

// --- Save ---------------------------------------------------------------------------------
const submit = () => {
    const colorBefore = page.props.shop?.primary_color ?? null;
    const fontsBefore = JSON.stringify(page.props.shop?.fonts ?? null);

    form.post(route('dashboard.settings.branding.update'), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            ['logo', 'favicon'].forEach((field) => {
                form[field] = null;
                form[`remove_${field}`] = false;
                localPreviews.value[field] = null;
                const input = document.getElementById(field);
                if (input) input.value = '';
            });

            if ((page.props.shop?.primary_color ?? null) !== colorBefore
                || JSON.stringify(page.props.shop?.fonts ?? null) !== fontsBefore) {
                applyShopTheme(page.props.shop);
            }
        },
    });
};
</script>
