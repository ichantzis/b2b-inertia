<template>
    <div class="flex items-center">
        <img
            v-if="shop.logo"
            :src="shop.logo"
            :alt="`${shop.name} logo`"
            class="h-6 w-auto sm:h-8 md:h-10 lg:h-12 xl:h-14 transition-all duration-200"
        />
        <!-- No logo uploaded (Dashboard > Settings > Branding): the shop name instead -->
        <span v-else class="text-lg sm:text-xl md:text-2xl font-semibold tracking-wide uppercase whitespace-nowrap">
            {{ shop.name }}
        </span>
    </div>
</template>

<script setup>
import { useShop } from '@/composables/useShop';

const { shop } = useShop();
</script>
