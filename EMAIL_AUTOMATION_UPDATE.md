# Clinivexa transactional email automation update

This update makes Clinivexa transactional email resilient and automatic.

## What it does

- Sends the clinic owner a branded `no-reply@clinivexa.com` setup email when a public clinic registration creates the owner account.
- Sends a second branded "Your Clinivexa account is ready" email after Stripe confirms the subscription/trial setup.
- Sends newly created staff users a welcome/login email when a clinic administrator creates an active user account.
- Never sends or stores plaintext passwords in email.
- If Postmark rejects or is temporarily unavailable (including while the Postmark account is pending approval), the message is stored in `email_queue` and retried automatically with exponential backoff.
- Duplicate-safe keys prevent the same account-ready or staff welcome email from being delivered repeatedly by Stripe webhook retries.
- Postmark errors are written to `app/storage/email.log` even when `mail_debug` is off. API tokens are never written to the log.

## Install on the existing OVH server

Upload the update so the files merge into `/var/www/clinivexa/`. Do **not** overwrite or delete `app/config.local.php`.

Then run:

```bash
sudo bash /var/www/clinivexa/deploy/install-email-automation.sh
```

The installer creates the `email_queue` table and installs `/etc/cron.d/clinivexa-email-queue`.

## Verify

Check the queue:

```bash
sudo mariadb clinivexa -e "SELECT id,recipient,subject,status,attempts,next_attempt_at,last_error FROM email_queue ORDER BY id DESC LIMIT 20;"
```

Run the worker manually:

```bash
sudo -u www-data php /var/www/clinivexa/tools/process_email_queue.php
```

Safely test Postmark without exposing the API token:

```bash
sudo -u www-data php /var/www/clinivexa/tools/test_postmark.php your@email.com
```

While the Postmark account is pending approval, external-address messages will remain queued/retrying. Once Postmark approves the account, the worker will deliver eligible queued messages automatically.
