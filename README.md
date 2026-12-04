# CliniVexa

CliniVexa 8.0 — Website and workspace redesign
Live source: `/var/www/clinivexa` on the OVH VPS, cloned 2026-12-04.

CliniVexa is a PHP / MariaDB clinic workspace and public website: appointments, online booking, patients, consultations, consent forms, invoices, payments, and platform administration for clinics. The public site, clinic workspace, platform workspace, authentication, and patient self-service pages share a coordinated white, ink and violet interface. No frontend framework or package installation is required.

See `RELEASE_NOTES_8.0.md` for the 8.0 fixes and validation, `START_HERE_UPDATE_8.0.md` for updating an existing 7.0 server, and `README_FIRST_DEPLOY.md` for a fresh installation.

## Project structure

Only `/public` is exposed to the web.

```text
.
├── app/                 PRIVATE application code
│   ├── config.example.php        Safe defaults — copy to config.php
│   ├── config.local.example.php  Secrets template — copy to config.local.php
│   ├── lib.php
│   ├── i18n.php
│   ├── interface.php
│   ├── international.php
│   ├── scheduling.php
│   ├── mfa.php
│   ├── languages/       Interface dictionaries (en, es, fr, it, el, ar, pt)
│   ├── storage/         PRIVATE logs (empty in Git, see .gitkeep)
│   └── uploads/         PRIVATE clinical files (empty in Git, see .gitkeep)
├── public/              NGINX DOCUMENT ROOT
│   ├── index.php
│   ├── stripe_webhook.php
│   └── assets/
├── database/
│   ├── clinivexa_mysql.sql       Fresh-install schema + seed plans/settings.
│   │                             No demo clinic, no default passwords.
│   │                             Do NOT run over an existing database.
│   └── migrations/
├── deploy/
│   ├── nginx-clinivexa.conf
│   ├── 99-clinivexa.ini
│   ├── clinivexa-email-queue.cron
│   ├── install-email-automation.sh
│   └── permissions.sh
├── tests/
└── tools/
    └── create_super_admin.php
```

Update notes for individual releases are kept as `*.md` files at the repo root (for example `UPDATE_8.1.md`, `UPDATE_8.2.md`, `FEATURE_REVIEW.md`, `QA_PRODUCTION.md`).

## Setup — fresh install

Prepared for:

- Domain: `clinivexa.com`
- Server: OVH VPS, Ubuntu 26.04 LTS
- Web server: Nginx
- PHP: 8.5 FPM
- Database: MariaDB (`clinivexa`)
- Application DB user: `clinivexa_app`

1. Upload the contents of this repo to `/var/www/clinivexa/`. Do not put the whole repo inside `/var/www/clinivexa/public`.

2. Configure private secrets — never commit them:
   ```bash
   cp app/config.example.php app/config.php
   cp app/config.local.example.php app/config.local.php
   # Edit app/config.local.php with the real MariaDB password,
   # Stripe keys, and Postmark token.
   ```
   Start with Stripe TEST keys. Add LIVE keys only after the full registration / trial / webhook flow works over HTTPS. Keep Postmark off until `clinivexa.com` is verified in Postmark.

3. Import the fresh production database (fresh install only):
   ```bash
   sudo mariadb < /var/www/clinivexa/database/clinivexa_mysql.sql
   ```
   WARNING: this SQL drops/recreates CliniVexa tables. Do not run it over a real production database.

4. Apply safe file permissions:
   ```bash
   bash /var/www/clinivexa/deploy/permissions.sh
   ```

5. Install Nginx and PHP overrides:
   ```bash
   sudo cp /var/www/clinivexa/deploy/nginx-clinivexa.conf /etc/nginx/sites-available/clinivexa
   sudo ln -sfn /etc/nginx/sites-available/clinivexa /etc/nginx/sites-enabled/clinivexa
   sudo rm -f /etc/nginx/sites-enabled/default
   sudo nginx -t
   sudo systemctl reload nginx
   sudo cp /var/www/clinivexa/deploy/99-clinivexa.ini /etc/php/8.5/fpm/conf.d/99-clinivexa.ini
   sudo systemctl restart php8.5-fpm
   ```

6. Create the first Super Admin (asks for the password interactively):
   ```bash
   php /var/www/clinivexa/tools/create_super_admin.php
   ```

7. Install HTTPS (Let's Encrypt) for `clinivexa.com` and `www.clinivexa.com` before accepting real clinic/patient data. The Stripe webhook endpoint is then `https://clinivexa.com/stripe_webhook.php`.

Updating an existing site to 8.0: follow `START_HERE_UPDATE_8.0.md` instead — keep the live `app/config.local.php`, `app/storage/`, and `app/uploads/`, and do not import the SQL file.

## Tests

```bash
php tests/permissions_and_schedule.php
node tests/pricing-state.cjs
```

The PHP checks do not connect to the configured production database. Node is needed only for the optional JavaScript check.

## What is NOT in this repo

This is a sanitized public clone of the live server. Excluded, for security and privacy:

- `app/config.php` and `app/config.local.php` — real passwords / Stripe / Postmark secrets. Use the `.example.php` files above.
- `app/uploads/` contents — contract PDFs and patient files.
- `app/storage/*.log`, `var/` — logs, runtime data and 9.7 MB of server backups.
- `*.bak`, `*.before-*` files.

See `.gitignore` for the full list.
