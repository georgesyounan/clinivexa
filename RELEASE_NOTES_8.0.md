# CliniVexa 8.0 release notes

## Design and navigation

A coordinated white, ink and violet interface now covers the public website, the clinic workspace, the platform workspace, authentication and patient self-service pages. The application remains PHP with its existing MySQL/MariaDB architecture; no frontend framework or package installation is required.

The homepage has a new introduction and a large product preview, with sample data explicitly identified. Feature cards, product tabs, security, pricing, regional support and the final call to action use a consistent hierarchy. Contact, demo requests, registration, legal pages and login receive the same visual treatment.

All 51 authenticated routes use the shared sidebar and top bar, including forms, clinical details, invoices, receipts and platform administration. Menu groups start expanded and remember expansion choices. Detail routes identify their parent section, display breadcrumbs, and use meaningful page titles. Unknown routes show a 404 page inside the workspace. An account link and a permission-aware Create menu are available throughout the workspace.

Motion includes short page entrances, section reveals, product-tab transitions and hover feedback. Reduced-motion preferences are respected. Content remains visible if animation support is unavailable. Responsive layouts, keyboard-scrollable tables, mobile menu focus handling and no-JavaScript navigation fallbacks are included. New interface copy adds 73 messages in Spanish, French, Italian, Greek, Arabic and Portuguese, alongside English and the existing dictionaries.

## Workflow improvements and fixes

1. **Platform permissions:** clinic owners and administrators previously inherited `saas.manage` through their wildcard clinic role. Platform permissions now require the `super_admin` role, including direct URL and action checks.
2. **Dashboard permissions:** roles without appointment access no longer receive appointment names, details or scheduling links on their overview. Their dashboard shows permitted tools instead. Patient/professional metrics follow the corresponding viewing permissions.
3. **Appointment search and filters:** search by patient, service or professional; filter by professional, location and status. Queries bind user input and scope each joined record to the current clinic. Literal `%` and `_` characters are treated as search text.
4. **Date handling:** impossible dates are rejected during filter normalization. Day queries use start-inclusive/end-exclusive time ranges. Filters survive date navigation and status updates; saving an appointment returns to its scheduled date.
5. **Explicit status updates:** changing a status selection does not immediately submit it. The Update button makes the action deliberate.
6. **Outstanding balances:** the overview now includes refunded amounts when calculating outstanding balances, consistently with net payments.
7. **Annual billing display:** the public site no longer invents an annual amount when a plan has none. Registration marks unsupported annual options unavailable, selects an available plan when appropriate, and prevents zero-price annual displays. Server-side billing validation is preserved.
8. **Clipboard feedback:** booking, contract and billing links display success only after copying succeeds. If the browser cannot copy, the field is selected with an instruction to copy manually.
9. **Navigation details:** error pages no longer inherit the My Account title. My Account is included in the page finder. Create actions respect role permissions. Missing form exits receive a Cancel link to the parent page.
10. **Public pricing state:** switching billing cycles replaces the URL parameter, and the initial billing note matches the monthly selection.

## Validation performed

- All 14 PHP files passed PHP 8.5 syntax checks.
- All three JavaScript assets passed syntax checks; the new CSS parsed without errors.
- 198 permission and schedule assertions passed, including all ten role definitions, navigation/action visibility, impossible dates, literal wildcard search, bound search input, clinic isolation and day/week boundaries.
- 13 registration pricing-state assertions passed using synthetic controls and the actual application script.
- 75 server-rendered page cases passed in an isolated PHP 8.5 environment with a synthetic SQLite fixture. This covered all 51 authenticated routes, 16 public pages/states, three valid patient self-service states and five additional staff-role dashboards.
- Static output checks found no missing local assets, duplicate IDs, missing shared menus, or unknown internal page links in those 75 documents.
- A synthetic refunded-payment case confirmed the overview shows the remaining balance.
- Original configuration, database SQL, deployment configuration, brand assets, webhook and email tools were preserved.

### Limits of these checks

SQLite fixtures exercise PHP rendering and query behavior with a small compatibility adapter; they are not a MySQL/MariaDB integration test. The tests do not exercise every POST workflow, production-scale records or concurrent bookings. Browser/visual testing was not performed. Live Stripe, Postmark, cron processing, uploads and payment flows were not exercised. No deployment was performed, no production database was accessed, and no emails or payment requests were sent.

The redesign is ready for staging review. It is not a certification of security, legal compliance, clinical suitability or complete feature parity with other products.
