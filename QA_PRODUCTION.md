# Clinivexa Production Package — QA Summary

Automated/static checks completed before packaging:

- PHP syntax validation: PASS for every PHP file
- Translation JSON parse: PASS
- JavaScript syntax validation: PASS
- Old ClinicFlow branding in runtime/public files: NONE
- Embedded Stripe secret/test/live keys from the uploaded XAMPP build: REMOVED
- Embedded Postmark server token from the uploaded XAMPP build: REMOVED
- Demo clinic/default user seed data: REMOVED from production SQL
- Production database name: `clinivexa`
- Production database user expected: `clinivexa_app`
- Public Nginx document root: `/var/www/clinivexa/public`
- Private config/application files: outside public root
- Private patient/contract files: outside public root
- Stripe webhook entrypoint retained: `/stripe_webhook.php`
- Canonical application URL: `https://clinivexa.com`
- SaaS subscription currency: USD
- Professional storage allowance: 20 GB

Runtime items still intentionally require setup on the actual VPS:

1. Put the MariaDB password in `app/config.local.php`.
2. Import `database/clinivexa_mysql.sql`.
3. Create the first Super Admin with the CLI tool.
4. Install HTTPS certificate.
5. Configure Stripe TEST keys + webhook and run end-to-end QA.
6. Verify `clinivexa.com` in Postmark and enable server mode.
7. Integrate Backblaze B2 before real patient-file production use.
8. Configure automated DB/object-storage backups and retention.

Legal note: included public Terms/Privacy pages remain product templates and should be legally reviewed before commercial healthcare deployment in each target jurisdiction.
