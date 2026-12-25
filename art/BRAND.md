# Paperwing: brand sheet

A Codeboiler plugin for WooCommerce. Every file here is drawn by `art/src/gen.py` (fonttools outlines the type to paths;
`art/src/render.sh` renders with headless Chrome). The Pro add-on uses the same mark.

## The mark
An invoice page with three cut text lines and, beside it, a wing made of three paper strips rising at 30 degrees.
Built from straight lines only: rectangles and parallelograms, angles 0, 30 and 90 degrees. No paper plane, no
arrow, no wallet, no EU stars or flags. Reads at 32 px; at 16 px the wing merges into one yellow shape beside the page.

| File | Use |
|---|---|
| `icon.png` (512) | GitHub, codeboiler.io, Pro add-on. Small icons are downscaled from it |
| `icon-256x256.png`, `icon-128x128.png` | wordpress.org `assets/` icons |
| `banner-1544x500.png`, `banner-772x250.png` | wordpress.org `assets/` header (772 laid out on its own) |
| `icon-dark.png` / `icon-light.png` | 512 mark on green / on white |
| `banner-light.png` / `banner-dark.png` | README header, 1280x400 |
| `social-preview.png` | GitHub social preview, 1280x640 |
| `src/logo.svg` | One-colour master (green) |
| `src/logo-colour.svg`, `src/logo-reversed.svg`, `src/icon.svg` | Colour, on green, app tile |
| `src/lockup.svg`, `src/lockup-pro.svg` | Mark with wordmark |

## Colours
| Role | Hex |
|---|---|
| Ground, page on light | `#003D2E` deep green |
| Wing | `#FFE600` yellow, always solid; on white it gets a 5-unit green edge |
| Page on dark | `#FFFFFF` |
| Ink on light | `#0B1F19` |
| Muted on dark / on light | `#CFE3DB` / `#2E4A40` |

No brown, tan, maroon or muted orange/red; no translucent warm fills; no gradients or shadows.

## Type
Work Sans Bold (name) and Regular (tagline, maker line), SIL Open Font License, files and licence in `src/fonts/`.
The brief names Space Grotesk; it isn't on this machine and is on our AI-look avoid list, so Work Sans stands in.
To switch, put the OFL files in `src/fonts/` and set `FONT` in `gen.py`.

## Maker
"Codeboiler" appears only as a small maker's line. Never the founder's name. No WooCommerce, WordPress or EU marks.
