<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/lib.php';
$pdo = db();

$migrations = [
    'launch_pricing_2026_08_30_v1' => 'apply_launch_pricing_2026_08',
    'production_hardening_2026_08_30_v2' => 'apply_production_hardening_2026_08',
    'patient_self_service_2026_08_30_v1' => 'apply_patient_self_service_2026_08',
    'patient_experience_2026_08_31_v1' => 'apply_patient_experience_2026_08',
    'workflow_upgrade_2026_09_14_v2' => 'apply_workflow_upgrade_2026_09',
    'global_fiscal_hub_2026_09_14_v1' => 'apply_global_fiscal_hub_2026_09',
    'fiscal_connection_hub_2026_09_14_v1' => 'apply_fiscal_connection_hub_2026_09',
    'accounting_tax_center_2026_09_14_v1' => 'apply_accounting_tax_center_2026_09',
    'clinic_calendar_feed_2026_11_v1' => 'apply_clinic_calendar_feed_2026_11',
    'appointment_calendar_links_2026_11_v1' => 'apply_appointment_calendar_links_2026_11',
];

foreach ($migrations as $marker => $function) {
    $function($pdo);
    $check = $pdo->prepare('SELECT 1 FROM saas_settings WHERE setting_key=? LIMIT 1');
    $check->execute([$marker]);
    if (!$check->fetchColumn()) {
        fwrite(STDERR, "Migration incomplete: {$marker}\n");
        exit(1);
    }
    echo "Verified: {$marker}\n";
}

$table = $pdo->prepare(
    'SELECT 1 FROM information_schema.tables
     WHERE table_schema=DATABASE() AND table_name=? LIMIT 1'
);
$table->execute(['consultation_requests']);
if (!$table->fetchColumn()) {
    fwrite(STDERR, "Migration incomplete: consultation_requests table is missing.\n");
    exit(1);
}
echo "Verified: consultation_requests table\n";
