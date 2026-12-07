import { definePreset, palette, usePreset } from '@primeuix/themes';
import customThemePreset from '@/theme/noir-preset';

/**
 * The noir preset, or, when the shop has an accent colour (the shared "shop" prop,
 * App\Services\ShopBranding), that colour as PrimeVue's primary colour.
 */
export function themePreset(shop) {
    if (!shop?.primary_color) return customThemePreset;

    const contrast = shop.primary_contrast || '#ffffff';

    return definePreset(customThemePreset, {
        semantic: {
            primary: palette(shop.primary_color),
            colorScheme: {
                light: {
                    primary: {
                        color: '{primary.500}',
                        inverseColor: contrast,
                        hoverColor: '{primary.600}',
                        activeColor: '{primary.700}',
                    },
                    highlight: {
                        background: '{primary.500}',
                        focusBackground: '{primary.600}',
                        color: contrast,
                        focusColor: contrast,
                    },
                },
            },
        },
    });
}

/**
 * Apply a changed accent colour and fonts without a reload: the PrimeVue preset and the
 * --brand-accent* / --shop-font-* variables that app.blade.php sets (an inline "initial" makes
 * var() use its fallback again).
 */
export function applyShopTheme(shop) {
    usePreset(themePreset(shop));

    const style = document.documentElement.style;
    style.setProperty('--brand-accent', shop?.primary_color || 'initial');
    style.setProperty('--brand-accent-hover', shop?.primary_hover || 'initial');
    style.setProperty('--brand-accent-contrast', shop?.primary_contrast || 'initial');

    applyShopFonts(shop);
}

/** Load the shop's font stylesheet (the <link id="shop-fonts"> in app.blade.php) and use its fonts. */
export function applyShopFonts(shop) {
    const fonts = shop?.fonts;
    if (!fonts) return;

    const link = document.getElementById('shop-fonts');
    if (link && fonts.stylesheet && link.getAttribute('href') !== fonts.stylesheet) {
        link.setAttribute('href', fonts.stylesheet);
    }

    const style = document.documentElement.style;
    style.setProperty('--shop-font-body', fonts.custom ? fonts.body : 'initial');
    style.setProperty('--shop-font-heading', fonts.custom ? fonts.heading : 'initial');
}
