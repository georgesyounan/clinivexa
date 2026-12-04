<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__).'/app/lib.php';
$pdo=db();
apply_launch_pricing_2026_08($pdo);
apply_production_hardening_2026_08($pdo);
apply_patient_self_service_2026_08($pdo);
$limit=isset($argv[1])?max(1,min(100,(int)$argv[1])):25;
try{
    $reminders=queue_due_appointment_reminders($pdo,100);
    $result=process_email_queue($pdo,$limit);
    echo sprintf(
        "[%s] reminders_queued=%d processed=%d sent=%d retry=%d failed=%d\n",
        date('Y-m-d H:i:s'),
        $reminders,
        (int)$result['processed'],
        (int)$result['sent'],
        (int)$result['retry'],
        (int)$result['failed']
    );
}catch(Throwable $e){
    email_log('Email queue worker failed',['error'=>$e->getMessage()],true);
    fwrite(STDERR,"Email queue worker failed: ".$e->getMessage()."\n");
    exit(1);
}
