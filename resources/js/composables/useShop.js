import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

// Social networks a shop can link to (App\Services\ShopBranding::SOCIAL_NETWORKS).
const NETWORKS = {
    facebook: { label: 'Facebook', icon: 'pi-facebook' },
    instagram: { label: 'Instagram', icon: 'pi-instagram' },
    linkedin: { label: 'LinkedIn', icon: 'pi-linkedin' },
    pinterest: { label: 'Pinterest', icon: 'pi-pinterest' },
};

/**
 * The current shop's branding (the shared "shop" prop) and its social links, only those set.
 */
export function useShop() {
    const page = usePage();

    const shop = computed(() => page.props.shop ?? {});

    const socialLinks = computed(() =>
        Object.entries(shop.value.social ?? {})
            .filter(([network, url]) => url && NETWORKS[network])
            .map(([network, url]) => ({ network, url, ...NETWORKS[network] }))
    );

    return { shop, socialLinks };
}
