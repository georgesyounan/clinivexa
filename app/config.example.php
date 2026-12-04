<?php
declare(strict_types=1);

/**
 * Clinivexa production configuration — EXAMPLE.
 *
 * Copy this file to config.php and fill in real values in
 * config.local.php (see config.local.example.php).
 * Never commit real secrets to Git. This file contains only safe
 * defaults and placeholders.
 *
 * Keep secrets in config.local.php. This file contains only safe defaults and
 * can be replaced during future application updates without losing secrets.
 */
$defaults = [
    'app_name' => 'Clinivexa',
    'environment' => 'production',
    'timezone' => 'UTC',
    'session_name' => 'clinivexa_session',

    // Local MariaDB on the OVH VPS.
    'db_host' => '127.0.0.1',
    'db_port' => '3306',
    'db_name' => 'clinivexa',
    'db_user' => 'clinivexa_app',
    'db_pass' => 'CHANGE_ME',
    'db_charset' => 'utf8mb4',

    // Canonical public URL. Keep HTTPS in production.
    'app_url' => 'https://clinivexa.com',

    // Clinivexa platform Stripe account. Use TEST keys until production QA is complete.
    'stripe_publishable_key' => 'CHANGE_ME',
    'stripe_secret_key' => 'CHANGE_ME',
    'stripe_webhook_secret' => 'CHANGE_ME',
    'stripe_currency' => 'usd',
    'stripe_adaptive_pricing' => true,

    // Set to true only after the Terms URL is configured in Stripe Dashboard.
    'stripe_require_terms' => false,

    // Postmark transactional email. Verify clinivexa.com before enabling real delivery.
    'postmark_mode' => 'server', // off | test | server
    'postmark_server_token' => 'CHANGE_ME',
    'postmark_message_stream' => 'outbound',
    'mail_from' => 'no-reply@clinivexa.com',
    'mail_from_name' => 'Clinivexa',
    'mail_debug' => false,
];

$localFile = __DIR__ . '/config.local.php';
$local = is_file($localFile) ? require $localFile : [];
if (!is_array($local)) {
    throw new RuntimeException('config.local.php must return an array.');
}

return array_replace($defaults, $local);
