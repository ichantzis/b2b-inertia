<script setup>
/**
 * Rows of homepage items with an image (trust icons, client logos) in Settings > Homepage Design:
 * image (upload, or a built-in one from `library`), reorder, remove, add. The item's own fields
 * go in the default slot. Rows are { ...fields, image, upload, preview, uid }: `uid` (row key) and
 * `preview` are client-only, strip them before sending.
 */
const items = defineModel({ type: Array, required: true });

const props = defineProps({
    max: { type: Number, required: true },
    errors: { type: Object, default: () => ({}) },
    addLabel: { type: String, default: 'Add' },
    // Fields of a new item, besides the image.
    blank: { type: Object, default: () => ({}) },
    // Built-in images to pick from: [{ image, label }].
    library: { type: Array, default: () => [] },
    imageClass: { type: String, default: 'h-16 w-16' },
});

const add = () => {
    items.value.push({ ...props.blank, image: null, upload: null, preview: null, uid: Math.random() });
};

const remove = (index) => items.value.splice(index, 1);

const move = (index, step) => {
    const [item] = items.value.splice(index, 1);
    items.value.splice(index + step, 0, item);
};

const onFile = (item, event) => {
    const file = event.target.files[0] ?? null;
    if (item.preview) URL.revokeObjectURL(item.preview);
    item.upload = file;
    item.preview = file ? URL.createObjectURL(file) : null;
};

const pick = (item, image) => {
    if (item.preview) URL.revokeObjectURL(item.preview);
    item.upload = null;
    item.preview = null;
    item.image = image;
};

const error = (index, field) => props.errors[`items.${index}.${field}`];
</script>

<template>
    <div class="flex flex-col gap-3">
        <div v-for="(item, index) in items" :key="item.uid"
            class="flex flex-col md:flex-row gap-4 p-3 border border-gray-200 rounded-lg bg-gray-50">
            <!-- Image -->
            <div class="flex flex-col gap-2 md:w-72 shrink-0">
                <div class="flex items-center gap-3">
                    <div :class="imageClass"
                        class="shrink-0 rounded border border-gray-300 bg-white flex items-center justify-center overflow-hidden">
                        <img v-if="item.preview || item.image" :src="item.preview || item.image" alt=""
                            class="max-w-full max-h-full object-contain" />
                        <i v-else class="pi pi-image text-gray-300 text-xl"></i>
                    </div>
                    <input type="file" accept="image/png,image/jpeg,image/webp" :aria-label="`Image ${index + 1}`"
                        class="w-full text-xs p-1 border border-gray-300 rounded bg-white" @change="onFile(item, $event)" />
                </div>
                <div v-if="library.length" class="flex flex-wrap items-center gap-1">
                    <span class="text-xs text-gray-500 mr-1">Or pick:</span>
                    <button v-for="icon in library" :key="icon.image" type="button" :title="icon.label"
                        class="h-9 w-9 rounded border bg-white p-0.5 cursor-pointer"
                        :class="!item.upload && item.image === icon.image ? 'border-primary ring-2 ring-primary/40' : 'border-gray-200 hover:border-gray-400'"
                        @click="pick(item, icon.image)">
                        <img :src="icon.image" :alt="icon.label" class="w-full h-full object-contain" />
                    </button>
                </div>
                <Message v-if="error(index, 'image') || error(index, 'upload')" severity="error" size="small" variant="simple">
                    {{ error(index, 'image') || error(index, 'upload') }}
                </Message>
            </div>

            <!-- The item's own fields -->
            <div class="flex-1 flex flex-col gap-2">
                <slot :item="item" :index="index" :error="(field) => error(index, field)" />
            </div>

            <!-- Order / remove -->
            <div class="flex md:flex-col gap-1 justify-end md:justify-start">
                <Button icon="pi pi-arrow-up" size="small" text severity="secondary" aria-label="Move up"
                    :disabled="index === 0" @click="move(index, -1)" />
                <Button icon="pi pi-arrow-down" size="small" text severity="secondary" aria-label="Move down"
                    :disabled="index === items.length - 1" @click="move(index, 1)" />
                <Button icon="pi pi-trash" size="small" text severity="danger" aria-label="Remove" @click="remove(index)" />
            </div>
        </div>

        <p v-if="!items.length" class="text-sm text-gray-500">None: this section is hidden on the homepage.</p>
        <Message v-if="errors.items" severity="error" size="small" variant="simple">{{ errors.items }}</Message>

        <div>
            <Button :label="addLabel" icon="pi pi-plus" size="small" outlined :disabled="items.length >= max" @click="add" />
            <small v-if="items.length >= max" class="ml-2 text-gray-500">At most {{ max }}.</small>
        </div>
    </div>
</template>
