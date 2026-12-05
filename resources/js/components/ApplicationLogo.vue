<template>
    <div class="flex items-center justify-center">
        <!-- Only max- limits: keeps the logo's shape and never enlarges a small image -->
        <img
            v-if="shop.logo"
            :src="shop.logo"
            :alt="`${shop.name} logo`"
            :class="['block w-auto h-auto', imgClass]"
        />
        <!-- No logo uploaded (Dashboard > Settings > Branding): the shop name instead -->
        <span v-else class="text-lg sm:text-xl md:text-2xl font-semibold tracking-wide uppercase whitespace-nowrap">
            {{ shop.name }}
        </span>
    </div>
</template>

<script setup>
import { useShop } from '@/composables/useShop';

defineProps({
    // Size limits of the logo image.
    imgClass: { type: String, default: 'max-h-14 max-w-80' },
});

const { shop } = useShop();
</script>
