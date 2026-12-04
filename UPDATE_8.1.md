# CliniVexa 8.1 — annual savings

Selecting Annual now reveals a large savings panel on every discounted plan, with a stronger purple treatment on the featured Professional card. Matching panels appear during sign-up. Switching back to Monthly hides the panels. The reveal respects reduced-motion preferences.

With the prices shown in your screenshots:

| Plan | Monthly | Annual | Saved per year |
| --- | ---: | ---: | ---: |
| Starter | US$59 | US$590 | **US$118** |
| Professional | US$119 | US$1,190 | **US$238** |
| Enterprise | US$249 | US$2,490 | **US$498** |

Each current plan saves approximately 16.7%, equivalent to two months free. Savings are calculated from your saved plan prices as `(monthly price × 12) − annual price`, using whole cents. The two-month badge appears only when the actual saving equals two monthly payments. Plans with no annual discount or unavailable annual billing show no savings panel. Your existing prices and billing configuration are unchanged.

Plans are ordered by monthly price on the homepage and during sign-up, putting Starter first, Professional second, and Enterprise third at the current prices. The featured badge remains on Professional.

## Update an existing 8.0 installation

Upload these five files from the `29-Hosting-2.0` folder into the corresponding folders on your server:

- `public/index.php`
- `public/assets/app.js`
- `public/assets/experience.css`
- `app/interface.php`
- `app/languages/interface_v8.json`

Upload all five together. The changed styles and script have new cache versions. Reload PHP through your hosting panel if it uses OPcache, then refresh your site and select Annual. The new labels support the existing English, Spanish, French, Italian, Greek, Arabic, and Portuguese interfaces.

This is a complete source archive; an existing 8.0 installation needs only the five files above. Keep your live configuration and clinic uploads in place. No database import or migration is required for this update. For an installation older than 8.0, also follow `START_HERE_UPDATE_8.0.md`.

## Verification

- 14 calculation cases passed, including changed prices, decimal amounts, unavailable annual billing, and plans without a discount.
- 26 JavaScript assertions passed for annual/monthly switching, savings visibility, registration availability, and trial-link billing cycles.
- Homepage and registration HTML rendered successfully with the three current plans in English and Spanish; savings, ordering, translations, and cache versions were checked.
- PHP and JavaScript syntax checks and CSS parsing passed. No live deployment or browser visual check was performed.

Optional local checks: `php tests/pricing-savings.php` and `node tests/pricing-state.cjs`.
