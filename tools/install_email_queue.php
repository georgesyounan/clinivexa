<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__).'/app/lib.php';
$pdo=db();
$migration=dirname(__DIR__).'/database/migrations/20260829_email_queue.sql';
if(!is_file($migration)){
    fwrite(STDERR,"Migration file not found: {$migration}\n");
    exit(1);
}
$sql=trim((string)file_get_contents($migration));
if($sql===''){
    fwrite(STDERR,"Migration file is empty.\n");
    exit(1);
}
try{
    $pdo->exec($sql);
    echo "Clinivexa email queue is installed.\n";
}catch(Throwable $e){
    fwrite(STDERR,"Email queue installation failed: ".$e->getMessage()."\n");
    exit(1);
}
