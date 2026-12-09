# bana Eyewear

> Category: Retail · Health
> Arabic-first (RTL) optics app for a Yemeni eyewear retailer: frames and lenses
> shopping, prescriptions, and chat with an optician or doctor. Mobile-first
> (iPhone + Android), same UI on web. Use for every bana screen.

## Visual Theme & Atmosphere
Calm, trustworthy, quietly elegant: medical confidence meets eyewear fashion.
Clean white space, product photography first, one navy anchor and one teal
highlight per screen. Never loud, never clinical-cold.

## Brand
- **Logo:** a navy "B" whose lower bowl is the teal left lens of a pair of
  glasses (`logo-mark.svg` in this folder). Wordmark "BANA" (bold, wide
  tracking) with "EYEWEAR" beneath (small caps, letter-spacing 0.3em).
- **Tagline (Arabic):** رؤيتك، أسلوبك
- Keep the logo on white or the lightest surface; never recolor it.

## Color Palette & Roles
- **Primary / Navy:** `#1F3A6B` — headings, primary buttons, active states, logo
- **Accent / Teal:** `#4BC3C6` — one highlight per screen: badges, selected chips, progress, lens icons
- **Background:** `#FFFFFF`
- **Surface:** `#F5F8FB` — grouped sections, input fills
- **Foreground:** `#1A2233` — body text (never pure black)
- **Muted:** `#5B6B85` — secondary text, captions, placeholders
- **Border:** `#E3E8F0`
- **Success:** `#16A34A`, **Warn:** `#D97706`, **Danger:** `#DC2626`
Do not invent other hex values; if a state needs one, use the closest token and leave a comment.

## Typography Rules
- **Arabic UI (default):** `'IBM Plex Sans Arabic', 'Noto Sans Arabic', system-ui, sans-serif`
- **Latin (brand names, SKUs, prices):** `'Montserrat', 'Inter', system-ui, sans-serif`
- Weights: 700 headings, 500 labels/buttons, 400 body
- Scale (px): 12 · 14 · 16 · 18 · 22 · 28 · 36
- Line-height: 1.7 for Arabic body, 1.3 for headings
- No letter-spacing on Arabic text (it breaks letter joining)
- Font choice is a proposal pending brand sign-off; keep it as tokens.

## Direction & Language (mandatory)
- Every artifact: `<html dir="rtl" lang="ar">`. All UI copy in Arabic.
- Use logical properties (`margin-inline-start`, `padding-inline-end`, `inset-inline-start`), never left/right.
- Icons with direction (back, next, chevrons) are mirrored in RTL.
- Numbers, prices and prescription values use Western digits (0-9) and stay LTR inside the RTL layout.
- Currency is shown with its code or symbol from the store settings (multi-currency); never hard-code one.

## Iconography (mandatory)
- **No icon libraries, ever.** No icon fonts or packages (Ionicons, @expo/vector-icons, Material, FontAwesome, Lucide, Heroicons…) and no emoji as icons — in the app and in every design.
- **Every icon is designed by us** as an SVG and kept in the shared set (`client/assets/icons/`). Reuse an existing icon before drawing a new one.
- **Two-tone, company colors only:** navy `#1F3A6B` for the main outline + exactly one teal `#4BC3C6` accent detail (a filled dot, lens, badge, or one stroke).
- Grid 24×24, stroke 1.8px, round caps and joins, 2px padding. Inactive state: muted `#5B6B85` outline, teal accent kept.
- Directional icons (back, next, chevrons) are drawn for RTL and mirrored for LTR.

## Component Stylings
- **Buttons:** 12px radius, 14px block / 20px inline padding, min height 48px. Primary = navy fill, white label. Secondary = 1px navy border. Accent CTA (rare) = teal fill, navy label.
- **Cards (product):** white, 1px border, 16px radius, square image area on `#F5F8FB`, name, brand, price (navy, 700), color dots; favorite heart top-start corner.
- **Chips / filters:** pill, 1px border; selected = teal fill 15% + teal border.
- **Inputs:** surface fill, 12px radius, 1px border, navy border on focus, label above.
- **Prescription form:** a two-row table — right eye (OD) / left eye (OS) — with columns SPH · CYL · AXIS · ADD, plus PD. Numeric, LTR, stepper or picker inputs; clear "need help? talk to an optician" link.
- **Bottom tab bar:** الرئيسية · المتجر · السلة · طلباتي · حسابي — navy active icon + label, muted inactive.
- **Medical trust:** doctor/optician badge (teal check), and a visible note on any AI suggestion that it is not a medical exam.

## Layout Principles
- Mobile-first, 16px screen padding, 8px spacing grid (8 · 12 · 16 · 24 · 32).
- Top-biased content; one primary action per screen, pinned to the bottom on checkout flows.
- Product grids: 2 columns on phone, 3–4 on tablet/web.
- Show price, availability and preparation time clearly — transparency is a brand value.

## Depth & Elevation
- **Flat:** default.
- **Raised:** bottom sheets, sticky CTA bar, modals — 0 4px 16px rgba(31,58,107,0.08).
No glassmorphism, no heavy gradients.

## Do's and Don'ts
- ✅ White space and product photos carry the design.
- ✅ One teal highlight per screen; navy for structure.
- ✅ Friendly, short Arabic copy; brand names stay in Latin.
- ❌ No pure black text, no neon, no more than three type sizes per screen.
- ❌ Never present AI frame suggestions as medical advice.
- ❌ Never mirror the logo or Latin brand names.
- ❌ Never use an icon library or icon font; never single-color or off-palette icons.

## Responsive Behavior
- **Phone < 640px:** single column, bottom tab bar.
- **Tablet 640–1023px:** 2–3 column grids, same navigation.
- **Web ≥ 1024px:** max-width 1200px, top navigation replaces the tab bar, RTL kept.

## Agent Prompt Guide
- Default template: `mobile-app` (phone frame), `dir="rtl" lang="ar"`.
- Write realistic Arabic copy (frames, lenses, brands bana / Lucile / Letchi / Blur), Western-digit prices.
- When unsure, subtract: fewer boxes, more space, one accent.
- Output is a visual reference; it will be rebuilt as Expo (React Native) screens, so prefer simple, componentizable layouts.
