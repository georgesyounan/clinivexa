<?php
require dirname(__DIR__).'/app/lib.php';
$pdo=db();
$payload=file_get_contents('php://input')?:'';
$signature=$_SERVER['HTTP_STRIPE_SIGNATURE']??'';
global $config;
$secret=(string)($config['stripe_webhook_secret']??'');
if(!verify_stripe_signature($payload,$signature,$secret)){http_response_code(400);echo 'Invalid Stripe signature';exit;}
$event=json_decode($payload,true);if(!is_array($event)){http_response_code(400);echo 'Invalid JSON';exit;}
$type=(string)($event['type']??'');$object=$event['data']['object']??[];
try{
    if($type==='checkout.session.completed' && (($object['metadata']['clinivexa_type']??'')==='saas_subscription')) {
        complete_saas_subscription_from_session($pdo,$object);
    } elseif(in_array($type,['customer.subscription.created','customer.subscription.updated','customer.subscription.deleted','customer.subscription.trial_will_end'],true)) {
        $sid=(string)($object['id']??'');
        if($sid!==''){
            sync_platform_subscription($pdo,$sid,(string)($object['status']??''));
            $previous=is_array($event['data']['previous_attributes']??null)?$event['data']['previous_attributes']:[];
            $kind='';
            if($type==='customer.subscription.deleted')$kind='cancelled';
            elseif($type==='customer.subscription.updated'){
                if(array_key_exists('cancel_at_period_end',$previous))$kind=!empty($object['cancel_at_period_end'])?'cancellation_scheduled':'cancellation_reversed';
                elseif(array_key_exists('items',$previous))$kind='plan_changed';
            }
            if($type==='customer.subscription.trial_will_end'){
                try{send_saas_trial_ending_email($pdo,$sid);}catch(Throwable $mailError){email_log('Could not prepare trial-ending email',['subscription_id'=>$sid,'error'=>$mailError->getMessage()],true);}
            }elseif($kind!=='')try{send_saas_subscription_change_email($pdo,$sid,$kind);}catch(Throwable $mailError){email_log('Could not prepare subscription-change email',['subscription_id'=>$sid,'kind'=>$kind,'error'=>$mailError->getMessage()],true);}
        }
    } elseif(in_array($type,['invoice.paid','invoice.payment_succeeded'],true)) {
        record_saas_invoice_event($pdo,$object,true);
    } elseif(in_array($type,['invoice.payment_failed'],true)) {
        record_saas_invoice_event($pdo,$object,false);
    }
    http_response_code(200);echo 'ok';
}catch(Throwable $e){error_log('Clinivexa Stripe webhook: '.$e->getMessage());http_response_code(500);echo 'Webhook processing failed';}
