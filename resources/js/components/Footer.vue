<template>
    <!-- Αφαιρέσαμε το σκούρο bg από το main footer για να έχουμε ανοιχτόχρωμο top section -->
    <footer class="mt-auto font-light">
        
        <!-- ==========================================
             NEWSLETTER SECTION (Light Theme)
             ========================================== -->
        <div class="bg-[#f5f5f5] py-16 border-b border-gray-200 text-black">
            <Container>
                <!-- Κεντραρισμένο container με περιορισμένο πλάτος (max-w-2xl) -->
                <div class="flex flex-col items-center justify-center text-center max-w-2xl mx-auto">
                    
                    <h3 class="text-lg md:text-xl font-medium mb-6">
                        Join our community and receive our newsletter.
                    </h3>
                    
                    <!-- Φόρμα: Σε κινητά το ένα κάτω από το άλλο, σε desktop δίπλα-δίπλα -->
                    <form
                        class="flex flex-col sm:flex-row w-full gap-3 justify-center items-center mb-4"
                        novalidate
                        @submit.prevent="subscribe"
                    >
                        <label for="newsletter-email" class="sr-only">Email address</label>
                        <InputText
                            id="newsletter-email"
                            v-model="form.email"
                            type="email"
                            autocomplete="email"
                            placeholder="Enter your email"
                            :invalid="Boolean(form.errors.email)"
                            class="w-full sm:w-[400px] !rounded-full border-gray-400 px-6 py-3 text-gray-800 bg-white focus:border-black focus:ring-1 focus:ring-black"
                        />
                        <!-- Honeypot κατά των bots: κρυφό πεδίο που οι πραγματικοί χρήστες δεν βλέπουν -->
                        <input
                            v-model="form.website"
                            type="text"
                            name="website"
                            tabindex="-1"
                            autocomplete="off"
                            aria-hidden="true"
                            class="absolute -left-[9999px] w-px h-px opacity-0"
                        />
                        <Button
                            type="submit"
                            label="Sign up"
                            :loading="form.processing"
                            class="!bg-[var(--brand-accent,#171717)] !text-[var(--brand-accent-contrast,#fff)] border-none hover:!bg-[var(--brand-accent-hover,#000)] font-medium px-8 py-3 !rounded-full shrink-0"
                        />
                    </form>
                    <small v-if="form.errors.email" class="text-red-600 -mt-2 mb-2">
                        {{ form.errors.email }}
                    </small>

                    <!-- Νομικό Κείμενο (Disclaimer) -->
                    <p class="text-xs text-black font-medium mt-2">
                        By subscribing, you agree to receive our newsletter and to our
                        <Link :href="route('policy.privacy')" class="!underline">Privacy Policy</Link>.
                        You may unsubscribe at any time.
                    </p>
                    
                </div>
            </Container>
        </div>

        <!-- ==========================================
             MAIN FOOTER LINKS (Dark Theme)
             ========================================== -->
        <div class="bg-[#1a1a1a] text-gray-400 text-sm">
            <div class="py-16">
                <Container>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-12">
                        <div>
                            <h4 class="text-white font-medium text-lg mb-6 tracking-wide uppercase">{{ shop.name }}</h4>

                            <div v-if="shop.tagline" class="mb-6 text-gray-400 leading-relaxed whitespace-pre-line">{{ shop.tagline }}</div>

                            <ul class="space-y-4">
                                <li v-if="shop.contact?.email" class="flex items-center gap-3 group">
                                    <i class="pi pi-envelope text-gray-500 group-hover:text-white transition-colors"></i>
                                    <a :href="`mailto:${shop.contact.email}`"
                                        class="hover:text-white transition-colors no-underline">{{ shop.contact.email }}</a>
                                </li>
                                <li v-if="shop.contact?.phone" class="flex items-center gap-3 group">
                                    <i class="pi pi-phone text-gray-500 group-hover:text-white transition-colors"></i>
                                    <a :href="`tel:${shop.contact.phone.replace(/[^\d+]/g, '')}`"
                                        class="hover:text-white transition-colors no-underline">{{ shop.contact.phone }}</a>
                                </li>
                                <li v-if="shop.contact?.address" class="flex items-start gap-3 group">
                                    <i class="pi pi-map-marker text-gray-500 group-hover:text-white transition-colors mt-0.5"></i>
                                    <span>{{ shop.contact.address }}</span>
                                </li>
                            </ul>
                        </div>

                        <div>
                            <h4 class="text-white font-medium text-lg mb-6 tracking-wide">Information</h4>
                            <ul class="space-y-3">
                                <li>
                                    <Link :href="route('welcome')"
                                        class="hover:text-white transition-colors duration-200 no-underline block w-fit">
                                    Home
                                    </Link>
                                </li>
                                <li>
                                    <Link :href="route('collections.index')"
                                        class="hover:text-white transition-colors duration-200 no-underline block w-fit">
                                    Collections
                                    </Link>
                                </li>
                                <li>
                                    <Link :href="route('artists.overview')"
                                        class="hover:text-white transition-colors duration-200 no-underline block w-fit">
                                    Artists
                                    </Link>
                                </li>
                                <li>
                                    <Link :href="route('about')"
                                        class="hover:text-white transition-colors duration-200 no-underline block w-fit">
                                    About Us
                                    </Link>
                                </li>
                                <li>
                                    <Link :href="route('contact.index')"
                                        class="hover:text-white transition-colors duration-200 no-underline block w-fit">
                                    Contact
                                    </Link>
                                </li>
                            </ul>
                        </div>

                        <div>
                            <h4 class="text-white font-medium text-lg mb-6 tracking-wide">Customer Service</h4>
                            <ul class="space-y-3">
                                <li>
                                    <Link :href="route('policy.shipping')" class="hover:text-white transition-colors duration-200 no-underline block w-fit">
                                        Shipping Policy
                                    </Link>
                                </li>
                                <li>
                                    <Link :href="route('policy.returns')" class="hover:text-white transition-colors duration-200 no-underline block w-fit">
                                        Returns & Refunds
                                    </Link>
                                </li>
                                <li>
                                    <Link :href="route('policy.terms')" class="hover:text-white transition-colors duration-200 no-underline block w-fit">
                                        Terms of Service
                                    </Link>
                                </li>
                                <li>
                                    <Link :href="route('policy.privacy')" class="hover:text-white transition-colors duration-200 no-underline block w-fit">
                                        Privacy Policy
                                    </Link>
                                </li>
                                <li>
                                    <Link href="#" class="hover:text-white transition-colors duration-200 no-underline block w-fit">
                                        FAQ
                                    </Link>
                                </li>
                            </ul>
                        </div>

                        <div>
                            <template v-if="socialLinks.length">
                                <h4 class="text-white font-medium text-lg mb-6 tracking-wide">Follow Us</h4>
                                <div class="flex gap-4 mb-8">
                                    <a v-for="link in socialLinks" :key="link.network" :href="link.url"
                                        :aria-label="link.label" target="_blank" rel="noopener nofollow"
                                        class="w-10 h-10 flex items-center justify-center bg-[#252525] rounded-full hover:bg-white hover:text-black transition-all duration-300 no-underline group">
                                        <i :class="['pi', link.icon, 'text-lg']"></i>
                                    </a>
                                </div>
                            </template>

                            <h4 class="text-white font-medium text-lg mb-4 tracking-wide">Secure Payments</h4>
                            <div class="flex gap-3 opacity-60 grayscale hover:grayscale-0 transition-all duration-300">
                                <i class="pi pi-credit-card text-2xl hover:text-white transition-colors"></i>
                                <i class="pi pi-wallet text-2xl hover:text-white transition-colors"></i>
                                <i class="pi pi-paypal text-2xl hover:text-white transition-colors"></i>
                            </div>
                        </div>
                    </div>
                </Container>
            </div>

            <!-- COPYRIGHT BAR -->
            <div class="bg-black py-6 border-t border-gray-900">
                <Container>
                    <div class="flex flex-col md:flex-row justify-between items-center gap-4 text-xs text-gray-400">
                        <p class="font-light">&copy; {{ new Date().getFullYear() }} {{ shop.name }}. All rights reserved.</p>
                        <div class="flex gap-4">
                            <span class="hover:text-gray-400 cursor-pointer transition-colors"><a class="text-grey-400 hover:text-gray-200"
                                    href="https://www.oneplusdesign.com/">Designed & Developed by OnePlus Design.</a></span>
                        </div>
                    </div>
                </Container>
            </div>
        </div>
    </footer>
</template>

<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import Container from '@/components/Container.vue';
import InputText from 'primevue/inputtext';
import Button from 'primevue/button';
import { useShop } from '@/composables/useShop';

const { shop, socialLinks } = useShop();

const form = useForm({
    email: '',
    website: '', // honeypot
});

const subscribe = () => {
    form.post(route('newsletter.subscribe'), {
        preserveScroll: true,
        preserveState: true,
        // Μόνο τα flash μηνύματα: οι σελίδες λίστας (infinite scroll) δεν ξαναφορτώνουν τα δεδομένα τους
        only: ['flash'],
        // Καθαρίζουμε το πεδίο μόνο αν πέτυχε (όχι σε flash.error, π.χ. throttle ή αποτυχία email)
        onSuccess: (page) => {
            if (page.props.flash?.success) form.reset();
        },
    });
};
</script>

<style scoped>
/* Ensure input placeholder styling matches the design */
:deep(.p-inputtext::placeholder) {
    color: #6b7280;
}

a {
    text-decoration: none;
    color: inherit;
}
</style>