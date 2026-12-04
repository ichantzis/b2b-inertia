<script setup>
import { Head } from '@inertiajs/vue3';
import HeaderLayout from '@/layouts/HeaderLayout.vue';

defineOptions({ layout: HeaderLayout });

defineProps({
    page: String,
    title: String,
    // Rendered on the server from the shop's Markdown, with raw HTML and unsafe links removed.
    html: String,
});
</script>

<template>
    <Head :title="title" />
    <div class="bg-white">
        <div class="max-w-4xl mx-auto px-4 py-16">
            <h1 class="text-3xl md:text-4xl font-bold mb-8 text-gray-900">{{ title }}</h1>
            <div class="content-page text-lg text-gray-700 leading-relaxed" v-html="html"></div>
        </div>
    </div>
</template>

<style scoped>
.content-page :deep(h2) {
    font-size: 1.25rem;
    font-weight: 600;
    color: var(--p-surface-800, #1f2937);
    margin: 1.5rem 0 0.75rem;
}

.content-page :deep(h3) {
    font-size: 1.125rem;
    font-weight: 600;
    color: var(--p-surface-800, #1f2937);
    margin: 1.25rem 0 0.5rem;
}

.content-page :deep(p) {
    margin-bottom: 1rem;
}

.content-page :deep(ul) {
    list-style: disc;
    padding-left: 1.25rem;
    margin-bottom: 1rem;
}

.content-page :deep(ol) {
    list-style: decimal;
    padding-left: 1.25rem;
    margin-bottom: 1rem;
}

.content-page :deep(li) {
    margin-bottom: 0.25rem;
}

.content-page :deep(a) {
    text-decoration: underline;
}

.content-page :deep(strong) {
    font-weight: 600;
    color: var(--p-surface-900, #111827);
}

.content-page :deep(hr) {
    margin: 2rem 0;
    border-color: var(--p-surface-200, #e5e7eb);
}

.content-page :deep(table) {
    width: 100%;
    margin-bottom: 1rem;
    border-collapse: collapse;
}

.content-page :deep(th),
.content-page :deep(td) {
    border: 1px solid var(--p-surface-200, #e5e7eb);
    padding: 0.5rem 0.75rem;
    text-align: left;
}
</style>
