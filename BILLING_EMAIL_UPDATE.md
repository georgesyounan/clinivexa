# Clinivexa Billing Communications 5.2

- Subscription payment-success emails are sent automatically from the configured Clinivexa transactional sender (normally no-reply@clinivexa.com).
- Billing emails use billing@clinivexa.com as Reply-To.
- Payment-failure emails direct clinic owners to the Clinivexa billing page to update payment details.
- Subscription cancellation, cancellation scheduling/reversal, and plan changes generate billing notifications.
- Stripe invoice URLs are included when Stripe supplies a hosted invoice URL.
- Duplicate invoice webhook notifications are suppressed by the SaaS transaction state, while a failed invoice that later succeeds is updated correctly and triggers the success message.
- Existing non-billing transactional emails continue to route replies to support@clinivexa.com.
- No app configuration files were modified.
