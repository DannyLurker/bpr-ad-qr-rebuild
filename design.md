# Design System — BPR Agra Dhana

Derived from the official logo (interlocking "AD" rings, "BANK PEREKONOMIAN RAKYAT" wordmark, "AGRA DHANA" name). Hex values are visual estimates from the logo image; verify against the original vector/brand file if one exists.

---

## 1. Brand Character

- **Personality:** Trustworthy, established, warm, community-oriented (a _rakyat_ / people's bank, not a cold corporate bank).
- **Visual idea:** Two interlocking circles (A + D) signify partnership and continuity. Gold conveys prosperity, red conveys authority and stability.
- **Tone of UI:** Clean white canvas, strong red headings, gold/orange used as accent and gradient highlights.

---

## 2. Logo

| Part   | Description                                                                                                                                                                     |
| ------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Symbol | Two interlocking circles with curved inner "squircle" frames. Gold-to-orange gradient stroke. Red calligraphic italic **A** (left) and **D** (right) with soft grey drop shadow |
| Line 1 | `BANK PEREKONOMIAN RAKYAT`: wide-tracked bold caps, gold-to-orange gradient                                                                                                     |
| Line 2 | `AGRA DHANA`: very heavy bold caps, solid red                                                                                                                                   |
| Layout | Centered stack: symbol → line 1 → line 2                                                                                                                                        |

### Usage rules

- Always on a **white or very light** background. The gold gradient loses contrast on dark or saturated colors.
- Clear space: at least the height of the letter "A" in the symbol on all sides.
- Minimum width: **30 mm** in print, **120 px** on screen. Below that, use the symbol only.
- Do not recolor, stretch, rotate, or remove the gradient/shadow.
- For one-color use (fax, stamps, photocopies), use solid red `#C8000A`, or solid black.

---

## 3. Color Palette

### Primary

| Token            | Hex       | Use                                                                     |
| ---------------- | --------- | ----------------------------------------------------------------------- |
| `brand-red`      | `#C8000A` | Primary brand color: titles, table headers, key labels, primary buttons |
| `brand-red-dark` | `#9E0008` | Hover/pressed states, borders on red surfaces                           |
| `brand-gold`     | `#E6B800` | Gradient start, accents, dividers                                       |
| `brand-orange`   | `#FF8A00` | Gradient end, highlights, secondary buttons                             |

### Gradient

```css
--brand-gradient: linear-gradient(180deg, #e6b800 0%, #ff8a00 100%);
```

Use for: decorative rules, section accents, badges, large display text only. Never for body text (low contrast).

### Neutrals

| Token      | Hex       | Use                       |
| ---------- | --------- | ------------------------- |
| `white`    | `#FFFFFF` | Page background           |
| `gray-50`  | `#F9FAFB` | Subtle panels, zebra rows |
| `gray-200` | `#E5E7EB` | Borders, dividers         |
| `gray-500` | `#6B7280` | Secondary text            |
| `gray-900` | `#111827` | Body text                 |

### Semantic

| Token     | Hex       | Use                                                           |
| --------- | --------- | ------------------------------------------------------------- |
| `success` | `#15803D` | Approved, completed                                           |
| `warning` | `#D97706` | Pending                                                       |
| `danger`  | `#B91C1C` | Errors (keep distinct from brand red by pairing with an icon) |
| `info`    | `#1D4ED8` | Informational                                                 |

### Accessibility

- `brand-red` on white: ~6.5:1, passes WCAG AA for all text sizes.
- `brand-gold` / `brand-orange` on white: **fails** for text. Use only for non-text accents or large decorative type.
- Text on `brand-red` backgrounds must be white.

---

## 4. Typography

The logo uses three type styles. Recommended web/print equivalents:

| Role              | Logo style                               | Recommended font                                          | Fallback                |
| ----------------- | ---------------------------------------- | --------------------------------------------------------- | ----------------------- |
| Display / Name    | Ultra-bold grotesque caps (`AGRA DHANA`) | **Archivo Black** or Montserrat 800                       | Arial Black, sans-serif |
| Tagline / Labels  | Wide-tracked bold geometric caps         | **Montserrat** 700, letter-spacing `0.15em`               | Helvetica, Arial        |
| Monogram accent   | Calligraphic italic (`A` `D`)            | Use the logo asset only. Do not set UI text in this style | n/a                     |
| Body / UI         | n/a                                      | **Inter** or Montserrat 400/500                           | system-ui, sans-serif   |
| Numbers (amounts) | n/a                                      | Inter with `font-variant-numeric: tabular-nums`           | monospace               |

### Scale

| Token        | Size | Weight                            | Use                              |
| ------------ | ---- | --------------------------------- | -------------------------------- |
| `display`    | 32px | 800                               | Page title                       |
| `h1`         | 24px | 700                               | Section title                    |
| `h2`         | 18px | 700                               | Sub-section                      |
| `body`       | 14px | 400                               | Default text                     |
| `caption`    | 12px | 500                               | Labels, hints                    |
| `label-caps` | 11px | 700, tracking `0.15em`, uppercase | Form field labels, table headers |

For print forms (bilyet / bukti setoran), use **pt** units: body 8–9pt, labels 6.5–7pt, title 11–12pt.

---

## 5. Spacing, Radius, Elevation

- **Spacing scale (px):** 4, 8, 12, 16, 24, 32, 48
- **Radius:** `sm` 4px (inputs), `md` 8px (cards, buttons), `full` for badges and the circular motif
- **Borders:** 1px `gray-200` by default; 2px `brand-red` for emphasis
- **Shadow:** `0 1px 2px rgba(0,0,0,0.06)` for cards. Keep shadows subtle and neutral grey, echoing the soft grey shadow on the "AD" letters.

---

## 6. Components

### Buttons

| Variant   | Background         | Text              | Border          |
| --------- | ------------------ | ----------------- | --------------- |
| Primary   | `brand-red`        | white             | none            |
| Secondary | white              | `brand-red`       | 1px `brand-red` |
| Accent    | `--brand-gradient` | `gray-900` (bold) | none            |
| Ghost     | transparent        | `brand-red`       | none            |

Hover: primary → `brand-red-dark`. Focus ring: 2px `brand-orange` with 2px offset.

### Form fields

- White background, 1px `gray-200` border, 4px radius.
- Label: `label-caps` in `gray-500`.
- Focus: border `brand-red`, ring `rgba(200,0,10,0.2)`.
- Error: border `danger` with message below, never color alone.

### Tables

- Header row: `brand-red` background, white `label-caps` text.
- Rows: white / `gray-50` zebra, 1px `gray-200` row dividers.
- Amount columns right-aligned, tabular numerals.

### Cards / panels

- White, 1px `gray-200`, 8px radius. Optional 3px top border in `--brand-gradient` for featured panels.

---

## 7. Document / Print Layout (Bilyet & Bukti Setoran)

Shared rules for PDF templates so every slip looks like the same family.

- **Header:** logo left (height ~12–14 mm on A4, ~9–10 mm on bilyet 175×75 mm), document title right in `brand-red`, caps, tracked.
- **Divider under header:** 1.5pt line, gold→orange gradient (or solid `brand-orange` where gradients are unsupported by the PDF renderer).
- **Field rows:** label in caps `gray-500`, value in `gray-900`, bottom border 0.5pt `gray-200` or dotted for hand-written fields.
- **Amount box:** 1pt `brand-red` border, bold tabular numerals, "Terbilang" (amount in words) below in italic.
- **Signature blocks:** Equal-width columns, label above, line below, role caption in `caption` size.
- **Footer:** bank address / contact in `gray-500` 6.5pt, centered.
- **Margins:** A4 → 15mm; Bilyet 175×75mm → 6mm.
- **Colour fallback:** For black-and-white printing, ensure all information remains legible without color (use borders and bold weight, not color, to carry meaning).

### Blade partial structure (suggested)

```
resources/views/pdf/
├── layouts/base.blade.php        # page size, fonts, CSS variables
├── partials/header.blade.php     # logo + title
├── partials/styles.blade.php     # tokens below
├── partials/signature.blade.php
├── bilyet/deposit.blade.php
├── bilyet/withdraw.blade.php
└── bukti-setoran.blade.php
```

---

## 8. Design Tokens

### CSS variables

```css
:root {
    --brand-red: #c8000a;
    --brand-red-dark: #9e0008;
    --brand-gold: #e6b800;
    --brand-orange: #ff8a00;
    --brand-gradient: linear-gradient(180deg, #e6b800 0%, #ff8a00 100%);

    --gray-50: #f9fafb;
    --gray-200: #e5e7eb;
    --gray-500: #6b7280;
    --gray-900: #111827;

    --font-display: "Archivo Black", "Arial Black", sans-serif;
    --font-sans: "Inter", "Montserrat", system-ui, sans-serif;

    --radius-sm: 4px;
    --radius-md: 8px;
}
```

### Tailwind config

```ts
// tailwind.config.ts
export default {
    theme: {
        extend: {
            colors: {
                brand: {
                    red: "#C8000A",
                    "red-dark": "#9E0008",
                    gold: "#E6B800",
                    orange: "#FF8A00",
                },
            },
            backgroundImage: {
                "brand-gradient":
                    "linear-gradient(180deg, #E6B800 0%, #FF8A00 100%)",
            },
            fontFamily: {
                display: ['"Archivo Black"', '"Arial Black"', "sans-serif"],
                sans: ["Inter", "Montserrat", "system-ui", "sans-serif"],
            },
        },
    },
};
```

> **PDF note (dompdf / Snappy):** gradients and web fonts are unreliable in some renderers. Prefer solid `brand-orange` for rules and embed fonts explicitly. Test the red on a real print proof, since CMYK conversion often dulls saturated red.

---

## 9. Do / Don't

**Do**

- Lead with red for hierarchy; use gold/orange sparingly as an accent.
- Keep generous white space around the logo.
- Keep amounts and IDs in tabular numerals.

**Don't**

- Put the full-color logo on dark or red backgrounds.
- Use the gradient for small text.
- Mix in additional accent hues (blue/green) outside the semantic set.
- Set body copy in the logo's calligraphic or ultra-bold styles.
