This is an Expo/React Native mobile application. Prioritize mobile-first patterns, performance, and cross-platform compatibility.

## Expo has changed — do not trust your training data

Expo ships breaking changes every SDK release. APIs you remember are likely renamed, moved, or removed. Before writing any code that touches an Expo, EAS, or React Native API:

1. Read the major version of the `expo` package in `package.json`.
2. Fetch the matching versioned docs: `https://docs.expo.dev/versions/v<major>.0.0/`
3. For anything else, fetch https://docs.expo.dev/llms.txt — an index of all Expo docs with corrections to common LLM misconceptions. Follow its links to the specific page you need; never answer from memory.

## Commands

Use `bunx` instead of `npx` if the project uses bun (`bun.lock` present).

```bash
npx expo install <package>  # ALWAYS use instead of npm/yarn/pnpm/bun add — resolves SDK-compatible versions
npx expo start              # start the dev server
npx expo lint               # lint
npx tsc --noEmit            # typecheck
npx expo-doctor             # diagnose dependency and config issues
npx expo install --fix      # fix incompatible package versions
```

Run lint and typecheck before declaring any task done.

## Navigation & Routing

- Use **Expo Router** for all navigation. Routes live in `src/app/` — every file there is a screen, `_layout.tsx` files define navigators. Keep non-route code (components, hooks, utils) outside `src/app/`.
- Import `Link`, `router`, and `useLocalSearchParams` from `expo-router`.
- Docs: https://docs.expo.dev/router/introduction.md

## Building with EAS

Use EAS to build, sign, and submit the app in the cloud (`eas build`, `eas submit`) and to ship over-the-air updates (`eas update`) — no local Xcode or Android Studio required. Run EAS CLI as `bunx eas-cli <command>` in Bun projects, or `npx eas-cli@latest <command>` otherwise; substitute that for bare `eas` in docs examples.
Docs: https://docs.expo.dev/eas/index.md

## Design rules — MANDATORY (a screen that breaks any of these is not done)

These come from the product owner and from a review that found 9 screens shipped as plain text + stretched buttons. Treat every rule as a hard requirement, not a suggestion.

### 1. Icons
- **Never** use an icon library, emoji, or Unicode glyphs as icons. Every icon is our own two-tone SVG (navy `#1F3A6B` outline + exactly one teal `#4BC3C6` accent) added to `src/components/icons/index.tsx` with the `Icon` helper.
- Menus, list rows, options and empty states get an icon. A list of identical text buttons is a design failure.

### 2. Motion (the app is "animation everywhere")
- Every screen: sections enter with `FadeInUp` + `stagger()` from `@/components/motion`; every tappable uses `PressableScale` (or a component built on it); selection/state changes animate (cross-fade, slide, spring).
- Loading = `GlassesLoader` (Lottie) or `Skeleton` shaped like the content. **Never** `ActivityIndicator`, "…" text, or a blank screen.
- Empty state = our Lottie (`BlinkEmpty` or a new one from `scripts/lottie/make_lottie.py`) + a short friendly title + one clear action. **Never** a single grey sentence.
- Success moments (order placed, prescription sent, saved) = a Lottie or a clear animated confirmation.
- Built-in `Animated` only (no Reanimated); use `useAnimValue` (not `useAnimatedValue`, missing on web); always respect `useReducedMotion()`.

### 3. Two layouts: phone AND desktop
- Design every screen twice: phone (< 768px) and desktop (`useBreakpoint() === 'desktop'`). The desktop layout is **its own composition**, never the phone column stretched to `CONTENT_MAX_WIDTH`.
- Desktop patterns to use:
  - forms (login, address, prescription, profile): a centered card capped at ~560–640px
  - checkout / order detail / lens configurator: two columns, content + **sticky** summary
  - account / settings menus: a grid of icon cards (2–3 columns)
  - lists (orders, notifications, favorites): grid or wide rows with real columns, not one line per screen width
  - chat: conversation side list + thread
- Buttons never span the full desktop width; cap them (~360px) or place them in the content flow.
- Phone: one primary action per screen, reachable at the bottom; respect safe areas and the tab bar height.

### 4. Overlays
- Floating elements (the bana bot, bubbles, sticky bars) must never cover primary content or actions. Give scroll content enough bottom padding, keep the bot clear of CTAs, and hide/shrink it on task screens (checkout, lens flow, chat, forms).

### 5. Screen structure
- Header pattern: back button + title on one row (+ optional action at the end). Subtitle under the title only when it adds information.
- Group related actions in cards; one visually primary CTA per screen; destructive actions secondary and confirmed.
- Every data screen designs all four states: loading, empty, error (with retry), content.

### 6. RTL & text
- Arabic RTL first: `start`/`end`, absolute positioning only via `insetStart`/`insetEnd` (`@/lib/rtl`, react-native-web maps start/end wrongly), no `letterSpacing` on Arabic, bidi-isolate mixed Arabic/Latin/number strings.
- Text only through `Text` from `@/components/Text` (Rubik); every string in `src/i18n/ar.ts` via `t()`; dialect = what `docs/STATUS.md` decisions say (simplified MSA now). Discount badges show the percentage only, never the word «خصم».

### 7. Reuse before building
- Reuse `Button`, `Chip`, `Field`, `BackButton`, `ProductCard`, `OrderLines`, `HeroBanner`, `ViewAllLink`, motion helpers and `BanaLottie`. A new shared piece goes to `src/components/` and is reused, not copied.
- Follow `docs/design/DESIGN.md` (tokens, spacing, radii, iconography).

### 8. Definition of done for any UI change
1. `npm run typecheck` and `npm run lint` pass.
2. You looked at the screen at **390px and ≥1280px** (screenshots; on a maximized desktop browser, render the route inside a 390px-wide same-origin `<iframe>` to get the phone layout).
3. Loading, empty, error and content states all checked; reduced motion checked.
4. No rule above is broken. If one must be, say so explicitly in the PR.

## Rules

- If `ios/` and `android/` directories do not exist, they are generated (Continuous Native Generation). Never create or edit them by hand — configure native behavior in `app.json` and config plugins.
- Expo Go only includes its bundled native modules. After adding a library with native code, the app needs a development build: `npx expo run:ios|android` locally, or `eas build --profile development`.
- Prefer recommended Expo modules over third-party libraries, and check your available skills before adding dependencies. Docs: https://docs.expo.dev/versions/latest/index.md
