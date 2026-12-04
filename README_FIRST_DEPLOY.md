# Clinivexa — OVH Production Package

> Updating your existing site to version 8.0? Follow `START_HERE_UPDATE_8.0.md` instead. This document is for a fresh installation, and its database import step must not be used on an existing database.

Prepared for:
- Domain: `clinivexa.com`
- Server: OVH VPS-3, Gravelines (France)
- OS: Ubuntu 26.04 LTS
- Web server: Nginx
- PHP: 8.5 FPM
- Database: MariaDB (`clinivexa`)
- Application DB user: `clinivexa_app`

## Important structure

Only `/public` is exposed to the web.

```text
/var/www/clinivexa/
├── app/                 PRIVATE application/configuration/files
│   ├── config.php
│   ├── config.local.php PRIVATE secrets
│   ├── lib.php
│   ├── languages/
│   ├── storage/         PRIVATE logs
│   └── uploads/         PRIVATE clinical files during staging
├── public/              NGINX DOCUMENT ROOT
│   ├── index.php
│   ├── stripe_webhook.php
│   └── assets/
├── database/
│   └── clinivexa_mysql.sql
├── deploy/
│   ├── nginx-clinivexa.conf
│   ├── 99-clinivexa.ini
│   └── permissions.sh
└── tools/
    └── create_super_admin.php
```

`app/config.local.php`, clinical uploads, SQL files, logs, and application source are not inside the public document root.

## First deployment order

### 1. Upload
Upload the CONTENTS of this package to:

`/var/www/clinivexa/`

Do not put the whole package inside `/var/www/clinivexa/public`.

### 2. Configure private secrets
Edit:

`/var/www/clinivexa/app/config.local.php`

Set the MariaDB password you already created for `clinivexa_app`.

For Stripe, start with TEST keys. Add LIVE keys only after the full registration/trial/webhook flow works correctly over HTTPS.

Postmark is intentionally OFF until `clinivexa.com` is verified in Postmark.

### 3. Import the fresh production database
This SQL contains the three plans but NO demo clinic and NO default passwords.

```bash
sudo mariadb < /var/www/clinivexa/database/clinivexa_mysql.sql
```

WARNING: the file is a fresh-install schema and drops/recreates Clinivexa tables. Do not run it over a real production database later.

### 4. Apply safe file permissions

```bash
bash /var/www/clinivexa/deploy/permissions.sh
```

### 5. Install the hardened Nginx site file

```bash
sudo cp /var/www/clinivexa/deploy/nginx-clinivexa.conf /etc/nginx/sites-available/clinivexa
sudo ln -sfn /etc/nginx/sites-available/clinivexa /etc/nginx/sites-enabled/clinivexa
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t
sudo systemctl reload nginx
```

### 6. Install the PHP production overrides

```bash
sudo cp /var/www/clinivexa/deploy/99-clinivexa.ini /etc/php/8.5/fpm/conf.d/99-clinivexa.ini
sudo systemctl restart php8.5-fpm
sudo systemctl reload nginx
```

### 7. Create the first Super Admin securely
The script asks interactively for the password so it is not stored in shell history.

```bash
php /var/www/clinivexa/tools/create_super_admin.php
```

### 8. HTTPS
Do not use real clinic/patient data until HTTPS is installed. The next deployment step is a Let's Encrypt certificate for:

- `clinivexa.com`
- `www.clinivexa.com`

After HTTPS works, Cloudflare can be moved from DNS-only to Proxied and SSL/TLS should use Full (strict).

## Stripe webhook URL
After HTTPS is installed, the public Stripe webhook endpoint is:

`https://clinivexa.com/stripe_webhook.php`

Use the webhook signing secret from the Stripe endpoint in `app/config.local.php`.

Recommended platform subscription events:
- `checkout.session.completed`
- `customer.subscription.created`
- `customer.subscription.updated`
- `customer.subscription.deleted`
- `customer.subscription.trial_will_end`
- `invoice.paid`
- `invoice.payment_succeeded`
- `invoice.payment_failed`

## Postmark
After verifying `clinivexa.com` in Postmark, change in `app/config.local.php`:

```php
'postmark_mode' => 'server',
'postmark_server_token' => 'YOUR_NEW_SERVER_TOKEN',
```

The default From address is `no-reply@clinivexa.com`.

## Stripe Terms checkbox
Keep `stripe_require_terms` false until the Stripe Dashboard has a public Terms URL. The included page is:

`https://clinivexa.com/index.php?page=terms`

Once configured in Stripe, set:

```php
'stripe_require_terms' => true,
```

## Backblaze B2
This package keeps uploaded clinical files PRIVATE outside the web root on the VPS for staging. Do not onboard real patient data at scale yet. The next infrastructure phase is to move patient photos, PDFs, contracts, and attachments to private Backblaze B2 object storage with independent backups and tenant storage quotas.

## Security notes
- There are no Stripe/Postmark secrets from the XAMPP ZIP in this package.
- There are no demo users or known passwords in the production SQL.
- Direct access to application/configuration PHP files is impossible through the provided Nginx document root.
- Clinical uploads live outside `/public` and are delivered by permission-checked PHP routes.
- Database exception details are logged privately rather than printed to visitors.
- `config.local.php` must never be shared or placed in `/public`.

## Before accepting real clinics
- HTTPS installed and tested
- Stripe TEST flow fully tested, then switch to LIVE
- Stripe webhook signature verified
- Postmark domain verified and live mail tested
- Backblaze B2 integration + backup policy completed
- Database backup automation completed
- Cloudflare proxy/WAF configuration completed
- Terms/Privacy reviewed for the jurisdictions you sell into
