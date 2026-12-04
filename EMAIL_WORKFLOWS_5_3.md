# Clinivexa Automated Trial + Contract Emails 5.3

## Trial ending soon
- Stripe `customer.subscription.trial_will_end` now triggers a branded Clinivexa email to the clinic owner.
- The email is sent from the configured Clinivexa transactional sender (normally `no-reply@clinivexa.com`).
- Reply-To is `billing@clinivexa.com`.
- The message shows the clinic, plan, billing cycle, trial end date and a Manage billing button.
- English, Spanish and French billing copy are included, with English fallback for other owner locales.

## Contract / e-signature invitations
- New active contracts can automatically email the secure signing link after saving.
- The new-contract form has “Email signing invitation after saving” enabled by default.
- The recipient address comes from the contract recipient email, with the selected patient email as a fallback.
- The invitation contains the clinic name, contract title, optional clinic-authored message, expiration date and secure Review & sign button.
- Contract invitations support English, Spanish, French, Italian, Greek, Arabic and Portuguese.
- Active unsigned contracts with a valid email now show an “Email invitation” button for manual resend.
- Contract emails use `support@clinivexa.com` as Reply-To.

## Safety / delivery
- Existing Postmark send-or-queue behavior is preserved.
- Contract invitations will not send for inactive, expired or already-signed contracts.
- Configuration files were not modified.
