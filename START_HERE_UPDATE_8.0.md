# CliniVexa 8.0 — website and workspace redesign

This package updates the existing PHP application. It keeps the existing database, routes, configuration format, billing integration, email tools, and upload locations. No new database migration is required by the 8.0 changes.

## Updating your existing server

1. Back up your current application and database using your usual server backup process.
2. Upload the changed application files listed below, keeping their folder structure.
3. Keep the live `app/config.local.php`, `app/storage/`, and `app/uploads/` on your server. They hold server settings and clinic files. Do not overwrite them with the copies or empty folders in an update archive.
4. If PHP OPcache is enabled, reload your PHP-FPM service through your hosting panel or your normal deployment process. Refresh the site so the versioned CSS and JavaScript are loaded.
5. Check the homepage and sign in as a clinic owner and a staff member. Open Appointments, a patient record, a form, an invoice, and My Account. Check the menu on a phone as well.
6. On your staging server, complete one test appointment and exercise the configured billing and email workflows before releasing the update to your users.

**Do not import `database/clinivexa_mysql.sql` into an existing installation.** That file contains the original fresh-install schema and drop statements. For an existing version 7.0 server, this update requires application files only. Existing legacy startup migrations remain as supplied; they can still run on older installations that have not previously applied them.

### Changed application files

- `public/index.php`
- `public/assets/app.js`
- `public/assets/professional.js`
- `public/assets/experience.css` — new shared visual system
- `public/assets/experience.js` — new progressive interactions
- `app/lib.php`
- `app/interface.php`
- `app/scheduling.php` — new read-only scheduling filters
- `app/i18n.php`
- `app/languages/interface_v8.json` — new translations

Upload all ten files together. Keep the existing stylesheets and brand images: the new visual system builds on the existing page-specific components.

## Where to look first

- Website: the new product-led introduction, feature cards, workflow tabs, international section, pricing, demo/contact pages, and registration.
- Dashboard: persistent light sidebar, consistent top bar, Create menu, and clearer daily metrics.
- Detail pages: breadcrumb navigation and an active parent section in the sidebar.
- Appointments: search, professional/location/status filters, explicit status update buttons, and filters retained across dates and updates.
- Patient experience: booking, portal, forms, and contract pages share the new theme.

`RELEASE_NOTES_8.0.md` describes the fixes and validation. `FEATURE_REVIEW.md` separates existing functionality from larger competitive roadmap items.

## Optional regression checks

From the application folder:

```bash
php tests/permissions_and_schedule.php
node tests/pricing-state.cjs
```

The PHP checks do not connect to the configured production database. Schedule-query checks use an isolated in-memory SQLite database when the SQLite PDO driver is available; otherwise that portion is explicitly skipped. Node is needed only for the optional JavaScript check, not to run CliniVexa.

## Rollback

Restore the backed-up application files and refresh/reload PHP as usual. This release does not add or modify database tables, so its source changes do not require a database rollback. Keep clinic uploads and configuration in place.
