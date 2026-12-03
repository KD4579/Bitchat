# 05. User interface and mobile improvements

The new interface (`themes/wondertag/custom/css/bc-ui.css`) went live for everyone on 2026-11-29. It already fixed a dozen overlaps and a floating-label bug. This chapter lists what is still open and the rules for adding to it.

## Design rules (every UI change must follow these)

1. **Only `themes/wondertag`.** Never edit `wowonder` or `sunshine`.
2. **New styles go in `bc-ui.css`**, each rule starting with `html.bcx:not(#_bcx1):not(#_bcx2)`. That ID-level specificity is deliberate: it beats the old dark-mode rules without `!important` wars. Do not add rules to the 324 KB `custom/css/style.css` or the 372 KB `stylesheet/style.css`.
3. **Use the tokens** (`--bcx-accent`, `--bcx-text`, `--bcx-card`, `--bcx-sunken`, `--bcx-line`, `--bcx-r-md`, `--bcx-grad`). No new hard-coded colours.
4. **Rollback stays instant**: the whole interface sits behind `Wo_Config bc_new_ui`. Do not add code that breaks the old look when it is 0.
5. **Test at 320, 360, 390, 414, 768, 1024, 1366 and 1920 px, dark and light, left-to-right and right-to-left.** Headless Chrome cannot go below 500 px wide; test narrow widths inside an `iframe` of the target width.
6. **Bottom sheets on phones** (at 540 px and below) for every modal, with the close control reachable by thumb and the mobile bottom bar hidden while a sheet is open (already implemented).
7. **Every new string** is English first, but written to be moved into the language table later; avoid building sentences from fragments.
8. **No new full-width libraries.** The page already loads about 700 KB of CSS before compression.

## Known open items

| # | Item | Evidence | Fix |
|---|---|---|---|
| U1 | Guest and profile pages are slow to first byte (0.5 to 1.4 s) | [T] | Nginx micro-cache for guests (ops), then reduce queries on `timeline` |
| U2 | CSS weight about 700 KB uncompressed on every page | [C] | Plan, do not rush: split critical CSS, defer the rest. Needs visual regression tests first |
| U3 | Empty modules appear in menus (events, jobs, movies, games, offers, marketplace, funding) | [D] | Hide via one admin screen (chapter 4) |
| U4 | Feed is almost all bot posts with no label | [D] | "Bot" chip on posts and profiles; cap in feed (T14) |
| U5 | Wallet shows one number; users cannot tell pending from available | [C] | Two-line balance with explanations (D5) |
| U6 | Install popup flashes for 5 seconds | [C] | Replace with a dismissible banner shown after the user's second visit |
| U7 | Hard-coded English in newer Bitchat widgets (boost, race, nearby, install) | [C] | Move to the language table in phase 2 |
| U8 | Verify real-device behaviour of the 12 overlap fixes | [U] | Owner tests on one Android and one iPhone; log results in the repo |
| U9 | Contrast of white text on the orange to pink gradient may fall under 4.5:1 | [U] | Measure; darken the gradient start for text uses |
| U10 | Tap targets under 44 px in dense menus | [U] | Audit post menu, chat header, composer toolbar |

## Information architecture for mobile

Bottom bar (already exists as `#bc-mobile-nav`): **Home, Discover, Create, Alerts, Me.**

| Slot | Today | Target |
|---|---|---|
| Home | Ranked feed with tabs (For You, Trading, Creators, Following) | Keep tabs. Add a topic chip row under the tabs (C1) |
| Discover | Mixed explore pages | Topics, trending cashtags, creators to follow, communities (C1, B1, C2) |
| Create | Composer | Composer sheet with post types: Post, Analysis, Question (B2, B4) |
| Alerts | Notifications list | Group by type; settings link; no system spam (E2) |
| Me | Profile and menu | Wallet (pending/available), creator studio entry, settings |

## Component list to build

| Component | Used by | Notes |
|---|---|---|
| Topic picker (chips, 3 to 8) | C1 onboarding | One screen, skippable, saved server-side |
| Starter-follow list | C1 | Real people only, pre-ticked, one tap "Follow all" |
| Post card variants: **Analysis** (asset, view, timeframe, risk) and **Question** (bounty badge) | B2, B4 | Same card frame; disclosure line always visible |
| Cashtag pill and asset header | B1 | Live price from `Bc_GetTrdcPriceInfo` and the market feed |
| "Bot", "Verified human", "Creator" badges | E1, A1 | One icon set; tooltip text |
| Wallet card (available, pending, next release date) | D5 | Pending explained in one sentence |
| Empty state with one action | everywhere | Example: empty nearby list offers "Invite friends" (done) |
| Studio charts | A2 | Lightweight inline SVG; no chart library |

## Performance budgets (enforced in CI where possible)

| Metric | Budget |
|---|---|
| Largest Contentful Paint, mid-range Android on 4G | 2.5 s or less |
| Cumulative Layout Shift | under 0.1 |
| JavaScript on first load, compressed | 300 KB or less |
| New CSS per feature, compressed | 8 KB or less |
| Server time to first byte, cached guest page | 300 ms or less |

Add a tiny real-user monitoring beacon (web-vitals measurements posted to `xhr/bc_rum.php`, sampled at 5%) so budgets are measured on real devices, not assumed.

## App and installation (all devices)

| Device | Status now | Next |
|---|---|---|
| Android | App 1.0.4 published and "Add to Home Screen" [T build; U on device] | Test on 3 devices; replace in-app Google sign-in with a system-browser flow (Google refuses embedded web views [U]); add `/.well-known/assetlinks.json` so links open in the app; Google Play release (new target Android version required; closed test first) |
| iPhone, iPad | Home Screen via Safari | Polish: splash screens and icons for each size; **no App Store app yet**: Apple frequently rejects apps that only wrap a website, so wait for native value (push, wallet) |
| Windows, Linux, Chromebook | Install from Chrome or Edge (manifest fixed) | Optional Microsoft Store package with PWABuilder |
| Mac | Safari "Add to Dock" or Chrome install | None |
| Tablets | Same as phones | Two-column layout for the feed at 768 px and above (test) |

## Acceptance for any UI task

Screenshots at 360 and 1366 px in dark mode attached to the pull request; keyboard focus visible; no horizontal scroll; no new request over 50 KB; works with `bc_new_ui = 0`.
