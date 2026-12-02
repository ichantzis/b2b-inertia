<script setup>
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import HeaderLayout from '@/layouts/HeaderLayout.vue';

const props = defineProps({
    // confirmed | already_confirmed | unsubscribe_prompt | unsubscribed | invalid
    state: { type: String, required: true },
    email: { type: String, default: null },
    unsubscribeAction: { type: String, default: null },
});

const processing = ref(false);

const content = computed(() => {
    switch (props.state) {
        case 'confirmed':
            return {
                icon: 'pi pi-check-circle',
                title: 'Subscription confirmed',
                message: 'Thank you! You will now receive our newsletter with new collections, artists and offers.',
            };
        case 'already_confirmed':
            return {
                icon: 'pi pi-check-circle',
                title: 'Already subscribed',
                message: 'This email address is already subscribed to our newsletter.',
            };
        case 'unsubscribe_prompt':
            return {
                icon: 'pi pi-envelope',
                title: 'Unsubscribe from the newsletter',
                message: 'Click the button below and we will stop sending newsletter emails to this address.',
            };
        case 'unsubscribed':
            return {
                icon: 'pi pi-info-circle',
                title: 'You have been unsubscribed',
                message: 'You will no longer receive our newsletter. You can subscribe again at any time from the bottom of any page.',
            };
        default:
            return {
                icon: 'pi pi-exclamation-triangle',
                title: 'This link is invalid or has expired',
                message: 'Please subscribe again from the form at the bottom of the page to receive a new confirmation email.',
            };
    }
});

const unsubscribe = () => {
    if (!props.unsubscribeAction) return;
    router.post(props.unsubscribeAction, {}, {
        onStart: () => (processing.value = true),
        onFinish: () => (processing.value = false),
    });
};
</script>

<template>
    <HeaderLayout>
        <InertiaHead title="Newsletter" />
        <Container>
            <div class="flex justify-center py-16 md:py-24">
                <Card class="w-full max-w-xl text-center">
                    <template #content>
                        <div class="flex flex-col items-center gap-4 px-2 py-4">
                            <i :class="[content.icon, 'text-5xl text-surface-800']" />
                            <h1 class="text-2xl font-medium m-0">{{ content.title }}</h1>
                            <p v-if="email" class="text-surface-500 m-0 break-all">{{ email }}</p>
                            <p class="text-surface-700 m-0 leading-relaxed">{{ content.message }}</p>

                            <div class="flex flex-col sm:flex-row gap-3 mt-4">
                                <Button
                                    v-if="state === 'unsubscribe_prompt'"
                                    label="Unsubscribe"
                                    severity="danger"
                                    :loading="processing"
                                    @click="unsubscribe"
                                />
                                <InertiaLink :href="route('artworks')">
                                    <Button
                                        label="Continue shopping"
                                        :outlined="state === 'unsubscribe_prompt'"
                                    />
                                </InertiaLink>
                            </div>
                        </div>
                    </template>
                </Card>
            </div>
        </Container>
    </HeaderLayout>
</template>
