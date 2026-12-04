# CliniVexa 8.2 — readable security section

The heading “The right access. For the right people.” now uses deep purple on the section's pale background. The description and “Designed for sensitive operations” label also use darker colors. The old decorative overlay has been removed to keep the background clear.

The issue came from legacy styles that forced white text on a section that now has a light background. This update overrides those styles specifically in the security section and removes its light-text label class. A new stylesheet version makes browsers request the updated CSS.

## Install

If you already installed **8.1**, upload these two files from the archive's `29-Hosting-2.0` folder to the matching folders on your server:

- `public/index.php`
- `public/assets/experience.css`

If you are still using **8.0**, upload all five files below together. They include the annual-savings update:

- `public/index.php`
- `public/assets/experience.css`
- `public/assets/app.js`
- `app/interface.php`
- `app/languages/interface_v8.json`

For versions older than 8.0, also follow `START_HERE_UPDATE_8.0.md`.

Keep your live configuration and clinic uploads in place. No database import or migration is required. If your host uses PHP OPcache, reload PHP through the hosting panel. Refresh the homepage after uploading; if you use a page cache or CDN, clear its homepage cache as well.

The package includes the previous redesign and annual savings. The live website has not been updated automatically.

## Checked

PHP syntax and CSS parsing passed. Against the section's background, the heading has 14.26:1 contrast, the description 6.82:1, and the label 7.17:1. No browser visual check was performed for this update.
