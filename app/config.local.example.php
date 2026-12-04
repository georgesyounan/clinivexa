<?php
/**
 * PRIVATE PRODUCTION SECRETS — EXAMPLE.
 *
 * Copy this file to config.local.php and fill in real values after
 * uploading to the VPS. NEVER commit config.local.php to Git, and
 * NEVER place this file inside /public.
 */
return [
    // Password you created for MariaDB user: clinivexa_app
    'db_pass' => 'CHANGE_ME',

    // Start with Stripe TEST keys. Switch to LIVE only after full end-to-end testing.
    'stripe_publishable_key' => 'CHANGE_ME',
    'stripe_secret_key' => 'CHANGE_ME',
    'stripe_webhook_secret' => 'CHANGE_ME',

    // Keep off until clinivexa.com is verified in Postmark.
    'postmark_mode' => 'server',
    'postmark_server_token' => 'CHANGE_ME',

    // Turn on only after https://clinivexa.com/index.php?page=terms is set in Stripe public details.
    'stripe_require_terms' => false,
];
