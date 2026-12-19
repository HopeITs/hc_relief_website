# Micro Projects icons (MP)

Same design as Relief (RE): white family emblem from the official Hope Center logo on top, a band with the program letters below.
Colors are brand-guideline only: Micro = `#BE1F24` red, dark mode canvas `#232324`.

| File | Use |
|---|---|
| `favicon.svg` | Browser tab icon. Follows the browser's light/dark scheme. Small-size layout (bigger letters). |
| `favicon.ico` | Fallback tab icon (16/32/48). |
| `icon-192.png`, `icon-512.png`, `icon-maskable-512.png` | Web manifest icons (`maskable` keeps content inside the safe zone). |
| `apple-touch-icon.png` | iOS home screen (180px, full square, iOS rounds it). |
| `app-icon.ico` | Windows desktop icon (16 to 256). |
| `app-icon-light-1024.png`, `app-icon-dark-1024.png` | Master artwork for stores / installers. |
| `icon-light.svg`, `icon-dark.svg` | Vector masters. |

Copy these into the Micro web app's public folder and point `<link rel="icon">`, the manifest and `apple-touch-icon` at them (add `?v=2` to bust the favicon cache).
Regenerate both sets with `node tools/brand-icons/make.mjs` (needs Microsoft Edge installed). Source logo: `tools/brand-icons/hope-center-white.svg` (official file from the hc-ui-ux brand skill).
