<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__).'/app/lib.php';
$to=trim((string)($argv[1]??''));
if(!filter_var($to,FILTER_VALIDATE_EMAIL)){
    fwrite(STDERR,"Usage: php tools/test_postmark.php recipient@example.com\n");
    exit(1);
}
$body='<p style="font-size:16px;line-height:1.7;color:#4f586b">Your Clinivexa transactional email configuration is working.</p><p style="font-size:14px;color:#687086">This test does not include or display any API credentials.</p>';
$html=clinivexa_email_shell('Clinivexa email test',$body,'Clinivexa transactional email test');
$ok=send_transactional_email($to,'Clinivexa email test',$html);
if($ok){echo "EMAIL SENT\n";exit(0);}
echo "EMAIL FAILED\n";
echo "REASON: ".(email_last_error()?:'Unknown delivery error. Check app/storage/email.log')."\n";
exit(2);
