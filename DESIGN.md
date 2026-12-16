# IFUEL-MO Design File

The single reference for how IFUEL-MO looks. Read this before changing any UI.
Last revised: 2026-12-16.

## 1. Direction

IFUEL-MO is a tool for motorcycle riders, not a marketing site. It should feel like
**Waze, Google Maps, Grab and Maxim**: rider service apps that are used one-handed, at a glance,
often in sunlight or at night.

What those apps have in common, and what we copy:

- **Flat, solid surfaces.** No gradients, no glow, no frosted glass. A card is one color.
- **One action color.** Grab and Maxim each use a single brand color for "do something".
  Everything else is neutral gray.
- **Map-first.** The map and the numbers (fuel %, km, price) are the content. Chrome stays quiet.
- **Big numbers, small labels.** Fuel level, range and price are large and tabular; labels are
  small, sentence case, muted.
- **Motion only when it carries meaning.** GPS location pulse and loading spinners stay.
  Decorative looping or attention-grabbing animation goes.

## 2. Typography

| Role | Font | Notes |
|---|---|---|
| UI text | **IBM Plex Sans** (400, 500, 600, 700) | Loaded from Google Fonts in `index.php` and `admin.php` |
| Numbers, prices, IDs, coordinates | **IBM Plex Mono** (500, 600) | Use `.num` or `font-variant-numeric: tabular-nums` |

Rules:

- **Sentence case** for buttons and labels: "Log in", "Find stations", not "LOG IN".
- Uppercase is allowed only for tiny status tags (e.g. `LIVE`), max 11px, letter-spacing 0.04em.
- Page titles 22px/700. Card titles 15px/600. Body 14px/400. Secondary text 12–13px.

## 3. Color

Dark theme (riders use it at night, and it saves battery on OLED phones).

| Token | Value | Use |
|---|---|---|
| `--bg-body` | `#121417` | App background |
| `--bg-card` | `#1b1e23` | Cards, side menu, panels |
| `--bg-input` | `#252930` | Inputs, inner stat boxes |
| `--border-light` | `#2e333b` | All 1px borders |
| `--text-main` | `#f2f4f7` | Primary text |
| `--text-muted` | `#9aa3af` | Labels, secondary text |
| `--accent-green` | `#1fa855` | **The** action color: primary buttons, active nav, "good" states |
| `--accent-green-hover` | `#188f47` | Hover/pressed for primary |
| `--accent-blue` | `#3b82f6` | Navigation / route / information only (as Google Maps uses blue for the route) |
| Warning | `#e5a00d` | Low fuel warning, pending |
| Danger | `#e5484d` | Errors, critical fuel, delete |

Never use: purple, violet, indigo, neon cyan glows, multi-stop gradients.
`--accent-cyan` is kept only as an alias of `--accent-blue` so old markup doesn't break.

## 4. Shape and depth

- Radius: cards **12px**, buttons and inputs **10px**, chips/pills 999px.
- Shadows: none on cards in flat areas. Floating map overlays (HUD, bottom sheets) get one
  shadow: `0 2px 8px rgba(0,0,0,.35)`.
- No `backdrop-filter`. Overlays use a solid or 70%-black scrim.

## 5. Icons

- **Font Awesome 6 only.** No emoji anywhere in UI text, toasts, banners or JS strings.
- Common mapping: location `fa-location-dot`, warning `fa-triangle-exclamation`, success
  `fa-circle-check`, tip `fa-lightbulb`, price up `fa-arrow-trend-up`, price down
  `fa-arrow-trend-down`, steady `fa-minus`.

## 6. Layout

- Rider app: single column, max 480px, like a phone app even on desktop.
- Admin: sidebar + content. Data in tables and compact stat rows, not rows of three decorative cards.
- Do not build "three feature cards in a row" sections. If there are three facts, use a stat strip.

## 7. Copy

- Headline on the login screen: **"Know your fuel. Find the cheapest pump on your route."**
- Write what the thing does, in rider language. Avoid "smart", "seamless", "revolutionary",
  "AI-powered", "unlock", "elevate".
- No testimonials, no fake numbers, no stock photos. If an image is needed, use a real screenshot
  of IFUEL-MO or a real photo from the project.

## 8. Process

1. Check this file before a UI change.
2. Change the shared CSS (`FrontEnd/assets/css/style.css`, `admin.css`) before adding inline styles.
3. After a change, take screenshots into `design-screenshots/` and compare against `before/`.
