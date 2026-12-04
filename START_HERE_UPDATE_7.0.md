# Clinivexa 7.0 — Professional interface update

This package updates your existing Clinivexa installation. It includes the complete application source and the interface improvements below.

## Update your existing OVH installation

1. Back up the current application files and database.
2. Open the extracted `Clinivexa-Professional-7.0` folder.
3. Upload the files in the following table to the matching folders inside `/var/www/clinivexa/`. Replace the existing files when prompted, and include all the new files.
4. Keep your current server configuration, uploads, and storage directories. The configuration included in this archive is the unchanged copy from your uploaded package; your live configuration may be newer.
5. Refresh the browser with **Ctrl + F5**. If your PHP configuration keeps old source code in OPcache, reload your existing PHP-FPM service through your usual server administration process.

**No database import or new migration is required for this interface update. Do not run `database/clinivexa_mysql.sql` on your existing database: that file is the original fresh-install schema.**

| File | Change |
| --- | --- |
| `public/index.php` | Updated workspace navigation, page layouts, patient directory and forms |
| `public/assets/professional.css` | New shared visual system and responsive layouts |
| `public/assets/professional.js` | Accessible menus, page finder, password controls, alerts and product tabs |
| `public/assets/app.js` | Updated interaction handling, safe anchor handling and pricing-toggle accessibility |
| `app/interface.php` | New presentation helpers and permission-based navigation groups |
| `app/lib.php` | Loads the new presentation helpers |
| `app/i18n.php` | Loads the new translations and caches repeated dictionary lookups |
| `app/languages/interface_v7.json` | New interface labels in Spanish, French, Italian, Greek, Arabic and Portuguese |
| `VERSION.txt` | Version 7.0 |

Upload the public and app changes together: the updated workspace uses the new helper file. Keep the server document root pointing to `/var/www/clinivexa/public`.

## What changed

- A consistent purple identity, quieter backgrounds, clearer headings and more readable controls across the clinic and platform workspaces.
- Everyday pages at the top of the sidebar, with expandable groups for scheduling, patient care, business, clinic and team, and administration. The current section opens automatically. Only section expansion preferences are saved in browser storage.
- A **Find a page** dialog, available from the sidebar, top bar, or **Ctrl + K** / **Command + K**. It searches the navigation available to the current user's role. Press **/** to focus the patient search field.
- Setup guidance now sits in a compact expandable panel after the daily metrics.
- The patient directory displays 25 records per page, preserves the search while paging, and presents each record in a stacked layout on phones.
- Patient editing separates personal details from care information, with clear required-field indicators and a Cancel action.
- Mobile navigation synchronizes focus, keyboard behavior and accessibility state. Product preview tabs support keyboard navigation.
- Password fields have Show/Hide controls. Success messages remain visible until dismissed, and errors remain visible.
- The public website has more restrained typography, consistent calls to action, simpler security cards, and product previews sized for smaller screens. Sample displays are identified as examples.
- New controls are translated across all seven supported interface languages. Arabic navigation includes right-to-left layout handling.

## Validation

- All 12 PHP source files passed syntax parsing; the edited entry point and translation file also passed the PHP runtime syntax check.
- Both JavaScript files and the new stylesheet passed syntax checks.
- 23 key pages rendered successfully in an isolated PHP 8.5 runtime with a sample database: dashboard, patients, patient form, appointments, appointment form, services, professionals, locations, rooms, forms, contracts, sales, financial dashboard, account settings, SaaS dashboard, home, login, registration, contact, demo request, password recovery, privacy and terms.
- Checks covered navigation against existing permissions for every role, patient pagination boundaries, search filtering, output escaping, clinic isolation, and the new translation dictionaries.
- Production configuration, the original database schema, payment webhook, email processing tools and uploaded assets were preserved. Runtime logs were omitted from this delivery archive.

These are isolated code and rendering checks. They do not replace browser testing, a real MySQL deployment check, or live Stripe and email delivery checks. Those integrations require your running server and accounts. No production records were modified and no messages or payment requests were sent during validation.

For a completely new installation only, use `README_FIRST_DEPLOY.md`. For the current site, follow the update steps above.
