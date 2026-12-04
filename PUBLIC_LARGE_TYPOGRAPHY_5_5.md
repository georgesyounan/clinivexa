# Clinivexa 5.5 — Public Large Typography

This update intentionally increases typography across all public/client-facing pages while leaving the authenticated dashboard UI untouched.

Updated public experiences include:
- Marketing homepage and pricing
- Contact and regional phone/email support
- Book a Demo / consultation
- Registration
- Privacy and Terms
- Forgot/reset password
- Login
- Patient booking and appointment management
- Patient portal and forms
- Public contract/e-signature pages
- Public payment/subscription status pages

The authenticated dashboard uses `.app-body` / `.app-shell` and is not targeted by the 5.5 typography override.

A new style.css cache-busting query is used so browsers/CDNs load the updated typography immediately.
