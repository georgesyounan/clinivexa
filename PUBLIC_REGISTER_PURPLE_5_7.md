# Clinivexa 5.7 — Public Register Button Fix

- Restores the purple background and white text for the Register CTA in the public website header.
- Loads a dedicated public-only stylesheet after the existing public styles to prevent stale/overriding rules.
- Adds a unique cache-busting version to force browsers/CDNs to fetch the fix.
- Dashboard styles are not changed.
- `app/config.php` and `app/config.local.php` are not changed.
