# Clinivexa Book a Demo + Consultation Requests 5.4

- New public `index.php?page=consultation` page.
- Free 20-minute demo/consultation request workflow.
- CTAs added to navigation, homepage hero, pricing, Contact page, footer, and final CTA.
- Stores requests in `consultation_requests`.
- Emails the prospect a confirmation and sends the request to the configured General & Sales inbox.
- Preferred date, time, timezone, clinic size, country, phone, current software and notes.
- Spam protection: CSRF, honeypot, session rate limit and IP/database rate limit.
- Responsive design and multilingual UI additions.
- Existing installs create the table automatically; fresh-install SQL includes it.
- `app/config.php` and `app/config.local.php` are unchanged.
