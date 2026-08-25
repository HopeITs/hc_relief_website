<style>
    @font-face {
        font-family: 'Somar Sans';
        src: url('/fonts/somar-sans/SomarSans-Regular.woff2') format('woff2');
        font-weight: 400;
        font-style: normal;
        font-display: swap;
    }

    @font-face {
        font-family: 'Somar Sans';
        src: url('/fonts/somar-sans/SomarSans-Medium.woff2') format('woff2');
        font-weight: 500;
        font-style: normal;
        font-display: swap;
    }

    @font-face {
        font-family: 'Somar Sans';
        src: url('/fonts/somar-sans/SomarSans-SemiBold.woff2') format('woff2');
        font-weight: 600;
        font-style: normal;
        font-display: swap;
    }

    @font-face {
        font-family: 'Somar Sans';
        src: url('/fonts/somar-sans/SomarSans-Bold.woff2') format('woff2');
        font-weight: 700;
        font-style: normal;
        font-display: swap;
    }

    :root {
        /* CHC brand tokens */
        --hc-red: #c2151c;
        --hc-gray-900: #2f3033;

        /* Route Filament's font var to the self-hosted family (with graceful fallback). */
        --font-family: 'Somar Sans', ui-sans-serif, system-ui, 'Segoe UI', Arial, sans-serif;
    }

    /* Apply the family app-wide; fallback stack keeps text readable until fonts load. */
    .fi-body,
    .fi-body [class*='fi-'] {
        font-family: var(--font-family);
    }

    /* Strong text uses brand near-black, never pure #000. */
    .fi-body {
        color: var(--hc-gray-900);
    }

    /* Comfortable line-height for long Arabic text. */
    .fi-body {
        line-height: 1.6;
    }

    /* Section headers read as brand-red emphasis (accent, not full-bleed red). */
    .fi-section-header-heading {
        color: var(--hc-red);
    }

    /* Keep Arabic (not Indian) numerals when rendering Arabic locale. */
    :lang(ar) {
        font-feature-settings: 'ss01' off;
    }

    /* Insurance: pin the interactive primary shades to the EXACT brand red, so buttons,
       toggles, checkboxes and radios can never render as a lightened rose/salmon —
       regardless of how the color ramp is generated or cached. */
    :root,
    .fi-body {
        --primary-500: #c2151c;
        --primary-600: #c2151c;
    }

    .fi-toggle.fi-color {
        background-color: #c2151c !important;
    }

    .fi-checkbox-input:checked,
    .fi-radio-input:checked {
        background-color: #c2151c !important;
    }
</style>
