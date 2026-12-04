<?php /* patient-record-layout-fix-v1 consent-workflow-v1-installed consent-workflow-v2-installed consent-workflow-v3-installed consent-workflow-v4-installed consent-workflow-v5-installed */
require dirname(__DIR__) . '/app/lib.php';
$pdo = db();
persist_requested_language($pdo);
$page = (is_string($_GET['page'] ?? null) ? $_GET['page'] : null) ?? (auth_user() ? (is_super_admin()?'saas_dashboard':'dashboard') : 'home');
if(!in_array($page,['contract_file','patient_photo','appointment_calendar','patient_document','accounting_export','accounting_document'],true)) i18n_start();

// Public marketing website and legal pages work without a Clinivexa login.
if ($page === 'home') { page_marketing_home($pdo); exit; }
if ($page === 'contact') { page_public_contact(); exit; }
if ($page === 'consultation') { page_public_consultation($pdo); exit; }
if ($page === 'privacy') { page_public_privacy(); exit; }
if ($page === 'terms') { page_public_terms(); exit; }
if ($page === 'register') { page_public_register($pdo); exit; }
if ($page === 'forgot_password') { page_forgot_password($pdo); exit; }
if ($page === 'reset_password') { page_reset_password($pdo,(string)($_GET['token']??'')); exit; }
if ($page === 'mfa_challenge') { page_mfa_challenge($pdo); exit; }

// Public appointment booking works without a Clinivexa login.
if ($page === 'book_clinic') { page_public_online_booking($pdo, (string)($_GET['clinic'] ?? '')); exit; }
if ($page === 'book') { page_public_booking($pdo, (string)($_GET['token'] ?? '')); exit; }
if ($page === 'appointment_manage') { page_patient_manage_appointment($pdo, (string)($_GET['token'] ?? '')); exit; }
if ($page === 'appointment_calendar') { serve_patient_appointment_calendar($pdo, (string)($_GET['token'] ?? '')); exit; }
if ($page === 'clinic_calendar_feed') { serve_clinic_calendar_feed($pdo, (string)($_GET['token'] ?? '')); exit; }
if ($page === 'form_fill') { page_public_form_fill($pdo, (string)($_GET['token'] ?? '')); exit; }
if ($page === 'patient_portal') { page_patient_portal($pdo, (string)($_GET['token'] ?? '')); exit; }
if ($page === 'patient_document') { serve_patient_portal_contract($pdo,(string)($_GET['token']??''),(int)($_GET['id']??0)); exit; }
if ($page === 'accounting_package') { page_public_accounting_package($pdo,(string)($_GET['token']??'')); exit; }
if ($page === 'accounting_export') { serve_accounting_export($pdo,(string)($_GET['token']??''),(string)($_GET['kind']??'')); exit; }
if ($page === 'accounting_document') { serve_accounting_document($pdo,(string)($_GET['token']??''),(int)($_GET['id']??0)); exit; }
if ($page === 'accounting_invoice') { page_public_accounting_invoice($pdo,(string)($_GET['token']??''),(int)($_GET['id']??0)); exit; }
if ($page === 'waitlist_join') { page_public_waitlist($pdo, (string)($_GET['clinic'] ?? '')); exit; }
// Public contract review/signing and secure PDF delivery work without a login.
if ($page === 'contract_sign') { page_public_contract($pdo, (string)($_GET['token'] ?? '')); exit; }
if ($page === 'contract_file') { serve_contract_file($pdo, (string)($_GET['token'] ?? '')); exit; }
if ($page === 'payment_success') { page_payment_success($pdo, (string)($_GET['session_id'] ?? '')); exit; }
if ($page === 'payment_cancel') { page_payment_cancel((int)($_GET['request_id'] ?? 0)); exit; }
if ($page === 'saas_payment_success') { page_saas_payment_success($pdo, (string)($_GET['session_id'] ?? '')); exit; }
if ($page === 'saas_payment_cancel') { page_saas_payment_cancel($pdo,(int)($_GET['request_id']??0)); exit; }

if ($page === 'login') {
    if (auth_user()) redirect(is_super_admin()?'saas_dashboard':'dashboard');
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        $nowTs=time();$attempts=array_values(array_filter((array)($_SESSION['login_attempts']??[]),fn($t)=>is_int($t)&&$t>$nowTs-600));$_SESSION['login_attempts']=$attempts;
        $login=trim((string)($_POST['login']??''));$ip=substr((string)($_SERVER['REMOTE_ADDR']??''),0,45);
        if(count($attempts)>=8 || login_rate_limited($pdo,$login,$ip)){$error='Too many sign-in attempts. Please wait a few minutes and try again.';}else{
            $stmt = $pdo->prepare('SELECT u.*,c.name clinic_name,c.status clinic_status,c.subscription_status,c.trial_ends_at,c.current_period_end FROM users u LEFT JOIN clinics c ON c.id=u.clinic_id WHERE (u.email=? OR u.username=?) AND u.active=1');
            $stmt->execute([$login,$login]);
            $user = $stmt->fetch();
            if ($user && password_verify($_POST['password'] ?? '', $user['password'])) {
                if (($user['role'] ?? '') !== 'super_admin' && (($user['clinic_status'] ?? '') !== 'active' || !in_array(($user['subscription_status'] ?? ''), ['trial','active','past_due'], true))) { $error=(($user['subscription_status']??'')==='pending_setup')?'Complete the subscription payment setup from your Clinivexa welcome email before signing in.':'This clinic account is suspended or inactive.'; render_login($error); exit; }
                record_login_attempt($pdo,$login,$ip,true);unset($_SESSION['login_attempts']); $mfa=mfa_user_row($pdo,(int)$user['id']);if($mfa&&!empty($mfa['enabled_at'])){$_SESSION['mfa_pending']=['user_id'=>(int)$user['id'],'started_at'=>time()];redirect('mfa_challenge');}session_regenerate_id(true);$chosenLang=(string)($_SESSION['language']??'');if(!empty($_SESSION['language_explicit'])&&array_key_exists($chosenLang,supported_languages())&&$chosenLang!==(string)($user['language']??'')){$pdo->prepare('UPDATE users SET language=? WHERE id=?')->execute([$chosenLang,$user['id']]);$user['language']=$chosenLang;}elseif(array_key_exists((string)($user['language']??''),supported_languages())){$_SESSION['language']=(string)$user['language'];}$pdo->prepare('UPDATE users SET last_login_at=? WHERE id=?')->execute([date('Y-m-d H:i:s'),$user['id']]); unset($user['password']); $_SESSION['user'] = $user; audit('login'); if(!empty($user['must_change_password'])){flash('warning','For security, change the temporary password before continuing.');redirect('my_account');}redirect(($user['role']??'')==='super_admin'?'saas_dashboard':'dashboard');
            }
            record_login_attempt($pdo,$login,$ip,false);$_SESSION['login_attempts'][]=$nowTs;$error = 'Incorrect email or password.';
        }
    }
    render_login($error); exit;
}
if ($page === 'logout') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        redirect(auth_user() ? 'dashboard' : 'home');
    }
    verify_csrf();
    audit('logout');
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $cookie = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $cookie['path'],
            'domain' => $cookie['domain'],
            'secure' => $cookie['secure'],
            'httponly' => $cookie['httponly'],
            'samesite' => $cookie['samesite'] ?? 'Lax',
        ]);
    }
    session_destroy();
    header('Location: index.php?page=home');
    exit;
}
require_auth();
if(!empty(auth_user()['must_change_password']) && !in_array($page,['my_account','logout'],true)) redirect('my_account');
apply_clinic_timezone();
if ($page === 'patient_photo') { require_permission('clinical.view'); serve_patient_photo($pdo,(int)($_GET['id']??0)); exit; }
if (!is_super_admin()) enforce_subscription();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    // v4: enforce permissions before any data-changing action.
    $requiredActionPermission = action_permission($action);
    if ($requiredActionPermission === 'appointments.status' && has_permission('appointments.manage')) $requiredActionPermission = 'appointments.manage';
    if ($requiredActionPermission === 'patients.delete' && is_admin()) $requiredActionPermission = '*';
    if ($requiredActionPermission === 'packages.assign' && has_permission('packages.manage')) $requiredActionPermission = 'packages.manage';
    if ($requiredActionPermission !== '*' && !has_permission($requiredActionPermission)) require_permission($requiredActionPermission);

    if ($action === 'mfa_begin') {
        $password=$_POST['current_password']??null;$uid=(int)auth_user()['id'];$q=$pdo->prepare('SELECT password FROM users WHERE id=? AND active=1');$q->execute([$uid]);$hash=$q->fetchColumn();
        if(!is_string($password)||!is_string($hash)||!password_verify($password,$hash)){flash('error','Your current password is incorrect.');redirect('my_account');}
        try{$secret=mfa_base32_encode(random_bytes(20));$now=date('Y-m-d H:i:s');$pdo->prepare('INSERT INTO user_mfa(user_id,clinic_id,pending_secret_ciphertext,pending_expires_at,created_at,updated_at) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE pending_secret_ciphertext=VALUES(pending_secret_ciphertext),pending_expires_at=VALUES(pending_expires_at),updated_at=VALUES(updated_at)')->execute([$uid,auth_user()['clinic_id']??null,mfa_encrypt($secret),date('Y-m-d H:i:s',time()+600),$now,$now]);audit('mfa_enrollment_started','user',$uid);}
        catch(Throwable $e){error_log('Clinivexa MFA enrollment setup failed: '.$e->getMessage());flash('error','MFA could not be started. Ask your administrator to configure the MFA encryption key.');redirect('my_account');}
        flash('success','Authenticator setup started. Enter the current code from your authenticator app to finish.');redirect('my_account');
    }
    if ($action === 'mfa_confirm') {
        $uid=(int)auth_user()['id'];$row=mfa_user_row($pdo,$uid);$code=is_string($_POST['code']??null)?$_POST['code']:'';$password=is_string($_POST['current_password']??null)?$_POST['current_password']:'';$q=$pdo->prepare('SELECT password FROM users WHERE id=? AND active=1');$q->execute([$uid]);$hash=$q->fetchColumn();
        try{$secret=$row?mfa_decrypt($row['pending_secret_ciphertext']):null;if(!$row||!$secret||empty($row['pending_expires_at'])||strtotime($row['pending_expires_at'])<time()||!is_string($hash)||!password_verify($password,$hash)||!mfa_verify_totp($secret,$code)){flash('error','The authenticator code or current password is invalid, or setup expired. Start setup again.');redirect('my_account');}
            $codes=mfa_generate_recovery_codes();$pdo->prepare('UPDATE user_mfa SET secret_ciphertext=?,pending_secret_ciphertext=NULL,pending_expires_at=NULL,recovery_hashes_json=?,enabled_at=?,failed_attempts=0,locked_until=NULL,updated_at=? WHERE user_id=?')->execute([mfa_encrypt($secret),mfa_recovery_hashes($codes),date('Y-m-d H:i:s'),date('Y-m-d H:i:s'),$uid]);$_SESSION['mfa_recovery_reveal']=$codes;audit('mfa_enabled','user',$uid);flash('success','Multi-factor authentication is enabled.');
        }catch(Throwable $e){error_log('Clinivexa MFA confirmation failed: '.$e->getMessage());flash('error','MFA could not be confirmed. Please retry or contact support.');}
        redirect('my_account');
    }
    if ($action === 'mfa_disable' || $action === 'mfa_regenerate_recovery') {
        $uid=(int)auth_user()['id'];$row=mfa_user_row($pdo,$uid);$password=is_string($_POST['current_password']??null)?$_POST['current_password']:'';$factor=is_string($_POST['factor']??null)?$_POST['factor']:'';$q=$pdo->prepare('SELECT password FROM users WHERE id=? AND active=1');$q->execute([$uid]);$hash=$q->fetchColumn();
        try{$secret=$row?mfa_decrypt($row['secret_ciphertext']):null;$baseValid=is_string($hash)&&password_verify($password,$hash)&&$row&&!empty($row['enabled_at']);$factorValid=$baseValid&&(($secret&&mfa_verify_totp($secret,$factor))||mfa_complete_recovery($pdo,$uid,$factor));$valid=$baseValid&&$factorValid;if(!$valid){flash('error','Password or authenticator/recovery code is incorrect.');redirect('my_account');}
            if($action==='mfa_disable'){$pdo->prepare('UPDATE user_mfa SET secret_ciphertext=NULL,pending_secret_ciphertext=NULL,pending_expires_at=NULL,recovery_hashes_json=NULL,enabled_at=NULL,updated_at=? WHERE user_id=?')->execute([date('Y-m-d H:i:s'),$uid]);audit('mfa_disabled','user',$uid);flash('success','Multi-factor authentication is disabled.');}
            else{$codes=mfa_generate_recovery_codes();$pdo->prepare('UPDATE user_mfa SET recovery_hashes_json=?,updated_at=? WHERE user_id=?')->execute([mfa_recovery_hashes($codes),date('Y-m-d H:i:s'),$uid]);$_SESSION['mfa_recovery_reveal']=$codes;audit('mfa_recovery_codes_regenerated','user',$uid);flash('success','New recovery codes created. Save them now; they will only be shown once.');}
        }catch(Throwable $e){error_log('Clinivexa MFA account action failed: '.$e->getMessage());flash('error','The MFA account action could not be completed.');}
        redirect('my_account');
    }
    if ($action === 'save_language') {
        $lang=$_POST['language']??null;
        if(!is_string($lang)||!array_key_exists($lang,supported_languages())){
            flash('error','Select a supported interface language.');
            redirect('my_account');
        }
        $userId=(int)auth_user()['id'];
        $pdo->prepare('UPDATE users SET language=? WHERE id=?')->execute([$lang,$userId]);
        $_SESSION['user']['language']=$lang;
        $_SESSION['language']=$lang;
        $secure=!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off';
        setcookie('clinivexa_lang',$lang,['expires'=>time()+31536000,'path'=>'/','secure'=>$secure,'httponly'=>false,'samesite'=>'Lax']);
        audit('language_changed','user',$userId,$lang);
        flash('success','Language updated.');
        redirect('my_account');
    }
    // Clinic Stripe Connect was removed in v10.3. Stripe is reserved for Clinivexa SaaS billing.
    if ($action === 'create_clinic_calendar_feed') {
        $token=bin2hex(random_bytes(32));$now=date('Y-m-d H:i:s');
        $q=$pdo->prepare('INSERT INTO clinic_calendar_feeds(clinic_id,token_hash,created_at,updated_at) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE token_hash=VALUES(token_hash),updated_at=VALUES(updated_at)');
        $q->execute([clinic_id(),hash('sha256',$token),$now,$now]);
        $_SESSION['clinic_calendar_feed_reveal']=app_base_url().'/index.php?page=clinic_calendar_feed&token='.$token;
        audit('created','clinic_calendar_feed',clinic_id(),'Private calendar subscription created or rotated.');
        flash('success','Calendar subscription link created. Copy it now; it is shown only once.');
        redirect('online_booking');
    }
    if ($action === 'revoke_clinic_calendar_feed') {
        $pdo->prepare('DELETE FROM clinic_calendar_feeds WHERE clinic_id=?')->execute([clinic_id()]);
        unset($_SESSION['clinic_calendar_feed_reveal']);
        audit('revoked','clinic_calendar_feed',clinic_id(),'Private calendar subscription revoked.');
        flash('success','Calendar subscription revoked. Connected calendar apps will stop receiving updates.');
        redirect('online_booking');
    }
    if ($action === 'save_online_booking_settings') {
        $interval=(string)($_POST['booking_interval']??'service');
        $allowedIntervals=['service','15','30','45','60'];
        if(!in_array($interval,$allowedIntervals,true))$interval='service';
        $buffer=(int)($_POST['booking_buffer']??0);
        $allowedBuffers=[0,5,10,15,30];
        if(!in_array($buffer,$allowedBuffers,true))$buffer=0;
        $window=(int)($_POST['booking_window_days']??60);if(!in_array($window,[14,30,60,90,180,365],true))$window=60;
        $notice=(int)($_POST['booking_min_notice']??60);if(!in_array($notice,[0,60,120,360,720,1440,2880],true))$notice=60;
        $changeDeadline=(int)($_POST['booking_change_deadline']??0);if(!in_array($changeDeadline,[0,120,720,1440,2880],true))$changeDeadline=0;
        $reminders=[];foreach([2880,1440,120] as $m)if(isset($_POST['reminder_'.$m]))$reminders[]=$m;
        $settings=[
            'clinic_'.clinic_id().'_online_booking_interval'=>$interval,
            'clinic_'.clinic_id().'_online_booking_buffer'=>(string)$buffer,
            'clinic_'.clinic_id().'_online_booking_window_days'=>(string)$window,
            'clinic_'.clinic_id().'_online_booking_min_notice'=>(string)$notice,
            'clinic_'.clinic_id().'_online_booking_change_deadline'=>(string)$changeDeadline,
            'clinic_'.clinic_id().'_online_booking_reminders'=>$reminders?implode(',',$reminders):'off',
        ];
        $st=$pdo->prepare('INSERT INTO saas_settings(setting_key,setting_value,updated_at) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=VALUES(updated_at)');
        foreach($settings as $key=>$value)$st->execute([$key,$value,date('Y-m-d H:i:s')]);
        audit('updated','online_booking_settings',clinic_id(),'interval='.$interval.'; buffer='.$buffer.'; window='.$window.'; notice='.$notice.'; change_deadline='.$changeDeadline.'; reminders='.(implode(',',$reminders)?:'off'));
        flash('success','Online booking settings saved.');
        redirect('online_booking');
    }
    if ($action === 'save_booking_blackout') {
        $professionalId=(int)($_POST['professional_id']??0);$locationId=(int)($_POST['location_id']??0);$startRaw=(string)($_POST['starts_at']??'');$endRaw=(string)($_POST['ends_at']??'');$reason=trim((string)($_POST['reason']??''));
        $startTs=strtotime($startRaw);$endTs=strtotime($endRaw);
        if(!$startTs||!$endTs||$endTs<=$startTs){flash('error','Enter a valid blocked start and end time.');redirect('online_booking');}
        if($professionalId&&!clinic_owns($pdo,'professionals',$professionalId)){flash('error','Professional not found in this clinic.');redirect('online_booking');}
        if($locationId&&!clinic_owns($pdo,'locations',$locationId)){flash('error','Location not found in this clinic.');redirect('online_booking');}
        $pdo->prepare('INSERT INTO booking_blackouts(clinic_id,professional_id,location_id,starts_at,ends_at,reason,active,created_by,created_at) VALUES(?,?,?,?,?,?,?,?,?)')->execute([clinic_id(),$professionalId?:null,$locationId?:null,date('Y-m-d H:i:s',$startTs),date('Y-m-d H:i:s',$endTs),$reason,1,auth_user()['id'],date('Y-m-d H:i:s')]);
        audit('created','booking_blackout',(int)$pdo->lastInsertId(),$reason);flash('success','Blocked time added.');redirect('online_booking');
    }
    if ($action === 'delete_booking_blackout') {
        $id=(int)($_POST['id']??0);$pdo->prepare('DELETE FROM booking_blackouts WHERE id=? AND clinic_id=?')->execute([$id,clinic_id()]);audit('deleted','booking_blackout',$id);flash('success','Blocked time removed.');redirect('online_booking');
    }
    if ($action === 'save_booking_link') {
        $id=(int)($_POST['id']??0);
        $title=trim($_POST['title']??'');
        if($title===''){flash('error','Link title is required.');redirect('booking_link_form',$id?['id'=>$id]:[]);}
        $token=trim($_POST['token']??'');
        if($token==='')$token=bin2hex(random_bytes(18));
        $serviceId=($_POST['service_id']??'')!==''?(int)$_POST['service_id']:null;$professionalId=($_POST['professional_id']??'')!==''?(int)$_POST['professional_id']:null;$locationId=($_POST['location_id']??'')!==''?(int)$_POST['location_id']:null;
        if(($serviceId&&!clinic_owns($pdo,'services',$serviceId))||($professionalId&&!clinic_owns($pdo,'professionals',$professionalId))||($locationId&&!clinic_owns($pdo,'locations',$locationId))){flash('error','The selected service, professional, or location does not belong to this clinic.');redirect('booking_link_form',$id?['id'=>$id]:[]);}
        $allowChoices=isset($_POST['allow_patient_choice'])?1:0;
        if(!$allowChoices && (!$serviceId || !$professionalId || !$locationId)){flash('error','When patient choices are disabled, select a service, professional, and location.');redirect('booking_link_form',$id?['id'=>$id]:[]);}
        if($serviceId&&$professionalId&&$locationId&&!online_booking_professional_eligible($pdo,clinic_id(),$professionalId,$serviceId,$locationId)){flash('error','That professional is not assigned to the selected service and location. Update the professional assignments first.');redirect('booking_link_form',$id?['id'=>$id]:[]);}
        $data=[
            $title,
            $serviceId,
            $professionalId,
            $locationId,
            trim($_POST['message']??''),
            ($_POST['expires_at']??'')!==''?date('Y-m-d H:i:s',strtotime($_POST['expires_at'])):null,
            max(0,(int)($_POST['max_bookings']??0)),
            isset($_POST['active'])?1:0,
            $allowChoices
        ];
        if($id){
            $pdo->prepare('UPDATE booking_links SET title=?,service_id=?,professional_id=?,location_id=?,message=?,expires_at=?,max_bookings=?,active=?,allow_patient_choice=?,updated_at=? WHERE id=? AND clinic_id=?')->execute([...$data,date('Y-m-d H:i:s'),$id,clinic_id()]);
        }else{
            $pdo->prepare('INSERT INTO booking_links(clinic_id,token,title,service_id,professional_id,location_id,message,expires_at,max_bookings,active,allow_patient_choice,created_by,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([clinic_id(),$token,...$data,auth_user()['id'],date('Y-m-d H:i:s'),date('Y-m-d H:i:s')]);
            $id=(int)$pdo->lastInsertId();
        }
        audit('saved','booking_link',$id);flash('success','Booking link saved.');redirect('booking_links');
    }
    if ($action === 'toggle_booking_link') {
        $id=(int)($_POST['id']??0);$pdo->prepare('UPDATE booking_links SET active=IF(active=1,0,1),updated_at=? WHERE id=? AND clinic_id=?')->execute([date('Y-m-d H:i:s'),$id,clinic_id()]);audit('toggled','booking_link',$id);flash('success','Booking link status updated.');redirect('booking_links');
    }
    if ($action === 'delete_booking_link') {
        $id=(int)($_POST['id']??0);$q=$pdo->prepare('SELECT bookings_count FROM booking_links WHERE id=? AND clinic_id=?');$q->execute([$id,clinic_id()]);$used=(int)$q->fetchColumn();
        if($used>0){$pdo->prepare('UPDATE booking_links SET active=0,updated_at=? WHERE id=? AND clinic_id=?')->execute([date('Y-m-d H:i:s'),$id,clinic_id()]);flash('success','Used link archived.');}
        else{$pdo->prepare('DELETE FROM booking_links WHERE id=? AND clinic_id=?')->execute([$id,clinic_id()]);flash('success','Booking link deleted.');}
        audit('deleted','booking_link',$id);redirect('booking_links');
    }
    if ($action === 'save_contract_link') {
        $id=(int)($_POST['id']??0);$title=trim($_POST['title']??'');
        if($title===''){flash('error','Contract title is required.');redirect('contract_form',$id?['id'=>$id]:[]);}
        $expiryRaw=trim((string)($_POST['expires_at']??''));$expiresAt=null;
        if($expiryRaw!==''){
            $parsedExpiry=DateTime::createFromFormat('!Y-m-d\\TH:i',$expiryRaw);
            if(!$parsedExpiry||$parsedExpiry->format('Y-m-d\\TH:i')!==$expiryRaw){flash('error','Enter a valid link expiration date and time.');redirect('contract_form',$id?['id'=>$id]:[]);}
            $expiresAt=$parsedExpiry->format('Y-m-d H:i:s');
        }
        $existing=null;if($id){$q=$pdo->prepare('SELECT cl.*,(SELECT COUNT(*) FROM contract_signatures cs WHERE cs.contract_link_id=cl.id) signed_count FROM contract_links cl WHERE cl.id=? AND cl.clinic_id=?');$q->execute([$id,clinic_id()]);$existing=$q->fetch();if(!$existing){flash('error','Contract not found in this clinic.');redirect('contracts');}if((int)($existing['signed_count']??0)>0){flash('error','Signed consent documents are locked and cannot be changed. Create a new consent document for a revised version.');redirect('contract_view',['id'=>$id]);}}
        $patientId=($_POST['patient_id']??'')!==''?(int)$_POST['patient_id']:null;if($patientId&&!clinic_owns($pdo,'patients',$patientId)){flash('error','The selected patient does not belong to this clinic.');redirect('contract_form',$id?['id'=>$id]:[]);}
        $recipientEmail=trim((string)($_POST['recipient_email']??''));if($recipientEmail!==''&&!filter_var($recipientEmail,FILTER_VALIDATE_EMAIL)){flash('error','Enter a valid recipient email address.');redirect('contract_form',$id?['id'=>$id]:[]);}
        $stored=$existing['stored_name']??'';$original=$existing['original_name']??'';$size=(int)($existing['file_size']??0);$hash=$existing['file_hash']??'';$uploadTmp=null;$newStoredPath=null;$oldStoredPath=null;
        if(isset($_FILES['pdf_file']) && ($_FILES['pdf_file']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
            if($_FILES['pdf_file']['error']!==UPLOAD_ERR_OK){flash('error','The PDF upload failed.');redirect('contract_form',$id?['id'=>$id]:[]);}
            if((int)$_FILES['pdf_file']['size']>10*1024*1024){flash('error','PDF must be 10 MB or smaller.');redirect('contract_form',$id?['id'=>$id]:[]);}
            $newSize=(int)$_FILES['pdf_file']['size'];$clinic=current_clinic();$limit=(int)($clinic['storage_mb']??0)*1048576;$used=max(0,storage_used_bytes(clinic_id())-(int)($existing['file_size']??0));if($limit>0&&$used+$newSize>$limit){flash('error','Clinic storage limit reached. Upgrade the subscription or remove files.');redirect('contract_form',$id?['id'=>$id]:[]);}
            $tmp=$_FILES['pdf_file']['tmp_name'];$head=file_get_contents($tmp,false,null,0,5);
            if($head!=='%PDF-'){flash('error','Only a valid PDF contract can be uploaded.');redirect('contract_form',$id?['id'=>$id]:[]);}
            $dir=app_path('uploads/contracts');if(!is_dir($dir))mkdir($dir,0775,true);
            $stored=bin2hex(random_bytes(20)).'.pdf';$original=basename((string)$_FILES['pdf_file']['name']);$size=(int)$_FILES['pdf_file']['size'];$hash=hash_file('sha256',$tmp);
            $uploadTmp=$tmp;
            if($existing && !empty($existing['stored_name']))$oldStoredPath=$dir.'/'.$existing['stored_name'];
        }
        if($stored===''){flash('error','Upload the PDF contract.');redirect('contract_form',$id?['id'=>$id]:[]);}
        $token=$existing['token']??bin2hex(random_bytes(24));
        $fieldMapRaw=(string)($_POST['field_map_json']??($existing['field_map_json']??'[]'));$decoded=json_decode($fieldMapRaw,true);$cleanMap=[];$allowedMapTypes=['name','first_name','last_name','email','phone','address','city','state_region','postal_code','country','date_of_birth','gender','id_type','id_country','id_number','id_document','date','signature','doctor_signature'];
        if(is_array($decoded)){foreach($decoded as $field){if(!is_array($field))continue;$type=(string)($field['type']??'');if(!in_array($type,$allowedMapTypes,true))continue;$page=max(1,(int)($field['page']??1));$x=max(0,min(0.98,(float)($field['x']??0)));$y=max(0,min(0.98,(float)($field['y']??0)));$w=max(0.08,min(0.9,(float)($field['w']??(in_array($type,['signature','doctor_signature'],true)?0.30:0.24))));$h=max(0.025,min(0.35,(float)($field['h']??(in_array($type,['signature','doctor_signature'],true)?0.10:0.05))));$cleanMap[]=['type'=>$type,'page'=>$page,'x'=>$x,'y'=>$y,'w'=>$w,'h'=>$h];}}
        if($patientId&&(!array_filter($cleanMap,fn($field)=>($field['type']??'')==='signature')||!array_filter($cleanMap,fn($field)=>($field['type']??'')==='doctor_signature'))){flash('error','Patient PDFs need patient and doctor signature positions.');redirect('contract_form',$id?['id'=>$id]:[]);}
        $fieldMapJson=json_encode($cleanMap,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $sendInvitation=isset($_POST['send_invitation']) && isset($_POST['active']);
        $data=[$title,trim($_POST['message']??''),$patientId,trim($_POST['recipient_name']??''),$recipientEmail,$original,$stored,$size,$hash,$fieldMapJson,$expiresAt,isset($_POST['active'])?1:0];
        if($uploadTmp!==null){
            $newStoredPath=app_path('uploads/contracts').'/'.$stored;
            if(!move_uploaded_file($uploadTmp,$newStoredPath)){flash('error','Could not save the uploaded PDF.');redirect('contract_form',$id?['id'=>$id]:[]);}
        }
        try{
            $pdo->beginTransaction();
            if($id){$pdo->prepare('UPDATE contract_links SET title=?,message=?,patient_id=?,recipient_name=?,recipient_email=?,original_name=?,stored_name=?,file_size=?,file_hash=?,field_map_json=?,expires_at=?,active=?,updated_at=? WHERE id=? AND clinic_id=?')->execute([...$data,date('Y-m-d H:i:s'),$id,clinic_id()]);}
            else{$pdo->prepare('INSERT INTO contract_links(clinic_id,token,title,message,patient_id,recipient_name,recipient_email,original_name,stored_name,file_size,file_hash,field_map_json,expires_at,active,created_by,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([clinic_id(),$token,...$data,auth_user()['id'],date('Y-m-d H:i:s'),date('Y-m-d H:i:s')]);$id=(int)$pdo->lastInsertId();}
            $pdo->commit();
        }catch(Throwable $e){
            if($pdo->inTransaction())$pdo->rollBack();
            if($newStoredPath!==null&&is_file($newStoredPath))@unlink($newStoredPath);
            error_log('Clinivexa consent save failed: '.$e->getMessage());
            flash('error','Could not save the consent document. Please try again.');
            redirect('contract_form',$id?['id'=>$id]:[]);
        }
        if($oldStoredPath!==null&&is_file($oldStoredPath))@unlink($oldStoredPath);
        audit('saved','contract_link',$id);
        if($sendInvitation){
            $mailResult=send_contract_invitation_email($pdo,$id,false);
            if($mailResult==='sent')flash('success','Contract link saved and signing invitation emailed.');
            elseif($mailResult==='queued')flash('success','Contract link saved. The signing invitation is queued for delivery.');
            else flash('warning','Contract link saved, but the signing invitation could not be sent. Check the recipient email and retry from Contracts.');
        }else flash('success','Contract link saved.');
        redirect('contracts');
    }
    if ($action === 'send_contract_invitation') {
        $id=(int)($_POST['id']??0);
        $q=$pdo->prepare('SELECT id FROM contract_links WHERE id=? AND clinic_id=? LIMIT 1');$q->execute([$id,clinic_id()]);
        if(!(int)$q->fetchColumn()){flash('error','Contract not found in this clinic.');redirect('contracts');}
        $mailResult=send_contract_invitation_email($pdo,$id,true);
        if($mailResult==='sent')flash('success','Signing invitation emailed to the recipient.');
        elseif($mailResult==='queued')flash('success','Signing invitation queued for delivery.');
        else flash('error','Could not send the signing invitation. Confirm the contract is active, unsigned, not expired, and has a valid recipient email.');
        audit('emailed','contract_link',$id,'Signing invitation '.$mailResult);
        redirect('contracts');
    }
    if ($action === 'save_filled_consent') {
        verify_csrf();$patientId=(int)($_POST['patient_id']??0);$templateId=(int)($_POST['template_id']??0);
        $pq=$pdo->prepare('SELECT id,first_name,last_name,email FROM patients WHERE id=? AND clinic_id=? LIMIT 1');$pq->execute([$patientId,clinic_id()]);$patient=$pq->fetch();
        $tq=$pdo->prepare('SELECT * FROM contract_links WHERE id=? AND clinic_id=? AND patient_id IS NULL AND active=1 LIMIT 1');$tq->execute([$templateId,clinic_id()]);$tpl=$tq->fetch();
        if(!$patient||!$tpl||empty($_FILES['generated_pdf'])||($_FILES['generated_pdf']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK){flash('error','Select a valid patient and consent template, then generate the filled PDF.');redirect('patient_clinical',['id'=>$patientId]);}
        $tmp=$_FILES['generated_pdf']['tmp_name'];$size=(int)$_FILES['generated_pdf']['size'];if($size<10||$size>15*1024*1024||file_get_contents($tmp,false,null,0,5)!=='%PDF-'){flash('error','Generated PDF is invalid or exceeds 15 MB.');redirect('patient_clinical',['id'=>$patientId]);}
        $clinic=current_clinic();$limit=(int)($clinic['storage_mb']??0)*1048576;if($limit>0&&storage_used_bytes(clinic_id())+$size>$limit){flash('error','Clinic storage limit reached.');redirect('patient_clinical',['id'=>$patientId]);}
        $submittedMap=json_decode((string)($_POST['field_map_json']??'[]'),true);if(!is_array($submittedMap))$submittedMap=[];$signatureMap=[];foreach($submittedMap as $f){if(!is_array($f)||!in_array(($f['type']??''),['signature','doctor_signature'],true))continue;$signatureMap[]=['type'=>$f['type'],'page'=>max(1,(int)($f['page']??1)),'x'=>max(0,min(.98,(float)($f['x']??0))),'y'=>max(0,min(.92,(float)($f['y']??0))),'w'=>max(.08,min(.9,(float)($f['w']??.36))),'h'=>max(.025,min(.35,(float)($f['h']??.095)))];}
        $dir=app_path('uploads/contracts');if(!is_dir($dir))mkdir($dir,0775,true);$stored=bin2hex(random_bytes(20)).'.pdf';$path=$dir.'/'.$stored;
        if(!move_uploaded_file($tmp,$path)){flash('error','Could not store the generated patient PDF.');redirect('patient_clinical',['id'=>$patientId]);}
        $full=trim($patient['first_name'].' '.$patient['last_name']);$original=basename((string)($_FILES['generated_pdf']['name']??($tpl['title'].' - '.$full.'.pdf')));$now=date('Y-m-d H:i:s');$token=bin2hex(random_bytes(24));$hash=hash_file('sha256',$path);$sigMap=json_encode($signatureMap,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        try{$pdo->prepare('INSERT INTO contract_links(clinic_id,token,title,message,patient_id,recipient_name,recipient_email,original_name,stored_name,file_size,file_hash,field_map_json,expires_at,active,created_by,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([clinic_id(),$token,$tpl['title'],$tpl['message'],$patientId,$full,$patient['email'],$original,$stored,$size,$hash,$sigMap,null,1,auth_user()['id'],$now,$now]);$newId=(int)$pdo->lastInsertId();}
        catch(Throwable $e){@unlink($path);error_log('Filled consent save failed: '.$e->getMessage());flash('error','Could not attach the generated PDF to the patient record.');redirect('patient_clinical',['id'=>$patientId]);}
        audit('created','contract_link',$newId,'Generated patient-specific filled consent from template #'.$templateId);flash('success','A new filled PDF was saved to '.$full.'’s patient record.');redirect('patient_clinical',['id'=>$patientId]);
    }
    if ($action === 'send_consent_template') {
        $templateId=(int)($_POST['template_id']??0);$patientId=(int)($_POST['patient_id']??0);
        $q=$pdo->prepare('SELECT * FROM contract_links WHERE id=? AND clinic_id=? AND patient_id IS NULL');$q->execute([$templateId,clinic_id()]);$tpl=$q->fetch();
        $p=$pdo->prepare('SELECT id,first_name,last_name,email,preferred_language FROM patients WHERE id=? AND clinic_id=?');$p->execute([$patientId,clinic_id()]);$patient=$p->fetch();
        if(!$tpl||!$patient||(int)$tpl['active']!==1||($tpl['expires_at']&&strtotime($tpl['expires_at'])<time())){flash('error','Choose an active consent template and a patient from this clinic.');redirect('contracts');}
        $source=app_path('uploads/contracts').'/'.basename((string)$tpl['stored_name']);if(!is_file($source)){flash('error','The consent source PDF is missing.');redirect('contracts');}$clinic=current_clinic();$limit=(int)($clinic['storage_mb']??0)*1048576;$used=storage_used_bytes(clinic_id());if($limit>0&&$used+filesize($source)>$limit){flash('error','Clinic storage limit reached. Upgrade the subscription or remove files.');redirect('contracts');}
        $newStored=bin2hex(random_bytes(20)).'.pdf';$dir=app_path('uploads/contracts');if(!is_dir($dir))mkdir($dir,0775,true);
        if(!copy($source,$dir.'/'.$newStored)){flash('error','Could not create the patient consent PDF.');redirect('contracts');}
        $name=trim($patient['first_name'].' '.$patient['last_name']);$token=bin2hex(random_bytes(24));$now=date('Y-m-d H:i:s');
        try{$pdo->prepare('INSERT INTO contract_links(clinic_id,token,title,message,patient_id,recipient_name,recipient_email,original_name,stored_name,file_size,file_hash,field_map_json,expires_at,active,created_by,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([clinic_id(),$token,$tpl['title'],$tpl['message'],$patientId,$name,$patient['email'],$tpl['original_name'],$newStored,filesize($dir.'/'.$newStored),hash_file('sha256',$dir.'/'.$newStored),$tpl['field_map_json'],$tpl['expires_at'],1,auth_user()['id'],$now,$now]);$newId=(int)$pdo->lastInsertId();}
        catch(Throwable $e){@unlink($dir.'/'.$newStored);error_log('Consent request creation failed: '.$e->getMessage());flash('error','Could not create the patient consent request.');redirect('contracts');}
        $sent=false;if(filter_var((string)$patient['email'],FILTER_VALIDATE_EMAIL)){$mail=send_contract_invitation_email($pdo,$newId,true);$sent=in_array($mail,['sent','queued'],true);}
        audit('created','contract_link',$newId,'Patient consent request from template #'.$templateId);
        flash($sent?'success':'warning',$sent?'Consent request created and sent to '.$name.'.':'Consent request created. No valid patient email is on file; open the patient record to copy the secure link.');redirect('patient_clinical',['id'=>$patientId]);
    }
    if ($action === 'sign_doctor_consent') {
        $id=(int)($_POST['id']??0);$image=(string)($_POST['doctor_signature_image']??'');
        if(!preg_match('#^data:image/png;base64,[A-Za-z0-9+/=]{100,200000}$#',$image)){flash('error','Draw the doctor signature before saving.');redirect('contract_view',['id'=>$id]);}
        $q=$pdo->prepare('SELECT id,doctor_signed_at,(SELECT COUNT(*) FROM contract_signatures cs WHERE cs.contract_link_id=contract_links.id) patient_signed_count FROM contract_links WHERE id=? AND clinic_id=?');$q->execute([$id,clinic_id()]);$r=$q->fetch();
        if(!$r||!(int)$r['patient_signed_count']||$r['doctor_signed_at']){flash('error','The patient must sign first, and the doctor sign-off can only be recorded once.');redirect('contract_view',['id'=>$id]);}
        $pdo->prepare('UPDATE contract_links SET doctor_signature_image=?,doctor_signed_by=?,doctor_signed_at=?,active=0,updated_at=? WHERE id=? AND clinic_id=? AND doctor_signed_at IS NULL')->execute([$image,auth_user()['name']??'Clinic professional',date('Y-m-d H:i:s'),date('Y-m-d H:i:s'),$id,clinic_id()]);audit('signed','contract_link',$id,'Doctor countersignature');flash('success','Doctor signature recorded. The patient consent is now complete.');redirect('contract_view',['id'=>$id]);
    }
    if ($action === 'toggle_contract_link') {$id=(int)($_POST['id']??0);$pdo->prepare('UPDATE contract_links SET active=IF(active=1,0,1),updated_at=? WHERE id=? AND clinic_id=?')->execute([date('Y-m-d H:i:s'),$id,clinic_id()]);audit('toggled','contract_link',$id);flash('success','Contract status updated.');redirect('contracts');}
    if ($action === 'delete_contract_link') {$id=(int)($_POST['id']??0);$q=$pdo->prepare('SELECT stored_name,(SELECT COUNT(*) FROM contract_signatures cs WHERE cs.contract_link_id=contract_links.id) signed_count FROM contract_links WHERE id=? AND clinic_id=?');$q->execute([$id,clinic_id()]);$r=$q->fetch();if($r){if((int)$r['signed_count']>0){$pdo->prepare('UPDATE contract_links SET active=0,updated_at=? WHERE id=?')->execute([date('Y-m-d H:i:s'),$id]);flash('success','Signed contract archived.');}else{$pdo->prepare('DELETE FROM contract_links WHERE id=? AND clinic_id=?')->execute([$id,clinic_id()]);$f=app_path('uploads/contracts').'/'.$r['stored_name'];if(is_file($f))@unlink($f);flash('success','Contract link deleted.');}}audit('deleted','contract_link',$id);redirect('contracts');}
    if ($action === 'save_patient') {
        $id = (int)($_POST['id'] ?? 0);
        $text = static fn(string $key): string => is_scalar($_POST[$key] ?? null) ? trim((string)$_POST[$key]) : '';
        if($id && !clinic_owns($pdo,'patients',$id)){
            flash('error','Patient not found in this clinic.');
            redirect('patients');
        }
        $firstName=$text('first_name');
        $lastName=$text('last_name');
        $email=$text('email');
        $phone=$text('phone');
        $address=$text('address');$city=$text('city');$stateRegion=$text('state_region');$postalCode=$text('postal_code');$country=$text('country');
        $gender=$text('gender');
        $allergies=$text('allergies');
        $medicalAlerts=$text('medical_alerts');
        $notes=$text('notes');
        $dateOfBirth=$text('date_of_birth');
        $preferredLanguage=valid_locale($text('preferred_language')?:current_language());
        $identityCountry=valid_country_code((string)(current_clinic()['country_code']??'OTHER'));
        $identityType=$text('identity_document_type');
        $identityNumber=$text('identity_document_number');

        $birthDate=null;
        if($dateOfBirth!==''){
            $parsedBirthDate=DateTime::createFromFormat('!Y-m-d',$dateOfBirth);
            if(!$parsedBirthDate||$parsedBirthDate->format('Y-m-d')!==$dateOfBirth||$dateOfBirth>date('Y-m-d')){
                flash('error','Enter a valid date of birth that is not in the future.');
                redirect('patient_form',$id?['id'=>$id]:[]);
            }
            $birthDate=$dateOfBirth;
        }
        if($firstName===''||$lastName===''||mb_strlen($firstName)>120||mb_strlen($lastName)>120||
            mb_strlen($email)>190||($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))||
            mb_strlen($phone)>50||mb_strlen($address)>255||mb_strlen($city)>120||mb_strlen($stateRegion)>120||mb_strlen($postalCode)>32||mb_strlen($country)>100||mb_strlen($gender)>50||mb_strlen($identityNumber)>120){
            flash('error','Check the patient name, email, phone and ID fields.');
            redirect('patient_form',$id?['id'=>$id]:[]);
        }
        $allowedIdentityTypes=array_keys(patient_identity_document_options($identityCountry));
        if($identityType===''||!in_array($identityType,$allowedIdentityTypes,true)||$identityNumber===''){
            flash('error','Select a valid ID document type and enter the ID number.');
            redirect('patient_form',$id?['id'=>$id]:[]);
        }
        $data=[$firstName,$lastName,$email,$phone,$address,$city,$stateRegion,$postalCode,$country,$preferredLanguage,$identityCountry,$identityType,$identityNumber,$birthDate,$gender,$allergies,$medicalAlerts,$notes];
        if ($id) {
            $pdo->prepare('UPDATE patients SET first_name=?,last_name=?,email=?,phone=?,address=?,city=?,state_region=?,postal_code=?,country=?,preferred_language=?,identity_document_country=?,identity_document_type=?,identity_document_number=?,date_of_birth=?,gender=?,allergies=?,medical_alerts=?,notes=?,updated_at=? WHERE id=? AND clinic_id=?')
                ->execute([...$data,date('Y-m-d H:i:s'),$id,clinic_id()]); audit('updated','patient',$id);
        } else {
            $pdo->prepare('INSERT INTO patients (clinic_id,first_name,last_name,email,phone,address,city,state_region,postal_code,country,preferred_language,identity_document_country,identity_document_type,identity_document_number,date_of_birth,gender,allergies,medical_alerts,notes,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([clinic_id(),...$data,date('Y-m-d H:i:s'),date('Y-m-d H:i:s')]); $id=(int)$pdo->lastInsertId(); audit('created','patient',$id);
        }
        flash('success','Patient saved successfully.'); redirect('patients');
    }
    if ($action === 'delete_patient' && is_admin()) {
        $id=(int)$_POST['id'];
        try { $pdo->prepare('DELETE FROM patients WHERE id=? AND clinic_id=?')->execute([$id,clinic_id()]); audit('deleted','patient',$id); flash('success','Patient deleted.'); }
        catch(Throwable $e){ flash('error','Patient cannot be deleted because appointments are linked.'); }
        redirect('patients');
    }
    if ($action === 'save_professional') {
        $id=(int)($_POST['id']??0);if($id){$existing=$pdo->prepare('SELECT COUNT(*) FROM professionals WHERE id=? AND clinic_id=?');$existing->execute([$id,clinic_id()]);if(!(int)$existing->fetchColumn()){flash('error','Professional not found in this clinic.');redirect('professionals');}}$wasNew=$id<1;$userId=(int)($_POST['user_id']??0);$serviceIds=array_values(array_unique(array_map('intval',(array)($_POST['service_ids']??[]))));$locationIds=array_values(array_unique(array_map('intval',(array)($_POST['location_ids']??[]))));
        if($userId){$uq=$pdo->prepare('SELECT COUNT(*) FROM users WHERE id=? AND clinic_id=? AND active=1');$uq->execute([$userId,clinic_id()]);if(!(int)$uq->fetchColumn()){flash('error','Select an active user account in this clinic, or choose Not linked.');redirect('professional_form',$id?['id'=>$id]:[]);}}
        $text=static fn(string $key): string=>is_scalar($_POST[$key]??null)?trim((string)$_POST[$key]):'';
        $name=$text('name');$title=$text('title');$email=$text('email');$phone=$text('phone');$specialty=$text('specialty');$bio=$text('bio');
        if($name===''||mb_strlen($name)>190||mb_strlen($title)>190||mb_strlen($email)>190||($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))||mb_strlen($phone)>50||mb_strlen($specialty)>190||mb_strlen($bio)>10000){flash('error','Check the professional name, contact details and profile text.');redirect('professional_form',$id?['id'=>$id]:[]);}
        $serviceCheck=$pdo->prepare('SELECT COUNT(*) FROM services WHERE id=? AND clinic_id=? AND active=1');
        foreach($serviceIds as $sid){if($sid<1){flash('error','Choose active services from this clinic.');redirect('professional_form',$id?['id'=>$id]:[]);}$serviceCheck->execute([$sid,clinic_id()]);if(!(int)$serviceCheck->fetchColumn()){flash('error','One or more selected services are inactive or belong to another clinic.');redirect('professional_form',$id?['id'=>$id]:[]);}}
        $locationCheck=$pdo->prepare('SELECT COUNT(*) FROM locations WHERE id=? AND clinic_id=? AND active=1');
        foreach($locationIds as $lid){if($lid<1){flash('error','Choose active locations from this clinic.');redirect('professional_form',$id?['id'=>$id]:[]);}$locationCheck->execute([$lid,clinic_id()]);if(!(int)$locationCheck->fetchColumn()){flash('error','One or more selected locations are inactive or belong to another clinic.');redirect('professional_form',$id?['id'=>$id]:[]);}}
        $data=[$name,$title,$email,$phone,$specialty,$bio];
        $pdo->beginTransaction();try{
            if($id){$pdo->prepare('UPDATE professionals SET user_id=?,name=?,title=?,email=?,phone=?,specialty=?,bio=? WHERE id=? AND clinic_id=?')->execute([$userId?:null,...$data,$id,clinic_id()]);}
            else{$pdo->prepare('INSERT INTO professionals (clinic_id,user_id,name,title,email,phone,specialty,bio,created_at) VALUES (?,?,?,?,?,?,?,?,?)')->execute([clinic_id(),$userId?:null,...$data,date('Y-m-d H:i:s')]);$id=(int)$pdo->lastInsertId();}
            $pdo->prepare('DELETE FROM professional_services WHERE professional_id=? AND clinic_id=?')->execute([$id,clinic_id()]);$ins=$pdo->prepare('INSERT IGNORE INTO professional_services(clinic_id,professional_id,service_id,created_at) VALUES(?,?,?,?)');foreach($serviceIds as $sid){if($sid&&clinic_owns($pdo,'services',$sid))$ins->execute([clinic_id(),$id,$sid,date('Y-m-d H:i:s')]);}
            $pdo->prepare('DELETE FROM professional_locations WHERE professional_id=? AND clinic_id=?')->execute([$id,clinic_id()]);$inl=$pdo->prepare('INSERT IGNORE INTO professional_locations(clinic_id,professional_id,location_id,created_at) VALUES(?,?,?,?)');foreach($locationIds as $lid){if($lid&&clinic_owns($pdo,'locations',$lid))$inl->execute([clinic_id(),$id,$lid,date('Y-m-d H:i:s')]);}
            $pdo->commit();
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();flash('error','Could not save professional assignments.');redirect('professional_form',$id?['id'=>$id]:[]);}
        audit($wasNew?'created':'saved','professional',$id); flash('success','Professional saved.'); redirect('professionals');
    }
    if ($action === 'save_service') {
        $text=static fn(string $key): string=>is_scalar($_POST[$key]??null)?trim((string)$_POST[$key]):'';
        $id=filter_var($text('id'),FILTER_VALIDATE_INT);
        $name=$text('name');$category=$text('category');$description=$text('description');
        $duration=filter_var($text('duration_minutes'),FILTER_VALIDATE_INT);
        $priceRaw=$text('price');$taxRaw=$text('tax_rate');
        $price=$priceRaw!==''&&is_numeric($priceRaw)?(float)$priceRaw:NAN;
        $tax=$taxRaw===''?0.0:(is_numeric($taxRaw)?(float)$taxRaw:NAN);

        if($id===false||$id<0||$name===''||mb_strlen($name)>190||mb_strlen($category)>120||
            mb_strlen($description)>10000||$duration===false||$duration<5||$duration>1440||
            !is_finite($price)||$price<0||$price>9999999999.99||
            !is_finite($tax)||$tax<0||$tax>100){
            flash('error','Enter a valid service name, duration, price and tax rate. The tax rate can be left blank for 0%.');
            redirect('service_form',($id&&$id>0)?['id'=>$id]:[]);
        }

        if($id>0){
            $existing=$pdo->prepare('SELECT COUNT(*) FROM services WHERE id=? AND clinic_id=?');
            $existing->execute([$id,clinic_id()]);
            if(!(int)$existing->fetchColumn()){
                flash('error','Service not found in this clinic.');
                redirect('services');
            }
        }

        $data=[$name,$category,$description,$duration,round($price,2),round($tax,3),isset($_POST['active'])?1:0];
        try{
            if($id>0){
                $pdo->prepare('UPDATE services SET name=?,category=?,description=?,duration_minutes=?,price=?,tax_rate=?,active=? WHERE id=? AND clinic_id=?')
                    ->execute([...$data,$id,clinic_id()]);
            }else{
                $pdo->prepare('INSERT INTO services (clinic_id,name,category,description,duration_minutes,price,tax_rate,active,created_at) VALUES (?,?,?,?,?,?,?,?,?)')
                    ->execute([clinic_id(),...$data,date('Y-m-d H:i:s')]);
                $id=(int)$pdo->lastInsertId();
            }
        }catch(Throwable $e){
            error_log('Clinivexa service save failed: '.$e->getMessage());
            flash('error','Could not save the service. Please try again.');
            redirect('service_form',($id&&$id>0)?['id'=>$id]:[]);
        }
        audit('saved','service',$id);
        flash('success','Service saved.');
        redirect('services');
    }

    if ($action === 'save_appointment') {
        $id=(int)($_POST['id']??0);
        if($id && !clinic_owns($pdo,'appointments',$id)){flash('error','Appointment not found in this clinic.');redirect('appointments');}
        $serviceId=(int)($_POST['service_id']??0);$patientId=(int)($_POST['patient_id']??0);$professionalId=(int)($_POST['professional_id']??0);
        $locationId=(int)($_POST['location_id']??0);$roomId=(int)($_POST['room_id']??0);
        $professionalCheck=$pdo->prepare('SELECT COUNT(*) FROM professionals WHERE id=? AND clinic_id=? AND active=1');$professionalCheck->execute([$professionalId,clinic_id()]);
        if(!clinic_owns($pdo,'patients',$patientId) || !(int)$professionalCheck->fetchColumn() || !clinic_owns($pdo,'services',$serviceId)){
            flash('error','The selected patient, professional, or service does not belong to this clinic.');redirect('appointment_form',$id?['id'=>$id]:[]);
        }
        if($locationId){$locationCheck=$pdo->prepare('SELECT COUNT(*) FROM locations WHERE id=? AND clinic_id=? AND active=1');$locationCheck->execute([$locationId,clinic_id()]);if(!(int)$locationCheck->fetchColumn()){flash('error','The selected location is inactive or does not belong to this clinic.');redirect('appointment_form',$id?['id'=>$id]:[]);}}
        if($roomId){
            $rq=$pdo->prepare('SELECT location_id,active FROM rooms WHERE id=? AND clinic_id=?');$rq->execute([$roomId,clinic_id()]);$roomRow=$rq->fetch();
            if(!$roomRow || !(int)$roomRow['active']){flash('error','The selected room is inactive or does not belong to this clinic.');redirect('appointment_form',$id?['id'=>$id]:[]);}
            $roomLocation=(int)$roomRow['location_id'];
            if($locationId && $roomLocation!==$locationId){flash('error','The selected room belongs to a different location.');redirect('appointment_form',$id?['id'=>$id]:[]);}
            if(!$locationId)$locationId=$roomLocation;
        }
        $st=$pdo->prepare('SELECT duration_minutes FROM services WHERE id=? AND clinic_id=? AND active=1');$st->execute([$serviceId,clinic_id()]);$duration=(int)$st->fetchColumn();
        if($duration<1){flash('error','The selected service is inactive or unavailable.');redirect('appointment_form',$id?['id'=>$id]:[]);}
        $assignmentCheck=$pdo->prepare('SELECT COUNT(*) FROM professional_services WHERE professional_id=? AND clinic_id=? AND service_id=?');$assignmentCheck->execute([$professionalId,clinic_id(),$serviceId]);
        if(!(int)$assignmentCheck->fetchColumn()||($locationId&&!online_booking_professional_eligible($pdo,clinic_id(),$professionalId,$serviceId,$locationId))){flash('error','The professional is not assigned to the selected service and location. Update the professional assignments first.');redirect('appointment_form',$id?['id'=>$id]:[]);}
        $startRaw=(string)($_POST['starts_at']??'');$startDate=DateTime::createFromFormat('!Y-m-d\\TH:i',$startRaw);if(!$startDate||$startDate->format('Y-m-d\\TH:i')!==$startRaw){flash('error','Enter a valid appointment date and time.');redirect('appointment_form',$id?['id'=>$id]:[]);}$startTs=$startDate->getTimestamp();
        $start=date('Y-m-d H:i:s',$startTs); $end=date('Y-m-d H:i:s',$startTs+($duration*60));
        $allowedStatuses=['pending','confirmed','arrived','in_consultation','completed','cancelled','no_show'];$status=(string)($_POST['status']??'pending');if(!in_array($status,$allowedStatuses,true))$status='pending';
        $data=[$patientId,$professionalId,$serviceId,$locationId?:null,$roomId?:null,$start,$end,$status,trim((string)($_POST['room']??'')),trim((string)($_POST['notes']??''))];
        $lockDate=date('Y-m-d',$startTs);$lockHeld=acquire_booking_lock($pdo,clinic_id(),$professionalId,$lockDate,5);
        if(!$lockHeld){flash('error','This appointment time is being updated by another booking. Please try again.');redirect('appointment_form',$id?['id'=>$id]:[]);}
        $roomLockHeld=false;
        if($roomId){$roomLockHeld=acquire_room_booking_lock($pdo,clinic_id(),$roomId,$lockDate,5);if(!$roomLockHeld){release_booking_lock($pdo,clinic_id(),$professionalId,$lockDate);flash('error','This room is being reserved by another appointment. Please try again.');redirect('appointment_form',$id?['id'=>$id]:[]);}}
        try{
            $conflict=$pdo->prepare("SELECT COUNT(*) FROM appointments WHERE clinic_id=? AND professional_id=? AND status NOT IN ('cancelled','no_show') AND id<>? AND starts_at < ? AND ends_at > ?");
            $conflict->execute([clinic_id(),$professionalId,$id,$end,$start]);
            if((int)$conflict->fetchColumn()>0){flash('error','This professional already has an overlapping appointment.');redirect('appointment_form',$id?['id'=>$id]:[]);}
            if($roomId){$rc=$pdo->prepare("SELECT COUNT(*) FROM appointments WHERE clinic_id=? AND room_id=? AND status NOT IN ('cancelled','no_show') AND id<>? AND starts_at < ? AND ends_at > ?");$rc->execute([clinic_id(),$roomId,$id,$end,$start]);if((int)$rc->fetchColumn()>0){flash('error','This room is already reserved during that time.');redirect('appointment_form',$id?['id'=>$id]:[]);}}
            $previousStatus='';if($id){$q=$pdo->prepare('SELECT status FROM appointments WHERE id=? AND clinic_id=?');$q->execute([$id,clinic_id()]);$previousStatus=(string)$q->fetchColumn();}
            if($id){$pdo->prepare('UPDATE appointments SET patient_id=?,professional_id=?,service_id=?,location_id=?,room_id=?,starts_at=?,ends_at=?,status=?,room=?,notes=?,updated_at=? WHERE id=? AND clinic_id=?')->execute([...$data,date('Y-m-d H:i:s'),$id,clinic_id()]);}
            else{$pdo->prepare('INSERT INTO appointments (clinic_id,patient_id,professional_id,service_id,location_id,room_id,starts_at,ends_at,status,room,notes,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([clinic_id(),...$data,auth_user()['id'],date('Y-m-d H:i:s'),date('Y-m-d H:i:s')]);$id=(int)$pdo->lastInsertId();}
            if($previousStatus!==$status&&in_array($status,['confirmed','cancelled'],true))queue_patient_appointment_email($pdo,$id,$status);
        }finally{if($roomLockHeld)release_room_booking_lock($pdo,clinic_id(),$roomId,$lockDate);release_booking_lock($pdo,clinic_id(),$professionalId,$lockDate);}
        create_auto_form_requests_for_appointment($pdo,$id);
        audit('saved','appointment',$id); flash('success','Appointment saved.'); redirect('appointments',['date'=>date('Y-m-d',strtotime($start))]);
    }
    if ($action === 'revoke_appointment_calendar_links') {
        $id=(int)($_POST['appointment_id']??0);
        $check=$pdo->prepare('SELECT id FROM appointments WHERE id=? AND clinic_id=?');
        $check->execute([$id,clinic_id()]);
        if(!$check->fetchColumn()){flash('error','Appointment not found.');redirect('appointments');}
        $q=$pdo->prepare('UPDATE appointment_calendar_links SET revoked_at=? WHERE appointment_id=? AND clinic_id=? AND revoked_at IS NULL');
        $q->execute([date('Y-m-d H:i:s'),$id,clinic_id()]);
        audit('revoked','appointment_calendar_links',$id);
        flash('success','Calendar links revoked.');
        redirect('appointments');
    }
    if ($action === 'update_status') {
        $id=(int)($_POST['id']??0);$status=(string)($_POST['status']??'pending');$allowed=['pending','confirmed','arrived','in_consultation','completed','cancelled','no_show'];if(!in_array($status,$allowed,true)){$status='pending';}
        $q=$pdo->prepare('SELECT status,service_id,location_id,professional_id,starts_at FROM appointments WHERE id=? AND clinic_id=?');$q->execute([$id,clinic_id()]);$previousRow=$q->fetch()?:[];$previous=(string)($previousRow['status']??'');
        $pdo->prepare('UPDATE appointments SET status=?,updated_at=? WHERE id=? AND clinic_id=?')->execute([$status,date('Y-m-d H:i:s'),$id,clinic_id()]); audit('status_changed','appointment',$id,$status);if($previous!==$status&&in_array($status,['confirmed','cancelled'],true))queue_patient_appointment_email($pdo,$id,$status);if($previous!==$status&&$status==='cancelled'&&$previousRow)notify_waitlist_matches($pdo,clinic_id(),(int)$previousRow['service_id'],(int)($previousRow['location_id']??0),(int)$previousRow['professional_id'],(string)$previousRow['starts_at']); flash('success','Appointment status updated.'); $returnFilters=[];foreach(['date','view','professional','location','status_filter','q'] as $key)$returnFilters[$key]=$_POST['return_'.$key]??''; redirect('appointments',appointment_filter_params($returnFilters));
    }
    if ($action === 'save_medical_profile') {
        $pid=(int)$_POST['patient_id'];
        if(!clinic_owns($pdo,'patients',$pid)){flash('error','Patient not found in this clinic.');redirect('patients');}
        $vals=[trim($_POST['blood_type']),trim($_POST['conditions']),trim($_POST['medications']),trim($_POST['surgeries']),trim($_POST['family_history']),trim($_POST['emergency_name']),trim($_POST['emergency_phone']),date('Y-m-d H:i:s')];
        $exists=$pdo->prepare('SELECT id FROM medical_profiles WHERE patient_id=?');$exists->execute([$pid]);$mid=$exists->fetchColumn();
        if($mid){$pdo->prepare('UPDATE medical_profiles SET blood_type=?,conditions=?,medications=?,surgeries=?,family_history=?,emergency_name=?,emergency_phone=?,updated_at=? WHERE patient_id=?')->execute([...$vals,$pid]);}
        else{$pdo->prepare('INSERT INTO medical_profiles (patient_id,blood_type,conditions,medications,surgeries,family_history,emergency_name,emergency_phone,updated_at) VALUES (?,?,?,?,?,?,?,?,?)')->execute([$pid,...$vals]);}
        audit('saved','medical_profile',$pid);flash('success','Medical profile saved.');redirect('patient_clinical',['id'=>$pid]);
    }
    if ($action === 'save_consultation') {
        $id=(int)($_POST['id']??0);$pid=(int)($_POST['patient_id']??0);$now=date('Y-m-d H:i:s');
        $status=is_string($_POST['status']??null)?$_POST['status']:'';
        $followUpRaw=is_string($_POST['follow_up_date']??null)?trim($_POST['follow_up_date']):'';
        $followUpDate=null;
        if($followUpRaw!==''){$parsedFollowUp=DateTime::createFromFormat('!Y-m-d',$followUpRaw);if(!$parsedFollowUp||$parsedFollowUp->format('Y-m-d')!==$followUpRaw){flash('error','Enter a valid follow-up date.');redirect('consultation_form',$id?['id'=>$id]:[]);}$followUpDate=$followUpRaw;}
        if(!in_array($status,['draft','signed'],true)){flash('error','Select a valid consultation status.');redirect('consultation_form',$id?['id'=>$id]:[]);}
        $appointmentId=($_POST['appointment_id']??'')!==''?(int)$_POST['appointment_id']:null;$professionalId=(int)($_POST['professional_id']??0);
        $appointmentMatchesPatient=true;
        if($appointmentId){$check=$pdo->prepare('SELECT id FROM appointments WHERE id=? AND clinic_id=? AND patient_id=?');$check->execute([$appointmentId,clinic_id(),$pid]);$appointmentMatchesPatient=(bool)$check->fetchColumn();}
        if(!clinic_owns($pdo,'patients',$pid)||!clinic_owns($pdo,'professionals',$professionalId)||!$appointmentMatchesPatient){flash('error','Invalid patient, professional, or appointment for this clinic.');redirect('patient_clinical',['id'=>$pid]);}
        $data=[$pid,$appointmentId,$professionalId,trim((string)($_POST['reason']??'')),trim((string)($_POST['assessment']??'')),trim((string)($_POST['treatment']??'')),trim((string)($_POST['recommendations']??'')),$followUpDate,$status];
        if($id){$old=$pdo->prepare('SELECT status FROM consultations WHERE id=? AND clinic_id=?');$old->execute([$id,clinic_id()]);if($old->fetchColumn()==='signed'){flash('error','Signed consultations are locked.');redirect('consultation_form',['id'=>$id]);}$pdo->prepare('UPDATE consultations SET patient_id=?,appointment_id=?,professional_id=?,reason=?,assessment=?,treatment=?,recommendations=?,follow_up_date=?,status=?,signed_at=?,updated_at=? WHERE id=? AND clinic_id=?')->execute([...$data,$status==='signed'?$now:null,$now,$id,clinic_id()]);}
        else{$pdo->prepare('INSERT INTO consultations (clinic_id,patient_id,appointment_id,professional_id,reason,assessment,treatment,recommendations,follow_up_date,status,signed_at,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([clinic_id(),...$data,$status==='signed'?$now:null,auth_user()['id'],$now,$now]);$id=(int)$pdo->lastInsertId();}
        audit('saved','consultation',$id);flash('success','Consultation saved.');redirect('patient_clinical',['id'=>$pid]);
    }
    if ($action === 'save_consent') {
        $pid=(int)$_POST['patient_id'];$now=date('Y-m-d H:i:s');$consultationId=($_POST['consultation_id']??'')!==''?(int)$_POST['consultation_id']:null;
        $consultationMatchesPatient=true;
        if($consultationId){$check=$pdo->prepare('SELECT id FROM consultations WHERE id=? AND clinic_id=? AND patient_id=?');$check->execute([$consultationId,clinic_id(),$pid]);$consultationMatchesPatient=(bool)$check->fetchColumn();}
        if(!clinic_owns($pdo,'patients',$pid)||!$consultationMatchesPatient){flash('error','Invalid patient or consultation for this clinic.');redirect('patients');}
        $pdo->prepare('INSERT INTO consent_forms (clinic_id,patient_id,consultation_id,title,content,signer_name,signature_text,signed_at,created_at) VALUES (?,?,?,?,?,?,?,?,?)')->execute([clinic_id(),$pid,$consultationId,trim($_POST['title']),trim($_POST['content']),trim($_POST['signer_name']),trim($_POST['signature_text']),$now,$now]);
        audit('signed','consent',(int)$pdo->lastInsertId());flash('success','Consent signed and locked.');redirect('patient_clinical',['id'=>$pid]);
    }
    if ($action === 'upload_photo') {
        $pid=(int)$_POST['patient_id'];$consultationId=($_POST['consultation_id']??'')!==''?(int)$_POST['consultation_id']:null;
        $consultationMatchesPatient=true;
        if($consultationId){$check=$pdo->prepare('SELECT id FROM consultations WHERE id=? AND clinic_id=? AND patient_id=?');$check->execute([$consultationId,clinic_id(),$pid]);$consultationMatchesPatient=(bool)$check->fetchColumn();}
        if(!clinic_owns($pdo,'patients',$pid)||!$consultationMatchesPatient){flash('error','Invalid patient or consultation for this clinic.');redirect('patients');}
        if(empty($_FILES['photo']['tmp_name']) || !is_uploaded_file($_FILES['photo']['tmp_name'])){flash('error','Select an image.');redirect('patient_clinical',['id'=>$pid]);}
        $mime=mime_content_type($_FILES['photo']['tmp_name']);$allowed=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
        if(!isset($allowed[$mime])){flash('error','Only JPG, PNG or WEBP images are allowed.');redirect('patient_clinical',['id'=>$pid]);}
        if($_FILES['photo']['size']>8*1024*1024){flash('error','Image must be under 8 MB.');redirect('patient_clinical',['id'=>$pid]);}
        $size=(int)($_FILES['photo']['size']??0);$clinic=current_clinic();$limit=(int)($clinic['storage_mb']??0)*1048576;if(storage_used_bytes(clinic_id())+$size>$limit){flash('error','Clinic storage limit reached. Upgrade the subscription or remove files.');redirect('patient_clinical',['id'=>$pid]);}
        $name=bin2hex(random_bytes(16)).'.'.$allowed[$mime];
        $dir=app_path('uploads/patients').'/'.$pid;
        if(!is_dir($dir)&&!mkdir($dir,0775,true)&&!is_dir($dir)){flash('error','Could not prepare secure photo storage.');redirect('patient_clinical',['id'=>$pid]);}
        $filePath=$dir.'/'.$name;
        if(!move_uploaded_file($_FILES['photo']['tmp_name'],$filePath)){flash('error','Could not store the uploaded photo. Please try again.');redirect('patient_clinical',['id'=>$pid]);}
        try{
            $pdo->prepare('INSERT INTO patient_photos (clinic_id,patient_id,consultation_id,category,body_area,filename,original_name,notes,file_size,uploaded_by,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)')->execute([clinic_id(),$pid,$consultationId,$_POST['category'],trim($_POST['body_area']),$name,$_FILES['photo']['name'],trim($_POST['notes']),$size,auth_user()['id'],date('Y-m-d H:i:s')]);
        }catch(Throwable $e){
            @unlink($filePath);
            error_log('Clinivexa patient photo save failed: '.$e->getMessage());
            flash('error','Could not save the clinical photo. Please try again.');
            redirect('patient_clinical',['id'=>$pid]);
        }
        audit('uploaded','patient_photo',(int)$pdo->lastInsertId());flash('success','Clinical photo uploaded.');redirect('patient_clinical',['id'=>$pid]);
    }

    if ($action === 'create_sale') {
        $pid=(int)($_POST['patient_id']??0);
        $appointmentId=($_POST['appointment_id']??'')!==''?(int)$_POST['appointment_id']:null;
        $professionalId=($_POST['professional_id']??'')!==''?(int)$_POST['professional_id']:null;
        $serviceIds=$_POST['service_id']??[];
        $qtys=$_POST['quantity']??[];
        if(!is_array($serviceIds)||!is_array($qtys)){flash('error','Choose valid services and quantities.');redirect('checkout');}
        $discountRaw=$_POST['discount_total']??'0';
        if(!is_scalar($discountRaw)||!is_numeric($discountRaw)||!is_finite((float)$discountRaw)||(float)$discountRaw<0){flash('error','Enter a valid non-negative discount.');redirect('checkout');}
        $discount=round((float)$discountRaw,2);
        $fiscalRequested=(($_POST['fiscal_invoice_requested']??'0')==='1');
        if($fiscalRequested){$clinic=current_clinic()?:[];if(!clinic_fiscal_invoicing_enabled($clinic)){flash('error','This patient requested a fiscal invoice, but Clinivexa fiscal invoicing is disabled for this clinic.');redirect('checkout');}if(trim((string)($clinic['tax_number']??''))===''){flash('error','This patient requested a fiscal invoice. Add the clinic tax registration number first.');redirect('checkout');}$conn=clinic_fiscal_connection($pdo,clinic_id());$summary=clinic_fiscal_connection_summary($conn,(string)($clinic['country_code']??'OTHER'));if(($summary['status']??'')!=='validated_locally'){flash('error','This patient requested a fiscal invoice. Save and test the clinic provider connection before continuing.');redirect('checkout');}}
        if(!$pid || !clinic_owns($pdo,'patients',$pid) || !$serviceIds){flash('error','Select a valid patient and at least one service.');redirect('checkout');}
        if($appointmentId){$appointmentCheck=$pdo->prepare('SELECT patient_id FROM appointments WHERE id=? AND clinic_id=?');$appointmentCheck->execute([$appointmentId,clinic_id()]);$appointmentRow=$appointmentCheck->fetch();if(!$appointmentRow||(int)$appointmentRow['patient_id']!==$pid){flash('error','The selected appointment does not belong to this patient and clinic.');redirect('checkout');}}
        if($professionalId){$professionalCheck=$pdo->prepare('SELECT COUNT(*) FROM professionals WHERE id=? AND clinic_id=? AND active=1');$professionalCheck->execute([$professionalId,clinic_id()]);if(!(int)$professionalCheck->fetchColumn()){flash('error','Select an active professional in this clinic.');redirect('checkout');}}
        $now=date('Y-m-d H:i:s');$saleCurrency=currency_for_sale_context($pdo,$appointmentId);
        $clinic=current_clinic()?:[];$invoicePrefix=invoice_prefix_for_country((string)($clinic['country_code']??'OTHER'));
        if($appointmentId){$iq=$pdo->prepare('SELECT l.country FROM appointments a LEFT JOIN locations l ON l.id=a.location_id AND l.clinic_id=a.clinic_id WHERE a.id=? AND a.clinic_id=?');$iq->execute([$appointmentId,clinic_id()]);$locCountry=trim((string)$iq->fetchColumn());if($locCountry!=='')$invoicePrefix=invoice_prefix_for_country($locCountry);}
        $invoicePrefix=preg_replace('/[^A-Z0-9-]/','',strtoupper($invoicePrefix))?:'INV';
        $invoice=$invoicePrefix.'-'.date('Ymd').'-'.strtoupper(bin2hex(random_bytes(3)));
        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO sales (clinic_id,patient_id,appointment_id,professional_id,invoice_number,currency,status,fiscal_invoice_requested,fiscal_status,discount_total,notes,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([clinic_id(),$pid,$appointmentId,$professionalId,$invoice,$saleCurrency,'open',$fiscalRequested?1:0,$fiscalRequested?'requested':'not_requested',$discount,trim($_POST['notes']??''),auth_user()['id'],$now,$now]);
            $saleId=(int)$pdo->lastInsertId();$subtotal=0.0;$tax=0.0;$valid=0;$invoiceLines=[];
            foreach($serviceIds as $i=>$sid){
                $sid=(int)$sid;if($sid<1)continue;
                $rawQty=$qtys[$i]??1;
                if(!is_scalar($rawQty)||!is_numeric($rawQty)||!is_finite((float)$rawQty)||(float)$rawQty<=0)throw new RuntimeException('Enter a valid quantity for each selected service.');
                $quantity=(float)$rawQty;
                $st=$pdo->prepare('SELECT name,price,tax_rate FROM services WHERE id=? AND clinic_id=? AND active=1');$st->execute([$sid,clinic_id()]);$sv=$st->fetch();if(!$sv)continue;
                $price=(float)$sv['price'];$rate=(float)$sv['tax_rate'];
                if(!is_finite($price)||$price<0||!is_finite($rate)||$rate<0||$rate>100)throw new RuntimeException('A selected service has invalid price or tax settings.');
                $lineSubtotal=round($quantity*$price,2);$subtotal=round($subtotal+$lineSubtotal,2);$valid++;
                $invoiceLines[]=['service_id'=>$sid,'description'=>(string)$sv['name'],'quantity'=>$quantity,'unit_price'=>$price,'tax_rate'=>$rate,'subtotal'=>$lineSubtotal];
            }
            if(!$valid)throw new RuntimeException('No valid services were selected.');
            $invoiceLines=allocate_checkout_discount($invoiceLines,$discount);
            foreach($invoiceLines as $line){
                $taxableBase=(float)$line['taxable_base_after_discount'];
                $lineTax=round($taxableBase*((float)$line['tax_rate']/100),2);
                $lineTotal=round($taxableBase+$lineTax,2);$tax=round($tax+$lineTax,2);
                $pdo->prepare('INSERT INTO sale_items (sale_id,item_type,service_id,description,quantity,unit_price,tax_rate,line_subtotal,line_tax,line_total) VALUES (?,?,?,?,?,?,?,?,?,?)')
                    ->execute([$saleId,'service',$line['service_id'],$line['description'],$line['quantity'],$line['unit_price'],$line['tax_rate'],$line['subtotal'],$lineTax,$lineTotal]);
            }
            $total=round(max(0,$subtotal-$discount+$tax),2);
            $saleStatus=$total<=0.001?'paid':'open';
            $pdo->prepare('UPDATE sales SET subtotal=?,tax_total=?,total=?,status=? WHERE id=?')
                ->execute([$subtotal,$tax,$total,$saleStatus,$saleId]);
            $paymentRaw=$_POST['payment_amount']??'0';
            if(!is_scalar($paymentRaw)||!is_numeric($paymentRaw)||!is_finite((float)$paymentRaw)||(float)$paymentRaw<0)throw new RuntimeException('Enter a valid payment amount.');
            $paymentAmount=round((float)$paymentRaw,2);
            $paymentMethod=(string)($_POST['payment_method']??'cash');
            if($paymentAmount>0){
                if($paymentAmount>$total+0.001)throw new RuntimeException('Payment cannot exceed the invoice total.');
                if(!valid_checkout_payment_method($paymentMethod))throw new RuntimeException('Select a valid payment method.');
                $reference=trim((string)($_POST['payment_reference']??''));$paymentNotes=trim((string)($_POST['payment_notes']??''));
                $pdo->prepare('INSERT INTO payments (clinic_id,sale_id,amount,method,reference,notes,status,received_by,created_at) VALUES (?,?,?,?,?,?,?,?,?)')->execute([clinic_id(),$saleId,$paymentAmount,$paymentMethod,$reference,$paymentNotes,'completed',auth_user()['id'],$now]);
                $saleStatus=$paymentAmount+0.001 >= $total ? 'paid' : 'partial';$pdo->prepare('UPDATE sales SET status=?,updated_at=? WHERE id=?')->execute([$saleStatus,$now,$saleId]);
            }
            if($fiscalRequested){$recordId=prepare_fiscal_readiness_record($pdo,clinic_id(),$saleId);$pdo->prepare('UPDATE sales SET fiscal_status=? WHERE id=?')->execute(['prepared_local',$saleId]);}
            $pdo->commit();audit('created','sale',$saleId,$invoice.' '.$saleCurrency);
            if($paymentAmount>0)audit('payment_added','sale',$saleId,payment_method_label($paymentMethod).' · '.money($paymentAmount,$saleCurrency));
            flash('success',$fiscalRequested?'Checkout created and the fiscal request was locked into the local fiscal record. Official provider transmission is still connector-dependent.':($paymentAmount>0?'Checkout and payment recorded.':'Checkout created.'));
            redirect('sale_view',['id'=>$saleId]);
        } catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();flash('error','Could not create checkout: '.$e->getMessage());redirect('checkout');}
    }
    if ($action === 'add_payment') {
        $saleId=(int)($_POST['sale_id']??0);$amount=max(0,(float)($_POST['amount']??0));$method=(string)($_POST['method']??'cash');
        if($amount<=0){flash('error','Payment must be greater than zero.');redirect('sale_view',['id'=>$saleId]);}
        if(!valid_checkout_payment_method($method)){flash('error','Select a valid payment method.');redirect('sale_view',['id'=>$saleId]);}
        try {
            $pdo->beginTransaction();
            $lock=$pdo->prepare('SELECT id FROM sales WHERE id=? AND clinic_id=? FOR UPDATE');
            $lock->execute([$saleId,clinic_id()]);
            if(!$lock->fetchColumn()){$pdo->rollBack();flash('error','Sale not found.');redirect('sales');}
            $s=$pdo->prepare("SELECT s.total,s.currency,COALESCE((SELECT SUM(amount) FROM payments WHERE sale_id=s.id AND clinic_id=s.clinic_id AND status='completed'),0)-COALESCE((SELECT SUM(r.amount) FROM refunds r JOIN payments p ON p.id=r.payment_id AND p.clinic_id=r.clinic_id WHERE p.sale_id=s.id AND p.clinic_id=s.clinic_id),0) paid FROM sales s WHERE s.id=? AND s.clinic_id=?");
            $s->execute([$saleId,clinic_id()]);$sale=$s->fetch();
            if(!$sale){$pdo->rollBack();flash('error','Sale not found.');redirect('sales');}
            $balance=max(0,(float)$sale['total']-(float)$sale['paid']);
            if($amount>$balance+0.001){$pdo->rollBack();flash('error','Payment cannot exceed the remaining balance.');redirect('sale_view',['id'=>$saleId]);}
            $pdo->prepare('INSERT INTO payments (clinic_id,sale_id,amount,method,reference,notes,status,received_by,created_at) VALUES (?,?,?,?,?,?,?,?,?)')->execute([clinic_id(),$saleId,$amount,$method,trim($_POST['reference']??''),trim($_POST['notes']??''),'completed',auth_user()['id'],date('Y-m-d H:i:s')]);
            $newPaid=(float)$sale['paid']+$amount;$status=$newPaid+0.001>=(float)$sale['total']?'paid':'partial';
            $pdo->prepare('UPDATE sales SET status=?,updated_at=? WHERE id=? AND clinic_id=?')->execute([$status,date('Y-m-d H:i:s'),$saleId,clinic_id()]);
            $pdo->commit();
        } catch(Throwable $e) {
            if($pdo->inTransaction())$pdo->rollBack();
            error_log('Clinivexa payment recording failed: '.$e->getMessage());
            flash('error','Could not record payment. Please try again.');
            redirect('sale_view',['id'=>$saleId]);
        }
        audit('payment_added','sale',$saleId,money($amount,valid_currency((string)($sale['currency']??clinic_currency()))));
        flash('success','Payment recorded.');redirect('sale_view',['id'=>$saleId]);
    }
    if ($action === 'refund_payment') {
        $paymentId=(int)($_POST['payment_id']??0);$amount=max(0,(float)($_POST['amount']??0));
        if($amount<=0){flash('error','Refund amount must be greater than zero.');redirect('sales');}
        $lookup=$pdo->prepare('SELECT sale_id FROM payments WHERE id=? AND clinic_id=?');
        $lookup->execute([$paymentId,clinic_id()]);$saleId=(int)$lookup->fetchColumn();
        if(!$saleId){flash('error','Payment not found.');redirect('sales');}
        try {
            $pdo->beginTransaction();
            $saleLock=$pdo->prepare('SELECT id FROM sales WHERE id=? AND clinic_id=? FOR UPDATE');
            $saleLock->execute([$saleId,clinic_id()]);
            if(!$saleLock->fetchColumn()){$pdo->rollBack();flash('error','Sale not found.');redirect('sales');}
            $q=$pdo->prepare('SELECT p.*,COALESCE((SELECT SUM(amount) FROM refunds WHERE payment_id=p.id AND clinic_id=p.clinic_id),0) refunded FROM payments p WHERE p.id=? AND p.clinic_id=? AND p.sale_id=? FOR UPDATE');
            $q->execute([$paymentId,clinic_id(),$saleId]);$pay=$q->fetch();
            if(!$pay||($pay['status']??'')!=='completed'||$amount>((float)$pay['amount']-(float)$pay['refunded'])+0.001){$pdo->rollBack();flash('error','Invalid refund amount or payment status.');redirect('sales');}
            if(($pay['method']??'')==='online_card'){$pdo->rollBack();flash('error','This legacy Stripe patient payment must be refunded through the original Stripe account.');redirect('sale_view',['id'=>$saleId]);}
            $reason=trim($_POST['reason']??'Refund');
            $pdo->prepare('INSERT INTO refunds (clinic_id,payment_id,amount,reason,created_by,created_at) VALUES (?,?,?,?,?,?)')->execute([clinic_id(),$paymentId,$amount,$reason,auth_user()['id'],date('Y-m-d H:i:s')]);
            $tot=sale_totals($pdo,$saleId);$status=((float)($tot['balance']??0)>0.001)?'partial':'paid';
            $pdo->prepare('UPDATE sales SET status=?,updated_at=? WHERE id=? AND clinic_id=?')->execute([$status,date('Y-m-d H:i:s'),$saleId,clinic_id()]);
            $pdo->commit();
        } catch(Throwable $e) {
            if($pdo->inTransaction())$pdo->rollBack();
            error_log('Clinivexa refund recording failed: '.$e->getMessage());
            flash('error','Could not record refund. Please try again.');
            redirect('sale_view',['id'=>$saleId]);
        }
        audit('refunded','payment',$paymentId,money($amount,valid_currency((string)($tot['currency']??clinic_currency()))));
        flash('success','Refund recorded.');redirect('sale_view',['id'=>$saleId]);
    }
    if ($action === 'save_package') {
        $id=(int)($_POST['id']??0);$serviceId=(int)($_POST['service_id']??0);$name=trim((string)($_POST['name']??''));$sessions=filter_var($_POST['sessions']??null,FILTER_VALIDATE_INT);$validity=filter_var($_POST['validity_days']??null,FILTER_VALIDATE_INT);$priceRaw=trim((string)($_POST['price']??''));$price=is_numeric($priceRaw)?(float)$priceRaw:NAN;
        $serviceCheck=$pdo->prepare('SELECT COUNT(*) FROM services WHERE id=? AND clinic_id=? AND active=1');$serviceCheck->execute([$serviceId,clinic_id()]);
        if(!(int)$serviceCheck->fetchColumn()){flash('error','Select an active service in this clinic.');redirect('packages');}
        if($name===''||mb_strlen($name)>190||$sessions===false||$sessions<1||$sessions>10000||$validity===false||$validity<1||$validity>3650||!is_finite($price)||$price<0||$price>9999999999.99){flash('error','Enter a valid name, price, session count and validity period.');redirect('packages');}
        if($id){$existing=$pdo->prepare('SELECT COUNT(*) FROM packages WHERE id=? AND clinic_id=?');$existing->execute([$id,clinic_id()]);if(!(int)$existing->fetchColumn()){flash('error','Package not found in this clinic.');redirect('packages');}}
        $data=[$name,$serviceId,$sessions,round($price,2),$validity];
        if($id){$pdo->prepare('UPDATE packages SET name=?,service_id=?,sessions=?,price=?,validity_days=? WHERE id=? AND clinic_id=?')->execute([...$data,$id,clinic_id()]);}
        else{$pdo->prepare('INSERT INTO packages (clinic_id,name,service_id,sessions,price,validity_days,created_at) VALUES (?,?,?,?,?,?,?)')->execute([clinic_id(),...$data,date('Y-m-d H:i:s')]);$id=(int)$pdo->lastInsertId();}
        audit('saved','package',$id);flash('success','Package saved.');redirect('packages');
    }
    if ($action === 'assign_package') {
        $packageId=(int)($_POST['package_id']??0);$pid=(int)($_POST['patient_id']??0);
        if(!clinic_owns($pdo,'patients',$pid)){flash('error','Patient not found in this clinic.');redirect('packages');}$q=$pdo->prepare('SELECT * FROM packages WHERE id=? AND clinic_id=? AND active=1');$q->execute([$packageId,clinic_id()]);$pkg=$q->fetch();
        if(!$pkg){flash('error','Package not found.');redirect('packages');}
        $purchased=trim((string)($_POST['purchased_at']??''));$purchaseDate=DateTime::createFromFormat('!Y-m-d',$purchased);if(!$purchaseDate||$purchaseDate->format('Y-m-d')!==$purchased||$purchased>date('Y-m-d')){flash('error','Choose a valid purchase date that is not in the future.');redirect('packages');}$expires=date('Y-m-d',strtotime($purchased.' +'.(int)$pkg['validity_days'].' days'));
        $pdo->prepare('INSERT INTO patient_packages (clinic_id,patient_id,package_id,sessions_total,sessions_used,purchased_at,expires_at,status) VALUES (?,?,?,?,?,?,?,?)')->execute([clinic_id(),$pid,$packageId,$pkg['sessions'],0,$purchased,$expires,'active']);audit('assigned','patient_package',(int)$pdo->lastInsertId());flash('success','Package assigned to patient.');redirect('packages');
    }
    if ($action === 'redeem_package') {
        $id=(int)($_POST['patient_package_id']??0);
        $appointmentId=($_POST['appointment_id']??'')!==''?(int)$_POST['appointment_id']:null;
        $now=date('Y-m-d H:i:s');
        $today=date('Y-m-d');
        try {
            $pdo->beginTransaction();
            $q=$pdo->prepare('SELECT * FROM patient_packages WHERE id=? AND clinic_id=? FOR UPDATE');
            $q->execute([$id,clinic_id()]);
            $pp=$q->fetch();

            if(!$pp || $pp['status']!=='active' ||
               (int)$pp['sessions_used'] >= (int)$pp['sessions_total'] ||
               (!empty($pp['expires_at']) && (string)$pp['expires_at'] < $today)) {
                $pdo->rollBack();
                flash('error','No unexpired package sessions are available.');
                redirect('packages');
            }

            if($appointmentId) {
                $check=$pdo->prepare('SELECT a.patient_id,a.service_id,pk.service_id package_service_id FROM appointments a JOIN packages pk ON pk.id=? AND pk.clinic_id=a.clinic_id WHERE a.id=? AND a.clinic_id=?');
                $check->execute([$pp['package_id'],$appointmentId,clinic_id()]);
                $appointment=$check->fetch(PDO::FETCH_ASSOC);
                if(!$appointment || (int)$appointment['patient_id']!==(int)$pp['patient_id']) {
                    $pdo->rollBack();
                    flash('error','The selected appointment does not belong to this patient and clinic.');
                    redirect('packages');
                }
                if((int)$appointment['service_id']!==(int)$appointment['package_service_id']) {
                    $pdo->rollBack();
                    flash('error','The appointment service does not match this package.');
                    redirect('packages');
                }
            }

            $used=(int)$pp['sessions_used']+1;
            $status=$used >= (int)$pp['sessions_total'] ? 'completed' : 'active';
            $update=$pdo->prepare('UPDATE patient_packages SET sessions_used=?,status=? WHERE id=? AND clinic_id=? AND status=? AND sessions_used=?');
            $update->execute([$used,$status,$id,clinic_id(),'active',(int)$pp['sessions_used']]);
            if($update->rowCount()!==1) throw new RuntimeException('Package session could not be claimed.');

            $pdo->prepare('INSERT INTO package_redemptions (patient_package_id,appointment_id,redeemed_by,redeemed_at,notes) VALUES (?,?,?,?,?)')
                ->execute([$id,$appointmentId,(int)auth_user()['id'],$now,trim((string)($_POST['notes']??''))]);
            $pdo->commit();
        } catch(Throwable $e) {
            if($pdo->inTransaction()) $pdo->rollBack();
            error_log('Clinivexa package redemption failed: '.$e->getMessage());
            flash('error','Could not redeem the package session. Please try again.');
            redirect('packages');
        }

        audit('redeemed','patient_package',$id);
        flash('success','One package session redeemed.');
        redirect('packages');
    }
    if ($action === 'save_location') {
        $id=(int)($_POST['id']??0);$name=trim($_POST['name']??'');
        if(!$name){flash('error','Location name is required.');redirect('location_form',$id?['id'=>$id]:[]);}
        $plan=current_clinic();$limit=(int)($plan['max_locations']??1);$willBeActive=isset($_POST['active']);$wasActive=false;
        if($id){$q=$pdo->prepare('SELECT active FROM locations WHERE id=? AND clinic_id=?');$q->execute([$id,clinic_id()]);$existingActive=$q->fetchColumn();if($existingActive===false){flash('error','Location not found in this clinic.');redirect('locations');}$wasActive=(bool)$existingActive;}
        if($willBeActive&&(!$id||!$wasActive)){$q=$pdo->prepare('SELECT COUNT(*) FROM locations WHERE clinic_id=? AND active=1');$q->execute([clinic_id()]);if((int)$q->fetchColumn()>=$limit){flash('error','Your plan location limit has been reached.');redirect('locations');}}
        $country=valid_country_code((string)($_POST['country']??'OTHER'));$timezone=valid_timezone((string)($_POST['timezone']??'UTC'));$currency=valid_currency((string)($_POST['currency']??clinic_currency()));$email=trim((string)($_POST['email']??''));if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL)){flash('error','Enter a valid location email.');redirect('location_form',$id?['id'=>$id]:[]);}$prefix=invoice_prefix_for_country($country);
        $data=[$name,trim($_POST['code']??''),trim($_POST['address']??''),trim($_POST['city']??''),trim($_POST['province']??''),trim($_POST['postal_code']??''),$country,trim($_POST['phone']??''),$email,$timezone,$currency,$prefix,trim($_POST['opening_hours']??''),$willBeActive?1:0];
        if($id){$pdo->prepare('UPDATE locations SET name=?,code=?,address=?,city=?,province=?,postal_code=?,country=?,phone=?,email=?,timezone=?,currency=?,invoice_prefix=?,opening_hours=?,active=?,updated_at=? WHERE id=? AND clinic_id=?')->execute([...$data,date('Y-m-d H:i:s'),$id,clinic_id()]);}
        else{$pdo->prepare('INSERT INTO locations(clinic_id,name,code,address,city,province,postal_code,country,phone,email,timezone,currency,invoice_prefix,opening_hours,active,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([clinic_id(),...$data,date('Y-m-d H:i:s'),date('Y-m-d H:i:s')]);$id=(int)$pdo->lastInsertId();}
        audit('saved','location',$id);flash('success','Location saved.');redirect('locations');
    }
    if ($action === 'delete_location') {
        $id=(int)($_POST['id']??0);$q=$pdo->prepare('SELECT COUNT(*) FROM appointments WHERE location_id=? AND clinic_id=?');$q->execute([$id,clinic_id()]);
        if((int)$q->fetchColumn()>0){$pdo->prepare('UPDATE locations SET active=0 WHERE id=? AND clinic_id=?')->execute([$id,clinic_id()]);flash('success','Location archived because appointments are linked.');}
        else{$pdo->prepare('DELETE FROM locations WHERE id=? AND clinic_id=?')->execute([$id,clinic_id()]);flash('success','Location deleted.');}
        audit('deleted','location',$id);redirect('locations');
    }
    if ($action === 'save_room') {
        $id=(int)($_POST['id']??0);
        $locationId=filter_var($_POST['location_id']??null,FILTER_VALIDATE_INT);
        $text=static function(string $key): string {
            $value=$_POST[$key]??'';
            return is_scalar($value)?trim((string)$value):'';
        };
        $name=$text('name');
        $roomType=$text('room_type')?:'Treatment room';
        $equipment=$text('equipment');
        $capacity=filter_var($_POST['capacity']??null,FILTER_VALIDATE_INT);

        if($id>0&&!clinic_owns($pdo,'rooms',$id)){
            flash('error','Room not found in this clinic.');
            redirect('rooms');
        }
        if($locationId===false||$locationId<1){
            flash('error','Select an active location in this clinic.');
            redirect('room_form',$id?['id'=>$id]:[]);
        }
        $locationCheck=$pdo->prepare('SELECT COUNT(*) FROM locations WHERE id=? AND clinic_id=? AND active=1');
        $locationCheck->execute([$locationId,clinic_id()]);
        if(!(int)$locationCheck->fetchColumn()){
            flash('error','Select an active location in this clinic.');
            redirect('room_form',$id?['id'=>$id]:[]);
        }
        if($name===''||mb_strlen($name)>190||mb_strlen($roomType)>120||
            mb_strlen($equipment)>5000||$capacity===false||$capacity<1||$capacity>1000){
            flash('error','Enter a valid room name, type, capacity and equipment description.');
            redirect('room_form',$id?['id'=>$id]:[]);
        }

        $data=[(int)$locationId,$name,$roomType,$capacity,$equipment,isset($_POST['active'])?1:0];
        try{
            if($id){
                $pdo->prepare('UPDATE rooms SET location_id=?,name=?,room_type=?,capacity=?,equipment=?,active=? WHERE id=? AND clinic_id=?')
                    ->execute([...$data,$id,clinic_id()]);
            }else{
                $pdo->prepare('INSERT INTO rooms(clinic_id,location_id,name,room_type,capacity,equipment,active,created_at) VALUES(?,?,?,?,?,?,?,?)')
                    ->execute([clinic_id(),...$data,date('Y-m-d H:i:s')]);
                $id=(int)$pdo->lastInsertId();
            }
        }catch(Throwable $e){
            error_log('Clinivexa room save failed: '.$e->getMessage());
            flash('error','Could not save the room. Please try again.');
            redirect('room_form',$id?['id'=>$id]:[]);
        }
        audit('saved','room',$id);
        flash('success','Room saved.');
        redirect('rooms');
    }

if ($action === 'delete_room') {
        $id=(int)($_POST['id']??0);
        if($id<1||!clinic_owns($pdo,'rooms',$id)){
            flash('error','Room not found in this clinic.');
            redirect('rooms');
        }
        try{
            $pdo->prepare('UPDATE rooms SET active=0 WHERE id=? AND clinic_id=?')
                ->execute([$id,clinic_id()]);
        }catch(Throwable $e){
            error_log('Clinivexa room archive failed: '.$e->getMessage());
            flash('error','Could not archive the room. Please try again.');
            redirect('rooms');
        }
        audit('archived','room',$id);
        flash('success','Room archived.');
        redirect('rooms');
    }

if ($action === 'save_schedule') {
        $professionalId=(int)($_POST['professional_id']??0);$lid=(int)($_POST['location_id']??0);$day=(int)($_POST['day_of_week']??-1);
        $pq=$pdo->prepare('SELECT id,user_id FROM professionals WHERE id=? AND clinic_id=? AND active=1');$pq->execute([$professionalId,clinic_id()]);$professional=$pq->fetch();
        $locationCheck=$pdo->prepare('SELECT COUNT(*) FROM locations WHERE id=? AND clinic_id=? AND active=1');$locationCheck->execute([$lid,clinic_id()]);if(!$professional||!(int)$locationCheck->fetchColumn()||$day<0||$day>6){flash('error','Select an active clinic professional, location, and valid weekday.');redirect('staff_schedule');}
        $start=(string)($_POST['start_time']??'09:00');$end=(string)($_POST['end_time']??'17:00');$bs=(string)($_POST['break_start']??'');$be=(string)($_POST['break_end']??'');
        $timePattern='/^(?:[01]\\d|2[0-3]):[0-5]\\d$/D';$maxAppointments=filter_var($_POST['max_appointments']??null,FILTER_VALIDATE_INT);if(isset($_POST['working'])&&(!preg_match($timePattern,$start)||!preg_match($timePattern,$end)||$start>=$end||(($bs==='')!==($be===''))||($bs!==''&&(!preg_match($timePattern,$bs)||!preg_match($timePattern,$be)||$bs>=$be||$bs<$start||$be>$end))||$maxAppointments===false||$maxAppointments<1||$maxAppointments>99)){flash('error','Working hours, break times, or daily capacity are invalid.');redirect('staff_schedule',['professional_id'=>$professionalId]);}
        $pdo->beginTransaction();try{$pdo->prepare('DELETE FROM staff_schedules WHERE clinic_id=? AND professional_id=? AND location_id=? AND day_of_week=?')->execute([clinic_id(),$professionalId,$lid,$day]);if(isset($_POST['working'])){$pdo->prepare('INSERT IGNORE INTO professional_locations (clinic_id,professional_id,location_id,created_at) VALUES(?,?,?,?)')->execute([clinic_id(),$professionalId,$lid,date('Y-m-d H:i:s')]);$pdo->prepare('INSERT INTO staff_schedules(clinic_id,professional_id,user_id,location_id,day_of_week,start_time,end_time,break_start,break_end,max_appointments,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)')->execute([clinic_id(),$professionalId,((int)$professional['user_id'])?:null,$lid,$day,$start,$end,$bs?:null,$be?:null,$maxAppointments,date('Y-m-d H:i:s')]);}$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('Clinivexa staff schedule save failed: '.$e->getMessage());flash('error','Could not update the staff schedule. Please try again.');redirect('staff_schedule',['professional_id'=>$professionalId]);}
        audit('saved','staff_schedule',$professionalId);flash('success','Schedule updated and Online Booking availability refreshed.');redirect('staff_schedule',['professional_id'=>$professionalId]);
    }
    if ($action === 'mark_notification') {$id=(int)($_POST['id']??0);if($id>0)$pdo->prepare('UPDATE notifications SET read_at=? WHERE id=? AND clinic_id=? AND (user_id IS NULL OR user_id=?) AND read_at IS NULL')->execute([date('Y-m-d H:i:s'),$id,clinic_id(),auth_user()['id']]);redirect('notifications');}
    if ($action === 'mark_all_notifications_read') {$pdo->prepare('UPDATE notifications SET read_at=? WHERE clinic_id=? AND (user_id IS NULL OR user_id=?) AND read_at IS NULL')->execute([date('Y-m-d H:i:s'),clinic_id(),auth_user()['id']]);flash('success','All notifications marked as read.');redirect('notifications');}

    if ($action === 'save_plan' && is_super_admin()) {
        $id=(int)($_POST['id']??0);
        $name=trim($_POST['name']??'');
        $code=preg_replace('/[^a-z0-9_-]/','',strtolower(trim($_POST['code']??'')));
        $monthly=max(0,(float)($_POST['monthly_price']??0));
        $annual=max(0,(float)($_POST['annual_price']??0));
        $users=max(1,(int)($_POST['max_users']??1));
        $storage=max(100,(int)($_POST['storage_mb']??100));
        $locations=max(1,(int)($_POST['max_locations']??1));
        $trial=30;
        $description=trim($_POST['description']??'');
        $features=trim($_POST['features']??'');
        $active=isset($_POST['active'])?1:0;
        $featured=isset($_POST['featured'])?1:0;
        if(!$name || !$code){flash('error','Plan name and code are required.');redirect('saas_plan_form',$id?['id'=>$id]:[]);}
        $dup=$pdo->prepare('SELECT id FROM plans WHERE code=? AND id<>?');$dup->execute([$code,$id]);
        if($dup->fetch()){flash('error','That plan code is already in use.');redirect('saas_plan_form',$id?['id'=>$id]:[]);}
        if($id){
            $pdo->prepare('UPDATE plans SET code=?,name=?,description=?,features=?,monthly_price=?,annual_price=?,max_users=?,storage_mb=?,max_locations=?,trial_days=?,featured=?,active=?,updated_at=? WHERE id=?')->execute([$code,$name,$description,$features,$monthly,$annual,$users,$storage,$locations,$trial,$featured,$active,date('Y-m-d H:i:s'),$id]);
        }else{
            $pdo->prepare('INSERT INTO plans(code,name,description,features,monthly_price,annual_price,max_users,storage_mb,max_locations,trial_days,featured,active,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$code,$name,$description,$features,$monthly,$annual,$users,$storage,$locations,$trial,$featured,$active,date('Y-m-d H:i:s'),date('Y-m-d H:i:s')]);$id=(int)$pdo->lastInsertId();
        }
        audit('saved','plan',$id);flash('success','Subscription plan saved.');redirect('saas_plans');
    }
    if ($action === 'delete_plan' && is_super_admin()) {
        $id=(int)($_POST['id']??0);$q=$pdo->prepare('SELECT COUNT(*) FROM clinics WHERE plan_id=?');$q->execute([$id]);$used=(int)$q->fetchColumn();
        if($used>0){$pdo->prepare('UPDATE plans SET active=0,updated_at=? WHERE id=?')->execute([date('Y-m-d H:i:s'),$id]);flash('success','Plan is assigned to clinics, so it was archived instead of deleted.');}
        else{$pdo->prepare('DELETE FROM plans WHERE id=?')->execute([$id]);flash('success','Plan deleted.');}
        audit($used?'archived':'deleted','plan',$id);redirect('saas_plans');
    }
    if ($action === 'create_saas_checkout') {
        $cid=is_super_admin() ? (int)($_POST['clinic_id']??0) : clinic_id();
        if($cid<1){flash('error','Clinic not found.');redirect(is_super_admin()?'saas_subscriptions':'subscription');}
        if(!is_super_admin() && (!is_owner() || $cid!==clinic_id())){flash('error','Only the clinic owner or administrator can start Clinivexa billing.');redirect('subscription');}
        $cycle=(string)($_POST['billing_cycle']??'monthly');if(!in_array($cycle,['monthly','annual'],true))$cycle='monthly';
        try{
            $cq=$pdo->prepare('SELECT subscription_status FROM clinics WHERE id=?');$cq->execute([$cid]);$trial=((string)$cq->fetchColumn()==='pending_setup')?30:0;$request=create_saas_subscription_checkout($pdo,$cid,$cycle,(int)(auth_user()['id']??0),$trial);
            if(is_super_admin()){
                flash('success','Secure Stripe subscription link created for the clinic.');
                redirect('saas_subscription_edit',['id'=>$cid]);
            }
            header('Location: '.(string)$request['payment_url']);exit;
        }catch(Throwable $e){flash('error','Stripe subscription checkout could not be created: '.$e->getMessage());redirect(is_super_admin()?'saas_subscription_edit':'subscription',is_super_admin()?['id'=>$cid]:[]);}
    }
    if ($action === 'open_saas_billing_portal') {
        $cid=is_super_admin()?(int)($_POST['clinic_id']??0):clinic_id();
        if($cid<1){flash('error','Clinic not found.');redirect(is_super_admin()?'saas_subscriptions':'subscription');}
        if(!is_super_admin()&&!is_owner()){flash('error','Only the clinic owner or administrator can manage Clinivexa billing.');redirect('subscription');}
        try{$portal=create_saas_billing_portal($pdo,$cid);header('Location: '.$portal);exit;}
        catch(Throwable $e){flash('error','Stripe billing portal could not be opened: '.$e->getMessage());redirect(is_super_admin()?'saas_subscription_edit':'subscription',is_super_admin()?['id'=>$cid]:[]);}
    }
    if ($action === 'save_subscription' && is_super_admin()) {
        $cid=(int)($_POST['clinic_id']??0);$plan=(int)($_POST['plan_id']??0);$cycle=in_array(($_POST['billing_cycle']??''),['monthly','annual'],true)?(string)$_POST['billing_cycle']:'monthly';
        $cq=$pdo->prepare('SELECT stripe_subscription_id FROM clinics WHERE id=?');$cq->execute([$cid]);$stripeSub=$cq->fetchColumn();$pq=$pdo->prepare('SELECT COUNT(*) FROM plans WHERE id=?');$pq->execute([$plan]);if($stripeSub===false||!(int)$pq->fetchColumn()){flash('error','Select a valid clinic and subscription plan.');redirect('saas_subscriptions');}
        if((string)$stripeSub!==''){flash('error','Plan, trial and renewal dates are controlled by the active Stripe subscription. Use the Stripe billing portal for billing changes.');redirect('saas_subscription_edit',['id'=>$cid]);}
        $pdo->prepare("UPDATE clinics SET plan_id=?,billing_cycle=?,subscription_status='pending_setup',trial_ends_at=NULL,current_period_end=NULL,cancel_at_period_end=0,updated_at=? WHERE id=?")->execute([$plan,$cycle,date('Y-m-d H:i:s'),$cid]);audit('updated','subscription',$cid,'pending_setup · '.$cycle);flash('success','Subscription setup updated. Generate or resend the Stripe onboarding link.');redirect('saas_subscription_edit',['id'=>$cid]);
    }
    if ($action === 'record_saas_payment' && is_super_admin()) {
        $cid=(int)($_POST['clinic_id']??0);$amount=max(0,(float)($_POST['amount']??0));$type=(string)($_POST['type']??'payment');$status=(string)($_POST['status']??'paid');$currency=valid_currency((string)($_POST['currency']??clinic_currency()));
        $cq=$pdo->prepare('SELECT COUNT(*) FROM clinics WHERE id=?');$cq->execute([$cid]);if(!(int)$cq->fetchColumn()||$amount<=0||!in_array($type,['payment','refund','credit','invoice'],true)||!in_array($status,['paid','pending','failed','void'],true)){flash('error','Select a clinic and enter a valid transaction.');redirect('saas_billing');}
        $paidAt=($_POST['paid_at']??'')!==''?date('Y-m-d H:i:s',strtotime((string)$_POST['paid_at'])):date('Y-m-d H:i:s');
        $pdo->prepare('INSERT INTO saas_transactions(clinic_id,type,status,amount,currency,reference,description,paid_at,created_at) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$cid,$type,$status,$amount,$currency,trim($_POST['reference']??''),trim($_POST['description']??''),$paidAt,date('Y-m-d H:i:s')]);
        audit('created','saas_transaction',(int)$pdo->lastInsertId(),$currency.' '.number_format($amount,2));flash('success','Billing transaction recorded.');redirect('saas_billing');
    }
    if ($action === 'save_platform_currency' && is_super_admin()) {
        $currency='USD';
        $pdo->prepare('INSERT INTO saas_settings(setting_key,setting_value,updated_at) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=VALUES(updated_at)')->execute(['default_currency',$currency,date('Y-m-d H:i:s')]);
        audit('updated','platform_currency',null,$currency);flash('success','Platform currency updated to '.$currency.'.');redirect('saas_dashboard');
    }
    if ($action === 'save_saas_settings' && is_super_admin()) {
        $values=[
            'company_name'=>trim((string)($_POST['company_name']??'Clinivexa')),
            'contact_email'=>trim((string)($_POST['contact_email']??'contact@clinivexa.com')),
            'support_email'=>trim((string)($_POST['support_email']??'support@clinivexa.com')),
            'billing_email'=>trim((string)($_POST['billing_email']??'billing@clinivexa.com')),
            'default_currency'=>'USD',
            'default_country'=>valid_country_code((string)($_POST['default_country']??'OTHER')),
            'default_timezone'=>valid_timezone((string)($_POST['default_timezone']??'UTC')),
            'default_language'=>valid_locale((string)($_POST['default_language']??'en')),
            'default_trial_days'=>'30',
            'grace_period_days'=>(string)max(0,(int)($_POST['grace_period_days']??7)),
            'invoice_prefix'=>preg_replace('/[^A-Za-z0-9_-]/','',trim((string)($_POST['invoice_prefix']??'CX'))) ?: 'CX',
        ];
        foreach(['contact_email'=>'contact email','support_email'=>'support email','billing_email'=>'billing email'] as $key=>$label){if($values[$key]!==''&&!filter_var($values[$key],FILTER_VALIDATE_EMAIL)){flash('error','Enter a valid '.$label.'.');redirect('saas_settings');}}
        foreach($values as $key=>$value){$pdo->prepare('INSERT INTO saas_settings(setting_key,setting_value,updated_at) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=VALUES(updated_at)')->execute([$key,$value,date('Y-m-d H:i:s')]);}
        audit('updated','saas_settings');flash('success','Platform settings saved.');redirect('saas_settings');
    }
    if ($action === 'save_clinic' && is_super_admin()) {
        $id=(int)($_POST['id']??0);$isNew=$id<=0;$name=trim((string)($_POST['name']??''));$slug=preg_replace('/[^a-z0-9-]/','',strtolower(trim((string)($_POST['slug']??''))));$planId=(int)($_POST['plan_id']??1);$cycle=in_array(($_POST['billing_cycle']??''),['monthly','annual'],true)?(string)$_POST['billing_cycle']:'monthly';
        $existingBilling=null;
        if(!$isNew){$eq=$pdo->prepare('SELECT plan_id,billing_cycle,currency,stripe_subscription_id FROM clinics WHERE id=?');$eq->execute([$id]);$existingBilling=$eq->fetch();if(!$existingBilling){flash('error','Clinic not found.');redirect('saas_clinics');}if(!empty($existingBilling['stripe_subscription_id'])){$planId=(int)$existingBilling['plan_id'];$cycle=(string)$existingBilling['billing_cycle'];}}
        if($name===''||$slug===''){flash('error','Clinic name and slug are required.');redirect('saas_clinic',$id?['id'=>$id]:[]);}
        $pq=$pdo->prepare('SELECT monthly_price,annual_price FROM plans WHERE id=? AND active=1');$pq->execute([$planId]);$plan=$pq->fetch();if(!$plan){flash('error','Select a valid subscription plan.');redirect('saas_clinic',$id?['id'=>$id]:[]);}if(($cycle==='monthly'&&(float)$plan['monthly_price']<=0)||($cycle==='annual'&&(float)$plan['annual_price']<=0)){flash('error','The selected plan does not have a valid price for that billing cycle.');redirect('saas_clinic',$id?['id'=>$id]:[]);}
        $slugQ=$pdo->prepare('SELECT id FROM clinics WHERE slug=? AND id<>? LIMIT 1');$slugQ->execute([$slug,$id]);if($slugQ->fetchColumn()){flash('error','That clinic slug is already in use. Choose another slug.');redirect('saas_clinic',$id?['id'=>$id]:[]);}
        $email=trim((string)($_POST['email']??''));if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL)){flash('error','Enter a valid clinic email.');redirect('saas_clinic',$id?['id'=>$id]:[]);}
        $country=valid_country_code((string)($_POST['country_code']??'OTHER'));$timezone=valid_timezone((string)($_POST['timezone']??'UTC'));$currency=valid_currency((string)($_POST['currency']??country_defaults($country)['currency']??'USD'));$locale=valid_locale((string)($_POST['locale']??'en'));$invoicePrefix=invoice_prefix_for_country($country);
        $dateFormat=in_array(($_POST['date_format']??''),['Y-m-d','d/m/Y','m/d/Y','d.m.Y','d-m-Y'],true)?$_POST['date_format']:'Y-m-d';$timeFormat=($_POST['time_format']??'24')==='12'?'12':'24';$status=in_array(($_POST['status']??''),['active','suspended','archived'],true)?$_POST['status']:'active';
        $ownerName='';$ownerUsername='';$ownerEmail='';$ownerPassword='';
        if($isNew){
            if(!platform_stripe_configured()){flash('error','Configure your Clinivexa Stripe account before creating a new clinic. New clinics now start their 30-day trial through Stripe.');redirect('saas_clinic');}
            $ownerName=trim((string)($_POST['owner_name']??''));$ownerUsername=strtolower(trim((string)($_POST['owner_username']??'')));$ownerEmail=strtolower(trim((string)($_POST['owner_email']??'')));$ownerPassword=(string)($_POST['owner_password']??'');
            if($ownerName===''||$ownerUsername===''||!filter_var($ownerEmail,FILTER_VALIDATE_EMAIL)||strlen($ownerPassword)<8){flash('error','Complete the clinic owner details and use a password of at least 8 characters.');redirect('saas_clinic');}
            $uq=$pdo->prepare('SELECT id,name,username,email,clinic_id FROM users WHERE username=? OR email=? LIMIT 1');$uq->execute([$ownerUsername,$ownerEmail]);$existing=$uq->fetch();if($existing){$which=[];if(strcasecmp((string)$existing['username'],$ownerUsername)===0)$which[]='username';if(strcasecmp((string)$existing['email'],$ownerEmail)===0)$which[]='email';flash('error','The owner username or email is already used by another Clinivexa account. Please use different account details.');redirect('saas_clinic');}
        }
        $subStatus=$isNew?'pending_setup':null;$trialEnd=null;$periodEnd=null;$checkout=null;
        try{
            if($isNew)$pdo->beginTransaction();
            if($id){
                $pdo->prepare('UPDATE clinics SET name=?,slug=?,email=?,phone=?,address=?,plan_id=?,status=?,country_code=?,currency=?,locale=?,timezone=?,date_format=?,time_format=?,tax_label=?,tax_number=?,default_tax_rate=?,invoice_prefix=?,billing_cycle=?,updated_at=? WHERE id=?')->execute([$name,$slug,$email,trim((string)($_POST['phone']??'')),trim((string)($_POST['address']??'')),$planId,$status,$country,$currency,$locale,$timezone,$dateFormat,$timeFormat,trim((string)($_POST['tax_label']??'Tax'))?:'Tax',trim((string)($_POST['tax_number']??'')),max(0,(float)($_POST['default_tax_rate']??0)),$invoicePrefix,$cycle,date('Y-m-d H:i:s'),$id]);
                if(isset($_POST['sync_location_currency']))$pdo->prepare('UPDATE locations SET currency=?,updated_at=? WHERE clinic_id=?')->execute([$currency,date('Y-m-d H:i:s'),$id]);
            }else{
                $now=date('Y-m-d H:i:s');$pdo->prepare('INSERT INTO clinics(name,slug,email,phone,address,plan_id,status,subscription_status,trial_ends_at,current_period_end,country_code,currency,locale,timezone,date_format,time_format,tax_label,tax_number,default_tax_rate,invoice_prefix,billing_cycle,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$name,$slug,$email,trim((string)($_POST['phone']??'')),trim((string)($_POST['address']??'')),$planId,'active','pending_setup',null,null,$country,$currency,$locale,$timezone,$dateFormat,$timeFormat,trim((string)($_POST['tax_label']??'Tax'))?:'Tax',trim((string)($_POST['tax_number']??'')),max(0,(float)($_POST['default_tax_rate']??0)),$invoicePrefix,$cycle,$now,$now]);$id=(int)$pdo->lastInsertId();
                $pdo->prepare('INSERT INTO users(clinic_id,name,username,email,password,role,language,active,must_change_password,created_at) VALUES(?,?,?,?,?,?,?,?,?,?)')->execute([$id,$ownerName,$ownerUsername,$ownerEmail,password_hash($ownerPassword,PASSWORD_DEFAULT),'owner',$locale,1,1,$now]);
                // Stripe is the source of truth for the 30-day trial. Checkout collects the payment method now and charges after the trial.
                $checkout=create_saas_subscription_checkout($pdo,$id,$cycle,(int)(auth_user()['id']??0),30);
                $pdo->commit();
            }
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();flash('error','Clinic could not be created: '.$e->getMessage());redirect('saas_clinic',$isNew?[]:['id'=>$id]);}
        audit('saved','clinic',$id);
        if($isNew){$mailStatus=send_clinic_onboarding_email($pdo,$id,(string)($checkout['payment_url']??''));audit('created','clinic_owner',null,'Initial owner provisioned with clinic #'.$id);if($mailStatus==='sent'&&email_is_test_mode()){$msg='Clinic created. Postmark accepted the onboarding email in TEST MODE. No real email is delivered in this mode; use the Stripe setup link on this page for testing.';$type='success';}elseif($mailStatus==='sent'){$msg='Clinic created. The owner received the Stripe setup email for the 30-day trial.';$type='success';}elseif($mailStatus==='queued'){$msg='Clinic created. The onboarding email is queued and will retry automatically until Postmark can deliver it.';$type='warning';}else{$msg='Clinic created and Stripe setup link generated, but email delivery could not be queued. Check app/storage/email.log.';$type='warning';}flash($type,$msg);redirect('saas_clinic',['id'=>$id]);}
        flash('success','Clinic saved. Stripe controls its subscription status and renewal dates.');redirect('saas_clinics');
    }
    if ($action === 'create_clinic_owner' && is_super_admin()) {
        $cid=(int)($_POST['clinic_id']??0);$password=(string)($_POST['password']??'');$name=trim((string)($_POST['name']??''));$username=strtolower(trim((string)($_POST['username']??'')));$email=strtolower(trim((string)($_POST['email']??'')));
        if(strlen($password)<8||$name===''||$username===''||!filter_var($email,FILTER_VALIDATE_EMAIL)){flash('error','Complete the owner details and use a password of at least 8 characters.');redirect('saas_clinic',['id'=>$cid]);}
        $cq=$pdo->prepare('SELECT locale FROM clinics WHERE id=?');$cq->execute([$cid]);$locale=$cq->fetchColumn();if($locale===false){flash('error','Clinic not found.');redirect('saas_clinics');}$ownerLanguage=valid_locale((string)$locale);
        $dup=$pdo->prepare('SELECT id,clinic_id,name,username,email,role FROM users WHERE username=? OR email=? LIMIT 1');$dup->execute([$username,$email]);$existing=$dup->fetch();
        if($existing){
            if((int)$existing['clinic_id']===$cid && (string)$existing['role']==='owner'){flash('success','That owner account already exists for this clinic. No duplicate was created.');redirect('saas_clinic',['id'=>$cid]);}
            $parts=[];if(strcasecmp((string)$existing['username'],$username)===0)$parts[]='username';if(strcasecmp((string)$existing['email'],$email)===0)$parts[]='email';
            flash('error','That username or email is already used by another Clinivexa account. Use different account details.');redirect('saas_clinic',['id'=>$cid]);
        }
        $pdo->prepare('INSERT INTO users(clinic_id,name,username,email,password,role,language,active,must_change_password,created_at) VALUES(?,?,?,?,?,?,?,?,?,?)')->execute([$cid,$name,$username,$email,password_hash($password,PASSWORD_DEFAULT),'owner',$ownerLanguage,1,1,date('Y-m-d H:i:s')]);
        $ownerId=(int)$pdo->lastInsertId();audit('created','clinic_owner',$ownerId);$mailStatus=send_user_account_created_email($pdo,$ownerId);if($mailStatus==='sent')flash('success','Clinic owner created and the welcome email was sent.');elseif($mailStatus==='queued')flash('success','Clinic owner created. The welcome email is queued for automatic delivery.');else flash('warning','Clinic owner created, but the welcome email could not be sent or queued.');redirect('saas_clinic',['id'=>$cid]);
    }
    if ($action === 'resend_clinic_onboarding' && is_super_admin()) {
        $cid=(int)($_POST['clinic_id']??0);$q=$pdo->prepare("SELECT c.stripe_subscription_id,c.billing_cycle FROM clinics c WHERE c.id=?");$q->execute([$cid]);$c=$q->fetch();if(!$c){flash('error','Clinic not found.');redirect('saas_clinics');}if(!empty($c['stripe_subscription_id'])){flash('error','This clinic already has an active Stripe subscription.');redirect('saas_clinic',['id'=>$cid]);}
        $req=latest_saas_payment_request($pdo,$cid);$url=(string)($req['payment_url']??'');if($url===''||(!empty($req['expires_at'])&&strtotime((string)$req['expires_at'])<time())){try{$req=create_saas_subscription_checkout($pdo,$cid,(string)($c['billing_cycle']??'monthly'),(int)(auth_user()['id']??0),30);$url=(string)($req['payment_url']??'');}catch(Throwable $e){flash('error','Could not create Stripe setup link: '.$e->getMessage());redirect('saas_clinic',['id'=>$cid]);}}
        $mailStatus=send_clinic_onboarding_email($pdo,$cid,$url);if($mailStatus==='sent'&&email_is_test_mode())flash('success','Postmark accepted the onboarding email in TEST MODE. It is not delivered to a real inbox.');elseif($mailStatus==='sent')flash('success','Stripe onboarding email sent.');elseif($mailStatus==='queued')flash('success','Stripe onboarding email queued. Clinivexa will retry automatically.');else flash('error','Email could not be sent or queued. Check app/storage/email.log; you can still copy the Stripe link below.');redirect('saas_clinic',['id'=>$cid]);
    }
    if ($action === 'save_clinic_settings' && is_owner()) {
        $name=trim((string)($_POST['name']??''));$email=trim((string)($_POST['email']??''));$privacyEmail=trim((string)($_POST['privacy_contact_email']??''));if($name===''){flash('error','Clinic name is required.');redirect('clinic_settings');}if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL)){flash('error','Enter a valid clinic email.');redirect('clinic_settings');}if($privacyEmail!==''&&!filter_var($privacyEmail,FILTER_VALIDATE_EMAIL)){flash('error','Enter a valid privacy contact email.');redirect('clinic_settings');}
        $country=valid_country_code((string)($_POST['country_code']??'OTHER'));$timezone=valid_timezone((string)($_POST['timezone']??'UTC'));$currency=valid_currency((string)($_POST['currency']??clinic_currency()));$locale=valid_locale((string)($_POST['locale']??'en'));
        $dateFormat=in_array(($_POST['date_format']??''),['Y-m-d','d/m/Y','m/d/Y','d.m.Y','d-m-Y'],true)?$_POST['date_format']:'Y-m-d';$timeFormat=($_POST['time_format']??'24')==='12'?'12':'24';
        $privacyUrl=trim((string)($_POST['privacy_policy_url']??''));$termsUrl=trim((string)($_POST['terms_url']??''));if($privacyUrl!==''&&!filter_var($privacyUrl,FILTER_VALIDATE_URL)){flash('error','Enter a valid privacy policy URL.');redirect('clinic_settings');}if($termsUrl!==''&&!filter_var($termsUrl,FILTER_VALIDATE_URL)){flash('error','Enter a valid terms URL.');redirect('clinic_settings');}
        $taxLabel=trim((string)($_POST['tax_label']??'Tax'))?:'Tax';
        $taxRateRaw=$_POST['default_tax_rate']??'0';
        if(!is_scalar($taxRateRaw)||!is_numeric((string)$taxRateRaw)||!is_finite((float)$taxRateRaw)||(float)$taxRateRaw<0||(float)$taxRateRaw>100){flash('error','Enter a valid tax rate from 0 to 100.');redirect('clinic_settings');}
        $retentionRaw=$_POST['data_retention_days']??'0';$retentionValue=filter_var($retentionRaw,FILTER_VALIDATE_INT);
        if($retentionValue===false||$retentionValue<0||$retentionValue>36500){flash('error','Enter a valid data-retention period from 0 to 36500 days.');redirect('clinic_settings');}
        $invoicePrefix=invoice_prefix_for_country($country);$retention=$retentionValue;
        $website=trim((string)($_POST['website']??''));if($website!==''&&!filter_var($website,FILTER_VALIDATE_URL)){flash('error','Enter a valid clinic website URL.');redirect('clinic_settings');}
        $fiscalMode=clinic_fiscal_invoicing_enabled(current_clinic())?'prepare':'off';$fiscalProfile=fiscal_profile_for_country($country);$fiscalSystemCode=(string)$fiscalProfile['code'];$fiscalProvider=substr(trim((string)($_POST['fiscal_provider']??'')),0,190);$softwareId=trim((string)($_POST['fiscal_software_id']??''));if($softwareId==='')$softwareId='CLINIVEXA-'.str_pad((string)clinic_id(),6,'0',STR_PAD_LEFT);
        // Keep the old Spain columns synchronized for backwards compatibility.
        $verifactuMode=$country==='ES'&&$fiscalMode==='prepare'?'prepare':'off';
        $pdo->prepare('UPDATE clinics SET name=?,email=?,phone=?,address=?,description=?,website=?,whatsapp=?,booking_message=?,country_code=?,currency=?,locale=?,timezone=?,date_format=?,time_format=?,tax_label=?,tax_number=?,default_tax_rate=?,invoice_prefix=?,verifactu_mode=?,verifactu_software_id=?,fiscal_mode=?,fiscal_system_code=?,fiscal_provider=?,fiscal_software_id=?,privacy_contact_email=?,privacy_policy_url=?,terms_url=?,data_retention_days=?,updated_at=? WHERE id=?')->execute([$name,$email,trim($_POST['phone']??''),trim($_POST['address']??''),trim((string)($_POST['description']??'')),$website,trim((string)($_POST['whatsapp']??'')),trim((string)($_POST['booking_message']??'')),$country,$currency,$locale,$timezone,$dateFormat,$timeFormat,$taxLabel,trim($_POST['tax_number']??''),max(0,(float)($_POST['default_tax_rate']??0)),$invoicePrefix,$verifactuMode,$softwareId,$fiscalMode,$fiscalSystemCode,$fiscalProvider,$softwareId,$privacyEmail,$privacyUrl,$termsUrl,$retention,date('Y-m-d H:i:s'),clinic_id()]);
        if(isset($_POST['sync_location_currency']))$pdo->prepare('UPDATE locations SET currency=?,updated_at=? WHERE clinic_id=?')->execute([$currency,date('Y-m-d H:i:s'),clinic_id()]);
        $_SESSION['user']['clinic_name']=$name;audit('updated','clinic_settings',clinic_id(),$country.' · '.$currency.' · '.$timezone);flash('success','Clinic settings updated.');redirect('clinic_settings');
    }
    if ($action === 'save_fiscal_connection' && is_owner()) {
        $clinic=current_clinic();
        if(!$clinic){flash('error','Clinic not found.');redirect('fiscal_invoicing');}
        $country=valid_country_code((string)($clinic['country_code'] ?? 'OTHER'));
        try{
            save_clinic_fiscal_connection($pdo,clinic_id(),$_POST,$country);
            $connection=clinic_fiscal_connection($pdo,clinic_id());
            $summary=clinic_fiscal_connection_summary($connection,$country);
            audit('updated','clinic_fiscal_connection',clinic_id(),$country.' · '.($summary['provider_label'] ?? 'provider'));
            flash('success','Clinic-owned fiscal connection saved. Each clinic can now manage its own provider profile securely.');
        }catch(Throwable $e){
            flash('error',$e->getMessage());
        }
        redirect('fiscal_invoicing');
    }
    if ($action === 'test_fiscal_connection' && is_owner()) {
        try{
            $result=test_clinic_fiscal_connection($pdo,clinic_id());
            audit('tested','clinic_fiscal_connection',clinic_id(),$result['status'] ?? 'tested');
            flash(($result['status'] ?? '')==='validated_locally' || ($result['status'] ?? '')==='manual' ? 'success' : 'warning',$result['message'] ?? 'Fiscal connection tested.');
        }catch(Throwable $e){
            flash('error',$e->getMessage());
        }
        redirect('fiscal_invoicing');
    }
    if ($action === 'toggle_fiscal_invoicing' && is_owner()) {
        $enabled=(($_POST['enabled']??'0')==='1')?1:0;
        $mode=$enabled?'prepare':'off';
        $country=valid_country_code((string)(current_clinic()['country_code']??'OTHER'));
        $profile=fiscal_profile_for_country($country);
        $verifactu=$country==='ES'&&$enabled?'prepare':'off';
        $pdo->prepare('UPDATE clinics SET fiscal_invoicing_enabled=?,fiscal_mode=?,fiscal_system_code=?,verifactu_mode=?,updated_at=? WHERE id=?')->execute([$enabled,$mode,(string)$profile['code'],$verifactu,date('Y-m-d H:i:s'),clinic_id()]);
        audit('updated','fiscal_invoicing',clinic_id(),$enabled?'enabled':'disabled');
        flash('success',$enabled?'Clinivexa fiscal invoicing is enabled for this clinic.':'Clinivexa fiscal invoicing is off. The clinic can continue invoicing outside Clinivexa.');
        redirect('fiscal_invoicing');
    }
    if ($action === 'save_expense' && has_permission('accounting.manage')) {
        $date=trim((string)($_POST['expense_date']??date('Y-m-d')));$vendor=trim((string)($_POST['vendor']??''));$amount=max(0,(float)($_POST['amount']??0));
        $dateCheck=DateTime::createFromFormat('Y-m-d',$date);if(!$dateCheck||$dateCheck->format('Y-m-d')!==$date){flash('error','Choose a valid expense date.');redirect('accounting');}
        if($vendor===''||$amount<=0){flash('error','Vendor and amount are required.');redirect('accounting');}
        $currency=valid_currency((string)($_POST['currency']??clinic_currency()));$tax=max(0,(float)($_POST['tax_amount']??0));$stored=null;$original=null;$mime=null;$size=0;
        if(isset($_FILES['document']) && (int)($_FILES['document']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
            if((int)$_FILES['document']['error']!==UPLOAD_ERR_OK){flash('error','The expense document could not be uploaded.');redirect('accounting');}
            $size=(int)($_FILES['document']['size']??0);if($size>12*1024*1024){flash('error','Accounting documents must be under 12 MB.');redirect('accounting');}$clinic=current_clinic()?:[];$limit=(int)($clinic['storage_mb']??0)*1048576;if($limit>0 && storage_used_bytes(clinic_id())+$size>$limit){flash('error','Clinic storage limit reached. Upgrade the subscription or remove files.');redirect('accounting');}
            $tmp=(string)$_FILES['document']['tmp_name'];$mime='';if(class_exists('finfo')){$finfo=new finfo(FILEINFO_MIME_TYPE);$mime=(string)$finfo->file($tmp);}elseif(function_exists('mime_content_type')){$mime=(string)mime_content_type($tmp);}$allowed=['application/pdf'=>'pdf','application/xml'=>'xml','text/xml'=>'xml','image/jpeg'=>'jpg','image/png'=>'png'];
            if(!isset($allowed[$mime])){flash('error','Upload a PDF, XML, JPG or PNG accounting document.');redirect('accounting');}
            $stored=bin2hex(random_bytes(18)).'.'.$allowed[$mime];$original=basename((string)$_FILES['document']['name']);$dir=app_path('uploads/accounting').'/'.clinic_id();if(!is_dir($dir))mkdir($dir,0775,true);
            if(!move_uploaded_file((string)$_FILES['document']['tmp_name'],$dir.'/'.$stored)){flash('error','Could not save the accounting document.');redirect('accounting');}
        }
        $now=date('Y-m-d H:i:s');try{$pdo->prepare('INSERT INTO accounting_expenses(clinic_id,expense_date,vendor,category,description,amount,tax_amount,currency,payment_method,reference,document_original_name,document_stored_name,document_mime,file_size,created_by,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([clinic_id(),$date,$vendor,trim((string)($_POST['category']??'')),trim((string)($_POST['description']??'')),$amount,$tax,$currency,trim((string)($_POST['payment_method']??'')),trim((string)($_POST['reference']??'')),$original,$stored,$mime,$size,(int)auth_user()['id'],$now,$now]);}catch(Throwable $e){if($stored!==null){$file=app_path('uploads/accounting').'/'.clinic_id().'/'.basename($stored);if(is_file($file))@unlink($file);}error_log('Clinivexa expense save failed: '.$e->getMessage());flash('error','Could not save expense. Please try again.');redirect('accounting');}
        audit('created','accounting_expense',(int)$pdo->lastInsertId(),$vendor.' · '.$currency.' '.number_format($amount,2));flash('success','Expense saved to Accounting & Taxes.');redirect('accounting');
    }
    if ($action === 'delete_expense' && has_permission('accounting.manage')) {
        $id=(int)($_POST['id']??0);$q=$pdo->prepare('SELECT document_stored_name FROM accounting_expenses WHERE id=? AND clinic_id=?');$q->execute([$id,clinic_id()]);$stored=(string)$q->fetchColumn();$pdo->prepare('DELETE FROM accounting_expenses WHERE id=? AND clinic_id=?')->execute([$id,clinic_id()]);
        if($stored!==''){$file=app_path('uploads/accounting').'/'.clinic_id().'/'.basename($stored);if(is_file($file))@unlink($file);}audit('deleted','accounting_expense',$id);flash('success','Expense removed.');redirect('accounting');
    }
    if ($action === 'save_accounting_settings' && has_permission('accounting.manage')) {
        $name=trim((string)($_POST['accountant_name']??''));$email=trim((string)($_POST['accountant_email']??''));if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL)){flash('error','Enter a valid accountant email.');redirect('accounting');}
        $pdo->prepare('INSERT INTO accounting_settings(clinic_id,accountant_name,accountant_email,updated_at) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE accountant_name=VALUES(accountant_name),accountant_email=VALUES(accountant_email),updated_at=VALUES(updated_at)')->execute([clinic_id(),$name,$email,date('Y-m-d H:i:s')]);
        audit('updated','accounting_settings',clinic_id(),$email);flash('success','Accountant contact saved.');redirect('accounting');
    }
    if ($action === 'send_accounting_package' && has_permission('accounting.manage')) {
        $email=trim((string)($_POST['accountant_email']??''));$from=trim((string)($_POST['date_from']??''));$to=trim((string)($_POST['date_to']??''));if(!filter_var($email,FILTER_VALIDATE_EMAIL)){flash('error','Enter a valid accountant email.');redirect('accounting');}$fromDate=DateTime::createFromFormat('!Y-m-d',$from);$toDate=DateTime::createFromFormat('!Y-m-d',$to);if(!$fromDate||$fromDate->format('Y-m-d')!==$from||!$toDate||$toDate->format('Y-m-d')!==$to||$from>$to){flash('error','Choose a valid accounting period.');redirect('accounting');}
        $token=bin2hex(random_bytes(32));$now=date('Y-m-d H:i:s');$expires=date('Y-m-d H:i:s',strtotime('+7 days'));$pdo->prepare('INSERT INTO accounting_packages(clinic_id,token,date_from,date_to,accountant_email,expires_at,created_by,created_at) VALUES(?,?,?,?,?,?,?,?)')->execute([clinic_id(),$token,$from,$to,$email,$expires,(int)auth_user()['id'],$now]);$packageId=(int)$pdo->lastInsertId();
        $result=send_accounting_package_email($pdo,$packageId);audit('sent','accounting_package',$packageId,$email.' · '.$from.' → '.$to);flash(in_array($result,['sent','queued'],true)?'success':'error',in_array($result,['sent','queued'],true)?'Secure accounting package sent or queued for your accountant.':'The accounting package was created, but the email could not be sent.');redirect('accounting');
    }
    if (in_array($action,['prepare_fiscal_record','prepare_verifactu_record'],true)) {
        $saleId=(int)($_POST['sale_id']??0);
        if(!has_permission('sales.manage')){flash('error','You do not have permission to prepare fiscal records.');redirect('sales');}
        try{$recordId=prepare_fiscal_readiness_record($pdo,clinic_id(),$saleId);$profile=fiscal_profile_for_country((string)((current_clinic()['country_code']??'OTHER')));audit('prepared','country_fiscal_readiness',$recordId,'Sale #'.$saleId.' · '.$profile['code']);flash('success','Fiscal snapshot prepared locally for '.$profile['system'].'. Nothing was transmitted to '.$profile['authority'].'.');}
        catch(Throwable $e){flash('error',$e->getMessage());}
        redirect('sale_view',['id'=>$saleId]);
    }
    if ($action === 'save_form_template') {
        $id=(int)($_POST['id']??0);$name=is_scalar($_POST['name']??null)?trim((string)$_POST['name']):'';$type=is_string($_POST['form_type']??null)?$_POST['form_type']:'intake';$allowedTypes=['intake','medical_history','consent','follow_up','questionnaire'];if(!in_array($type,$allowedTypes,true)){flash('error','Select a valid form type.');redirect('form_template_form',$id?['id'=>$id]:[]);}
        $serviceId=(int)($_POST['service_id']??0);if($serviceId){$serviceCheck=$pdo->prepare('SELECT COUNT(*) FROM services WHERE id=? AND clinic_id=? AND active=1');$serviceCheck->execute([$serviceId,clinic_id()]);if(!(int)$serviceCheck->fetchColumn()){flash('error','Select an active service in this clinic, or choose Any service.');redirect('form_template_form',$id?['id'=>$id]:[]);}}
        if($name===''||mb_strlen($name)>190){flash('error','Enter a form name of 1 to 190 characters.');redirect('form_template_form',$id?['id'=>$id]:[]);}
        $labels=(array)($_POST['field_label']??[]);$types=(array)($_POST['field_type']??[]);$required=(array)($_POST['field_required']??[]);$options=(array)($_POST['field_options']??[]);$helps=(array)($_POST['field_help']??[]);$fields=[];$allowedFieldTypes=['text','textarea','yes_no','select','checkbox','date','number','email','phone'];
        foreach($labels as $i=>$rawLabel){
            if(!is_scalar($rawLabel)){flash('error','Check the form question fields and try again.');redirect('form_template_form',$id?['id'=>$id]:[]);}
            $label=trim((string)$rawLabel);
            if($label==='')continue;
            if(count($fields)>=100){flash('error','A form can contain no more than 100 questions.');redirect('form_template_form',$id?['id'=>$id]:[]);}
            if(mb_strlen($label)>190){flash('error','Each question label must be 190 characters or fewer.');redirect('form_template_form',$id?['id'=>$id]:[]);}
            $rawType=$types[$i]??'text';
            if(!is_string($rawType)||!in_array($rawType,$allowedFieldTypes,true)){flash('error','A question has an invalid answer type.');redirect('form_template_form',$id?['id'=>$id]:[]);}
            $ft=$rawType;
            $rawOptions=$options[$i]??'';
            $rawHelp=$helps[$i]??'';
            if(!is_scalar($rawOptions)||!is_scalar($rawHelp)){flash('error','Check the question options and help text.');redirect('form_template_form',$id?['id'=>$id]:[]);}
            $opts=array_values(array_filter(array_map('trim',preg_split('/[|,]/',(string)$rawOptions)?:[]),fn($x)=>$x!==''));
            if(count($opts)>50||array_filter($opts,fn($x)=>mb_strlen($x)>190)){flash('error','Each question can have up to 50 options, with each option 190 characters or fewer.');redirect('form_template_form',$id?['id'=>$id]:[]);}
            if(in_array($ft,['select','checkbox'],true)&&!$opts){flash('error','Add at least one option for each dropdown or checkbox question.');redirect('form_template_form',$id?['id'=>$id]:[]);}
            $fields[]=['key'=>'field_'.($i+1),'label'=>$label,'type'=>$ft,'required'=>in_array($required[$i]??null,[1,'1',true],true),'options'=>$opts,'help'=>trim((string)$rawHelp)];
        }
        if(!$fields){flash('error','Add at least one field to the form.');redirect('form_template_form',$id?['id'=>$id]:[]);}
        $payload=json_encode($fields,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);$now=date('Y-m-d H:i:s');$data=[$name,$type,trim((string)($_POST['description']??'')),$serviceId?:null,$payload,isset($_POST['auto_send_on_booking'])?1:0,isset($_POST['require_signature'])?1:0,trim((string)($_POST['completion_message']??'')),isset($_POST['active'])?1:0,$now];
        if($id){$pdo->prepare('UPDATE form_templates SET name=?,form_type=?,description=?,service_id=?,fields_json=?,auto_send_on_booking=?,require_signature=?,completion_message=?,active=?,updated_at=? WHERE id=? AND clinic_id=?')->execute([...$data,$id,clinic_id()]);}
        else{$pdo->prepare('INSERT INTO form_templates(clinic_id,name,form_type,description,service_id,fields_json,auto_send_on_booking,require_signature,completion_message,active,created_by,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([clinic_id(),$name,$type,trim((string)($_POST['description']??'')),$serviceId?:null,$payload,isset($_POST['auto_send_on_booking'])?1:0,isset($_POST['require_signature'])?1:0,trim((string)($_POST['completion_message']??'')),isset($_POST['active'])?1:0,auth_user()['id'],$now,$now]);$id=(int)$pdo->lastInsertId();}
        audit('saved','form_template',$id,$name);flash('success','Form template saved.');redirect('forms');
    }
    if ($action === 'delete_form_template') {
        $id=(int)($_POST['id']??0);$q=$pdo->prepare('SELECT COUNT(*) FROM form_requests WHERE template_id=? AND clinic_id=?');$q->execute([$id,clinic_id()]);if((int)$q->fetchColumn()>0){$pdo->prepare('UPDATE form_templates SET active=0,updated_at=? WHERE id=? AND clinic_id=?')->execute([date('Y-m-d H:i:s'),$id,clinic_id()]);flash('success','Used form template archived.');}else{$pdo->prepare('DELETE FROM form_templates WHERE id=? AND clinic_id=?')->execute([$id,clinic_id()]);flash('success','Form template deleted.');}audit('deleted','form_template',$id);redirect('forms');
    }
    if ($action === 'create_form_request') {
        $templateId=(int)($_POST['template_id']??0);$patientId=(int)($_POST['patient_id']??0);$appointmentId=(int)($_POST['appointment_id']??0);if(!clinic_owns($pdo,'patients',$patientId)){flash('error','Select a valid patient.');redirect('form_request');}$q=$pdo->prepare('SELECT COUNT(*) FROM form_templates WHERE id=? AND clinic_id=? AND active=1');$q->execute([$templateId,clinic_id()]);if(!(int)$q->fetchColumn()){flash('error','Select a valid form template.');redirect('form_request');}if($appointmentId){$appointmentCheck=$pdo->prepare('SELECT COUNT(*) FROM appointments WHERE id=? AND clinic_id=? AND patient_id=?');$appointmentCheck->execute([$appointmentId,clinic_id(),$patientId]);if(!(int)$appointmentCheck->fetchColumn()){flash('error','Select an appointment for this patient and clinic.');redirect('form_request');}}$rid=create_form_request($pdo,clinic_id(),$templateId,$patientId,$appointmentId?:null,(int)auth_user()['id'],true);if($rid){audit('created','form_request',$rid);flash('success','Secure patient form created and delivery started.');}else flash('error','Could not create the form request.');redirect('forms');
    }
    if ($action === 'resend_form_request') {
        $id=(int)($_POST['id']??0);$q=$pdo->prepare('SELECT COUNT(*) FROM form_requests WHERE id=? AND clinic_id=?');$q->execute([$id,clinic_id()]);if(!(int)$q->fetchColumn()){flash('error','Form request not found.');redirect('forms');}$result=send_patient_form_request_email($pdo,$id);flash(in_array($result,['sent','queued'],true)?'success':'error',in_array($result,['sent','queued'],true)?'Patient form email sent or queued.':'Patient form email could not be sent.');redirect('forms');
    }
    if ($action === 'revoke_patient_portal') {
        $pid=(int)($_POST['patient_id']??0);
        if(!clinic_owns($pdo,'patients',$pid)){flash('error','Patient not found.');redirect('patients');}
        $pdo->prepare('DELETE FROM patient_portal_links WHERE patient_id=? AND clinic_id=?')->execute([$pid,clinic_id()]);
        audit('revoked','patient_portal',$pid);
        flash('success','The previous patient portal link has been revoked.');
        redirect('patient_clinical',['id'=>$pid]);
    }
    if ($action === 'send_patient_portal') {
        $pid=(int)($_POST['patient_id']??0);if(!clinic_owns($pdo,'patients',$pid)){flash('error','Patient not found.');redirect('patients');}$result=send_patient_portal_email($pdo,$pid);audit('sent','patient_portal',$pid);flash(in_array($result,['sent','queued'],true)?'success':'error',in_array($result,['sent','queued'],true)?'Patient portal link sent or queued.':'Patient portal email could not be sent. Make sure the patient has a valid email address.');redirect('patient_clinical',['id'=>$pid]);
    }
    if ($action === 'save_waitlist_entry') {
        $patientId=(int)($_POST['patient_id']??0);$serviceId=(int)($_POST['service_id']??0);$locationId=(int)($_POST['location_id']??0);$professionalId=(int)($_POST['professional_id']??0);if(!clinic_owns($pdo,'patients',$patientId)||!clinic_owns($pdo,'services',$serviceId)){flash('error','Select a valid patient and service.');redirect('waitlist');}if($locationId&&!clinic_owns($pdo,'locations',$locationId)){flash('error','Select a location in this clinic.');redirect('waitlist');}if($professionalId&&!clinic_owns($pdo,'professionals',$professionalId)){flash('error','Select a professional in this clinic.');redirect('waitlist');}if($professionalId&&!waitlist_professional_matches($pdo,clinic_id(),$professionalId,$serviceId,$locationId)){flash('error','That professional is not assigned to the selected service'.($locationId?' at that location':'').'.');redirect('waitlist');}$q=$pdo->prepare('SELECT first_name,last_name,email,phone,preferred_language FROM patients WHERE id=? AND clinic_id=?');$q->execute([$patientId,clinic_id()]);$p=$q->fetch();$from=(string)($_POST['date_from']??date('Y-m-d'));$to=(string)($_POST['date_to']??$from);$fromDate=DateTime::createFromFormat('!Y-m-d',$from);$toDate=DateTime::createFromFormat('!Y-m-d',$to);if(!$fromDate||$fromDate->format('Y-m-d')!==$from||!$toDate||$toDate->format('Y-m-d')!==$to||$from<date('Y-m-d')||$to<$from||$to>date('Y-m-d',strtotime('+365 days'))){flash('error','Enter a valid waitlist date range within the next year.');redirect('waitlist');}$pref=(string)($_POST['time_preference']??'any');if(!in_array($pref,['any','morning','afternoon','evening'],true))$pref='any';$now=date('Y-m-d H:i:s');$pdo->prepare('INSERT INTO waitlist_entries(clinic_id,patient_id,service_id,location_id,professional_id,patient_name,email,phone,preferred_language,date_from,date_to,time_preference,notes,status,token,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([clinic_id(),$patientId,$serviceId,$locationId?:null,$professionalId?:null,trim($p['first_name'].' '.$p['last_name']),$p['email'],$p['phone'],valid_locale((string)$p['preferred_language']),$from,$to,$pref,trim((string)($_POST['notes']??'')),'waiting',bin2hex(random_bytes(32)),$now,$now]);$id=(int)$pdo->lastInsertId();audit('created','waitlist_entry',$id);flash('success','Patient added to the smart waitlist.');redirect('waitlist');
    }
    if ($action === 'notify_waitlist_entry') {
        $id=(int)($_POST['id']??0);$q=$pdo->prepare('SELECT COUNT(*) FROM waitlist_entries WHERE id=? AND clinic_id=?');$q->execute([$id,clinic_id()]);if(!(int)$q->fetchColumn()){flash('error','Waitlist entry not found.');redirect('waitlist');}$result=send_waitlist_opening_email($pdo,$id);flash(in_array($result,['sent','queued'],true)?'success':'error',in_array($result,['sent','queued'],true)?'Availability alert sent or queued.':'Could not send the availability alert.');redirect('waitlist');
    }
    if ($action === 'delete_waitlist_entry') {
        $id=(int)($_POST['id']??0);$pdo->prepare("UPDATE waitlist_entries SET status='removed',updated_at=? WHERE id=? AND clinic_id=?")->execute([date('Y-m-d H:i:s'),$id,clinic_id()]);audit('removed','waitlist_entry',$id);flash('success','Waitlist entry removed.');redirect('waitlist');
    }

    if ($action === 'save_user' && is_admin() && !is_super_admin()) {
        $idRaw=$_POST['id']??'0';if(!is_scalar($idRaw)||!preg_match('/^[0-9]+$/D',(string)$idRaw)){flash('error','User account not found in this clinic.');redirect('users');}$id=(int)$idRaw;$isNewUser=$id===0;
        $text=static fn(string $key): string=>is_scalar($_POST[$key]??null)?trim((string)$_POST[$key]):'';
        $name=$text('name');$username=strtolower($text('username'));$email=strtolower($text('email'));
        $role=$text('role')?:'receptionist';$active=isset($_POST['active'])&&is_scalar($_POST['active'])&&(string)$_POST['active']==='1'?1:0;
        $passwordRaw=$_POST['password']??'';$passwordIsString=is_string($passwordRaw);$password=$passwordIsString?$passwordRaw:'';
        $allowed=['admin','manager','receptionist','professional','accountant','inventory','marketing','auditor'];
        if($name===''||$username===''||$email===''||!in_array($role,$allowed,true)){
            flash('error','Complete all required user fields.');redirect('user_form',$id?['id'=>$id]:[]);
        }
        if(mb_strlen($name)>190||mb_strlen($username)>100||mb_strlen($email)>190||!filter_var($email,FILTER_VALIDATE_EMAIL)){
            flash('error','Enter a valid name, username, and email address.');redirect('user_form',$id?['id'=>$id]:[]);
        }
        if(!$passwordIsString||($password!==''&&(strlen($password)<8||strlen($password)>1024))){
            flash('error','Passwords must contain at least 8 characters.');redirect('user_form',$id?['id'=>$id]:[]);
        }
        if(!$id&&strlen($password)<8){flash('error','New users require a password of at least 8 characters.');redirect('user_form');}
        if($id){
            $existingQuery=$pdo->prepare('SELECT id,role,active FROM users WHERE id=? AND clinic_id=? LIMIT 1');
            $existingQuery->execute([$id,clinic_id()]);$existingUser=$existingQuery->fetch();
            if(!$existingUser){flash('error','User account not found in this clinic.');redirect('users');}
            if((string)$existingUser['role']==='owner'){
                flash('error','This account is managed from the clinic profile and cannot be edited here.');redirect('users');
            }
            if($id===(int)(auth_user()['id']??0)&&(!$active||$role!==(string)$existingUser['role'])){
                flash('error','You cannot disable or change the role of your own account.');redirect('users');
            }
            $clinic=current_clinic();
            if($active&&empty($existingUser['active'])&&$clinic&&active_user_count(clinic_id())>=(int)$clinic['max_users']){
                flash('error','Your plan user limit has been reached. Upgrade the subscription to reactivate this account.');redirect('users');
            }
            if((string)$existingUser['role']==='admin'&&!empty($existingUser['active'])&&(!$active||$role!=='admin')){
                $otherAdmins=$pdo->prepare("SELECT COUNT(*) FROM users WHERE clinic_id=? AND role='admin' AND active=1 AND id<>?");
                $otherAdmins->execute([clinic_id(),$id]);
                if((int)$otherAdmins->fetchColumn()===0){flash('error','Keep at least one active clinic administrator.');redirect('user_form',['id'=>$id]);}
            }
        }
        // Usernames and email addresses are global login identifiers, so preserve the cross-clinic collision check.
        $dup=$pdo->prepare('SELECT id FROM users WHERE (username=? OR email=?) AND id<>?');$dup->execute([$username,$email,$id]);
        if($dup->fetch()){flash('error','Username or email is already used by another account.');redirect('user_form',$id?['id'=>$id]:[]);}
        try{
            if($id){
                if($password!==''){
                    $pdo->beginTransaction();
                    $pdo->prepare('UPDATE users SET name=?,username=?,email=?,password=?,role=?,active=? WHERE id=? AND clinic_id=?')->execute([$name,$username,$email,password_hash($password,PASSWORD_DEFAULT),$role,$active,$id,clinic_id()]);
                    $pdo->prepare('UPDATE password_reset_tokens SET used_at=? WHERE user_id=? AND used_at IS NULL')->execute([date('Y-m-d H:i:s'),$id]);
                    $pdo->commit();
                }else{
                    $pdo->prepare('UPDATE users SET name=?,username=?,email=?,role=?,active=? WHERE id=? AND clinic_id=?')->execute([$name,$username,$email,$role,$active,$id,clinic_id()]);
                }
            }else{
                $clinic=current_clinic();
                if($active&&$clinic&&active_user_count(clinic_id())>=(int)$clinic['max_users']){
                    flash('error','Your plan user limit has been reached. Upgrade the subscription to add more active users.');redirect('users');
                }
                $newLanguage=valid_locale((string)($clinic['locale']??current_language()));
                $pdo->prepare('INSERT INTO users (clinic_id,name,username,email,password,role,language,active,must_change_password,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)')->execute([clinic_id(),$name,$username,$email,password_hash($password,PASSWORD_DEFAULT),$role,$newLanguage,$active,1,date('Y-m-d H:i:s')]);
                $id=(int)$pdo->lastInsertId();
            }
        }catch(Throwable $e){
            if($pdo->inTransaction())$pdo->rollBack();
            error_log('Clinivexa user account save failed: '.$e->getMessage());
            flash('error','Could not save this user account. Please try again.');redirect('user_form',$id?['id'=>$id]:[]);
        }
        audit('saved','user',$id);
        if($isNewUser&&$active){$mailStatus=send_user_account_created_email($pdo,$id);if($mailStatus==='sent')flash('success','User account saved and welcome email sent.');elseif($mailStatus==='queued')flash('success','User account saved. The welcome email is queued for automatic delivery.');else flash('warning','User account saved, but the welcome email could not be sent or queued.');}
        else flash('success','User account saved.');
        redirect('users');
    }
    if ($action === 'change_my_password') {
        $current=$_POST['current_password']??null;
        $new=$_POST['new_password']??null;
        $confirm=$_POST['confirm_password']??null;
        if(!is_string($current)||!is_string($new)||!is_string($confirm)){
            flash('error','Please enter valid password values.');
            redirect('my_account');
        }
        $userId=(int)auth_user()['id'];
        $q=$pdo->prepare('SELECT password FROM users WHERE id=? AND active=1 LIMIT 1');
        $q->execute([$userId]);
        $hash=$q->fetchColumn();
        if(!is_string($hash)||$hash===''||!password_verify($current,$hash)){
            flash('error','Current password is incorrect.');
            redirect('my_account');
        }
        if(strlen($new)<8||$new!==$confirm){
            flash('error','New passwords must match and contain at least 8 characters.');
            redirect('my_account');
        }
        $pdo->beginTransaction();
        try{
            $passwordUpdate=$pdo->prepare('UPDATE users SET password=?,must_change_password=0 WHERE id=? AND active=1');
            $passwordUpdate->execute([password_hash($new,PASSWORD_DEFAULT),$userId]);
            if($passwordUpdate->rowCount()!==1)throw new RuntimeException('account_not_updated');
            $pdo->prepare('UPDATE password_reset_tokens SET used_at=? WHERE user_id=? AND used_at IS NULL')->execute([date('Y-m-d H:i:s'),$userId]);
            $pdo->commit();
        }catch(Throwable $e){
            if($pdo->inTransaction())$pdo->rollBack();
            error_log('Clinivexa account password change failed: '.$e->getMessage());
            flash('error','Could not change the password. Please try again.');
            redirect('my_account');
        }
        session_regenerate_id(true);
        $_SESSION['user']['must_change_password']=0;
        audit('password_changed','user',$userId);
        flash('success','Password changed successfully.');
        redirect('my_account');
    }

}

// v4: protect direct URLs, not only the sidebar links.
if (str_starts_with($page,'saas_') && !is_super_admin()) require_permission('saas.manage');
if (page_permission($page)==='__deny__') {
    http_response_code(404); render_header('not_found');
    echo '<div class="card empty-state workspace-error">'.icon_svg('search').'<span class="eyebrow">404</span><h1>Page not found</h1><p>Use the menu to continue, or return to your overview.</p><a class="btn primary" href="'.e(url(is_super_admin()?'saas_dashboard':'dashboard')).'">Return to dashboard</a></div>';
    render_footer(); exit;
}
if ($page !== 'my_account') require_permission(page_permission($page));
render_header($page);
switch ($page) {
    case 'dashboard': page_dashboard($pdo); break;
    case 'patients': page_patients($pdo); break;
    case 'patient_form': page_patient_form($pdo); break;
    case 'patient_clinical': page_patient_clinical($pdo); break;
            case 'consent_fill': page_consent_fill($pdo); break;
    case 'consultations': page_consultations($pdo); break;
    case 'consultation_form': page_consultation_form($pdo); break;
    case 'consent_form': page_consent_form($pdo); break;
    case 'sales': page_sales($pdo); break;
    case 'checkout': page_checkout($pdo); break;
    case 'sale_view': page_sale_view($pdo); break;
    case 'receipt': page_receipt($pdo); break;
    case 'packages': page_packages($pdo); break;
    case 'financial': page_financial($pdo); break;
    case 'accounting': page_accounting($pdo); break;
    case 'fiscal_invoicing': page_fiscal_invoicing($pdo); break;
    case 'locations': page_locations($pdo); break;
    case 'location_form': page_location_form($pdo); break;
    case 'rooms': page_rooms($pdo); break;
    case 'room_form': page_room_form($pdo); break;
    case 'staff_schedule': page_staff_schedule($pdo); break;
    case 'notifications': page_notifications($pdo); break;
    case 'professionals': page_professionals($pdo); break;
    case 'professional_form': page_professional_form($pdo); break;
    case 'services': page_services($pdo); break;
    case 'service_form': page_service_form($pdo); break;
    case 'appointments': page_appointments($pdo); break;
    case 'online_booking': page_online_booking($pdo); break;
    case 'booking_links': page_booking_links($pdo); break;
    case 'booking_link_form': page_booking_link_form($pdo); break;
    case 'forms': page_forms($pdo); break;
    case 'form_template_form': page_form_template_form($pdo); break;
    case 'form_request': page_form_request($pdo); break;
    case 'form_submission': page_form_submission($pdo); break;
    case 'waitlist': page_waitlist($pdo); break;
    case 'contracts': page_contracts($pdo); break;
    case 'contract_form': page_contract_form($pdo); break;
    case 'contract_view': page_contract_view($pdo); break;
    case 'appointment_form': page_appointment_form($pdo); break;
    case 'audit': page_audit($pdo); break;
    case 'users': page_users($pdo); break;
    case 'user_form': page_user_form($pdo); break;
    case 'clinic_settings': page_clinic_settings($pdo); break;
    case 'subscription': page_subscription($pdo); break;
    case 'saas_dashboard': page_saas_dashboard($pdo); break;
    case 'saas_clinics': page_saas_clinics($pdo); break;
    case 'saas_clinic': page_saas_clinic($pdo); break;
    case 'saas_plans': page_saas_plans($pdo); break;
    case 'saas_plan_form': page_saas_plan_form($pdo); break;
    case 'saas_subscriptions': page_saas_subscriptions($pdo); break;
    case 'saas_subscription_edit': page_saas_subscription_edit($pdo); break;
    case 'saas_billing': page_saas_billing($pdo); break;
    case 'saas_settings': page_saas_settings($pdo); break;
    case 'my_account': page_my_account($pdo); break;
    default: echo '<div class="card"><h2>Page not found</h2></div>';
}
render_footer();


function online_booking_public_url(?array $clinic=null): string {
    $clinic=$clinic?:current_clinic();
    $slug=(string)($clinic['slug']??'');
    return app_base_url().'/index.php?page=book_clinic&clinic='.rawurlencode($slug).'&lang='.rawurlencode(current_language());
}
function online_booking_match_user(PDO $pdo,int $clinicId,array $professional): int {
    $linked=(int)($professional['user_id']??0);
    if($linked<1)return 0;
    $q=$pdo->prepare('SELECT COUNT(*) FROM users WHERE id=? AND clinic_id=? AND active=1');$q->execute([$linked,$clinicId]);
    return (int)$q->fetchColumn()>0?$linked:0;
}
function online_booking_schedule(PDO $pdo,int $clinicId,array $professional,int $locationId,int $dayOfWeek): ?array {
    $professionalId=(int)($professional['id']??0);
    if($professionalId>0){
        $q=$pdo->prepare('SELECT start_time,end_time,break_start,break_end,max_appointments FROM staff_schedules WHERE clinic_id=? AND professional_id=? AND location_id=? AND day_of_week=? LIMIT 1');
        $q->execute([$clinicId,$professionalId,$locationId,$dayOfWeek]);
        $row=$q->fetch();
        if($row)return $row;
    }
    // Legacy fallback while older schedule rows are being backfilled by the workflow migration.
    $userId=online_booking_match_user($pdo,$clinicId,$professional);
    if($userId>0){
        $q=$pdo->prepare('SELECT start_time,end_time,break_start,break_end,max_appointments FROM staff_schedules WHERE clinic_id=? AND user_id=? AND location_id=? AND day_of_week=? LIMIT 1');
        $q->execute([$clinicId,$userId,$locationId,$dayOfWeek]);
        $row=$q->fetch();
        if($row)return $row;
    }
    return null;
}
function online_booking_setting(PDO $pdo,int $clinicId,string $name,string $default=''): string {
    $key='clinic_'.$clinicId.'_online_booking_'.$name;
    try{$q=$pdo->prepare('SELECT setting_value FROM saas_settings WHERE setting_key=? LIMIT 1');$q->execute([$key]);$value=$q->fetchColumn();return ($value===false||$value===null||$value==='')?$default:(string)$value;}
    catch(Throwable $e){return $default;}
}
function online_booking_interval_setting(PDO $pdo,int $clinicId): string {
    $value=online_booking_setting($pdo,$clinicId,'interval','service');
    return in_array($value,['service','15','30','45','60'],true)?$value:'service';
}
function online_booking_buffer_minutes(PDO $pdo,int $clinicId): int {
    $value=(int)online_booking_setting($pdo,$clinicId,'buffer','0');
    return in_array($value,[0,5,10,15,30],true)?$value:0;
}
function online_booking_interval_minutes(PDO $pdo,int $clinicId,int $serviceDuration): int {
    $setting=online_booking_interval_setting($pdo,$clinicId);
    return $setting==='service'?max(5,$serviceDuration):max(5,(int)$setting);
}
function online_booking_window_days(PDO $pdo,int $clinicId): int {$v=(int)online_booking_setting($pdo,$clinicId,'window_days','60');return in_array($v,[14,30,60,90,180,365],true)?$v:60;}
function online_booking_min_notice_minutes(PDO $pdo,int $clinicId): int {$v=(int)online_booking_setting($pdo,$clinicId,'min_notice','60');return in_array($v,[0,60,120,360,720,1440,2880],true)?$v:60;}
function online_booking_eligible_professionals(PDO $pdo,int $clinicId,int $serviceId,int $locationId,int $professionalId=0): array {
    try{
        $sql='SELECT DISTINCT p.id,p.user_id,p.name,p.email,p.title,p.specialty,p.bio FROM professionals p JOIN professional_services ps ON ps.professional_id=p.id AND ps.clinic_id=p.clinic_id JOIN professional_locations pl ON pl.professional_id=p.id AND pl.clinic_id=p.clinic_id WHERE p.clinic_id=? AND p.active=1 AND ps.service_id=? AND pl.location_id=?';$args=[$clinicId,$serviceId,$locationId];
        if($professionalId>0){$sql.=' AND p.id=?';$args[]=$professionalId;}$sql.=' ORDER BY p.name';$q=$pdo->prepare($sql);$q->execute($args);return $q->fetchAll();
    }catch(Throwable $e){return [];}
}
function online_booking_professional_eligible(PDO $pdo,int $clinicId,int $professionalId,int $serviceId,int $locationId): bool {foreach(online_booking_eligible_professionals($pdo,$clinicId,$serviceId,$locationId,$professionalId) as $p)return true;return false;}
function online_booking_blackout_conflict(PDO $pdo,int $clinicId,int $professionalId,int $locationId,string $start,string $end): bool {
    if(!db_table_exists($pdo,'booking_blackouts'))return false;try{$q=$pdo->prepare("SELECT COUNT(*) FROM booking_blackouts WHERE clinic_id=? AND active=1 AND starts_at<? AND ends_at>? AND (professional_id IS NULL OR professional_id=?) AND (location_id IS NULL OR location_id=?)");$q->execute([$clinicId,$end,$start,$professionalId,$locationId]);return (int)$q->fetchColumn()>0;}catch(Throwable $e){return false;}
}
function online_booking_available_slots(PDO $pdo,int $clinicId,int $serviceId,int $locationId,int $professionalFilter,string $date,int $excludeAppointmentId=0): array {
    $dt=DateTime::createFromFormat('!Y-m-d',$date);
    if(!$dt || $dt->format('Y-m-d')!==$date)return [];
    $dayTs=$dt->getTimestamp();$todayTs=strtotime(date('Y-m-d'));$window=online_booking_window_days($pdo,$clinicId);if($dayTs<$todayTs||$dayTs>strtotime('+'.$window.' days',$todayTs))return [];
    $svc=$pdo->prepare('SELECT duration_minutes FROM services WHERE id=? AND clinic_id=? AND active=1 LIMIT 1');
    $svc->execute([$serviceId,$clinicId]);$durationRaw=$svc->fetchColumn();if($durationRaw===false)return [];$duration=max(5,(int)$durationRaw);
    $interval=online_booking_interval_minutes($pdo,$clinicId,$duration);
    $buffer=online_booking_buffer_minutes($pdo,$clinicId);
    $loc=$pdo->prepare('SELECT COUNT(*) FROM locations WHERE id=? AND clinic_id=? AND active=1');$loc->execute([$locationId,$clinicId]);
    if(!(int)$loc->fetchColumn())return [];
    $professionals=online_booking_eligible_professionals($pdo,$clinicId,$serviceId,$locationId,$professionalFilter);if(!$professionals)return [];
    $day=(int)$dt->format('w');$slots=[];$now=time()+online_booking_min_notice_minutes($pdo,$clinicId)*60;
    foreach($professionals as $pro){
        $pid=(int)$pro['id'];$schedule=online_booking_schedule($pdo,$clinicId,$pro,$locationId,$day);if(!$schedule)continue;
        $startTs=strtotime($date.' '.substr((string)$schedule['start_time'],0,8));
        $closeTs=strtotime($date.' '.substr((string)$schedule['end_time'],0,8));
        if(!$startTs||!$closeTs||$closeTs<=$startTs)continue;
        $breakStart=!empty($schedule['break_start'])?strtotime($date.' '.substr((string)$schedule['break_start'],0,8)):0;
        $breakEnd=!empty($schedule['break_end'])?strtotime($date.' '.substr((string)$schedule['break_end'],0,8)):0;
        $dayCount=$pdo->prepare("SELECT COUNT(*) FROM appointments WHERE clinic_id=? AND professional_id=? AND location_id=? AND DATE(starts_at)=? AND status NOT IN ('cancelled','no_show') AND id<>?");
        $dayCount->execute([$clinicId,$pid,$locationId,$date,$excludeAppointmentId]);
        $max=max(1,(int)($schedule['max_appointments']??24));if((int)$dayCount->fetchColumn()>=$max)continue;
        $aq=$pdo->prepare("SELECT starts_at,ends_at FROM appointments WHERE clinic_id=? AND professional_id=? AND DATE(starts_at)=? AND status NOT IN ('cancelled','no_show') AND id<>? ORDER BY starts_at");
        $aq->execute([$clinicId,$pid,$date,$excludeAppointmentId]);$busy=$aq->fetchAll();
        for($candidate=$startTs;$candidate+($duration+$buffer)*60<=$closeTs;$candidate+=$interval*60){
            $end=$candidate+$duration*60;$blockEnd=$end+$buffer*60;if($candidate<$now)continue;
            if($breakStart&&$breakEnd&&$candidate<$breakEnd&&$blockEnd>$breakStart)continue;
            if(online_booking_blackout_conflict($pdo,$clinicId,$pid,$locationId,date('Y-m-d H:i:s',$candidate),date('Y-m-d H:i:s',$blockEnd)))continue;
            $blocked=false;foreach($busy as $b){$bs=strtotime((string)$b['starts_at']);$be=strtotime((string)$b['ends_at'])+$buffer*60;if($candidate<$be&&$blockEnd>$bs){$blocked=true;break;}}
            if($blocked)continue;
            $key=date('H:i',$candidate);
            if($professionalFilter===0 && isset($slots[$key]))continue;
            $slots[$professionalFilter===0?$key:$key.'-'.$pid]=[
                'professional_id'=>$pid,'professional_name'=>(string)$pro['name'],'start'=>date('Y-m-d H:i:s',$candidate),'end'=>date('Y-m-d H:i:s',$end),'block_end'=>date('Y-m-d H:i:s',$blockEnd),'label'=>date('g:i A',$candidate),'duration_minutes'=>$duration,'interval_minutes'=>$interval,'buffer_minutes'=>$buffer
            ];
        }
    }
    uasort($slots,fn($a,$b)=>strcmp($a['start'],$b['start']));
    return array_slice(array_values($slots),0,64);
}


function patient_manage_can_change(array $appointment,int $deadlineMinutes): bool {
    $status=(string)($appointment['status']??'');
    if(in_array($status,['cancelled','no_show','completed'],true)) return false;
    $start=strtotime((string)($appointment['starts_at']??''));
    return $start!==false && $start>time()+max(0,$deadlineMinutes)*60;
}
function patient_manage_deadline_label(int $minutes): string {
    if($minutes<=0)return 'Any time before the appointment';
    if($minutes===120)return '2 hours before';
    if($minutes===720)return '12 hours before';
    if($minutes===1440)return '24 hours before';
    if($minutes===2880)return '48 hours before';
    return 'Any time before the appointment';
}
function page_patient_manage_appointment(PDO $pdo,string $token): void {
    header('Cache-Control: private, no-store, max-age=0');
    header('Pragma: no-cache');
    header('Referrer-Policy: no-referrer');
    $appointment=appointment_manage_lookup($pdo,$token);
    if($appointment&&!empty($appointment['clinic_timezone']))date_default_timezone_set(valid_timezone((string)$appointment['clinic_timezone']));
    $error='';$successMessage='';
    if(!$appointment){
        ?><!doctype html><html lang="<?=e(current_language())?>" dir="<?=e(language_dir())?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex,nofollow"><title>Appointment unavailable · Clinivexa</title><link rel="stylesheet" href="assets/style.css?v=20260901-public-large-type"><link rel="stylesheet" href="assets/brand.css"><link rel="stylesheet" href="assets/premium.css?v=20260902-public-premium-63"><link rel="stylesheet" href="assets/professional.css?v=20261105-staff-schedule-fix"><script defer src="assets/professional.js?v=20261105-sidebar-scroll-restore"></script><link rel="stylesheet" href="assets/experience.css?v=20261201-mfa-account-clean"><noscript><style>@media(max-width:960px){body.app-body .sidebar{position:relative;width:100%;height:auto;transform:none!important}body.app-body .sidebar nav{max-height:45vh}body.app-body .mobile-menu,body.app-body .workspace-search,body.app-body .topbar-search,body.app-body .sidebar-close{display:none!important}}@media(max-width:1280px){body.marketing-body .marketing-nav{flex-wrap:wrap}body.marketing-body .marketing-links{display:flex;position:static;flex:0 0 100%;order:5;max-height:none;box-shadow:none}body.marketing-body .marketing-menu-btn{display:none}}</style></noscript><script defer src="assets/experience.js?v=20260910-80"></script></head><body class="public-booking-body"><main class="public-booking-shell"><section class="public-booking-card"><div class="public-brand"><img class="brand-logo-icon public-brand-icon" src="assets/brand/clinivexa-logo-icon.png" alt="Clinivexa"><div><strong>Clinivexa</strong><small>Appointment management</small></div></div><div class="booking-result"><span>!</span><h1>Appointment link unavailable</h1><p>This secure appointment link is invalid or no longer available.</p></div></section></main></body></html><?php
        return;
    }
    $clinicId=(int)$appointment['clinic_id'];$appointmentId=(int)$appointment['id'];
    $deadline=appointment_change_deadline_minutes_setting($pdo,$clinicId);
    $manageDate=(string)($_POST['manage_date']??$_GET['manage_date']??date('Y-m-d',strtotime((string)$appointment['starts_at'])));
    if(!DateTime::createFromFormat('!Y-m-d',$manageDate))$manageDate=date('Y-m-d',strtotime((string)$appointment['starts_at']));
    if($_SERVER['REQUEST_METHOD']==='POST'){
        verify_csrf();$action=(string)($_POST['manage_action']??'');
        $appointment=appointment_manage_lookup($pdo,$token)?:$appointment;
        $canChange=patient_manage_can_change($appointment,$deadline);
        if(!$canChange){$error='This appointment can no longer be changed online. Please contact the clinic.';}
        elseif($action==='cancel'){
            $pdo->prepare("UPDATE appointments SET status='cancelled',updated_at=? WHERE id=? AND clinic_id=?")->execute([date('Y-m-d H:i:s'),$appointmentId,$clinicId]);
            try{$pdo->prepare('DELETE FROM appointment_reminder_log WHERE appointment_id=?')->execute([$appointmentId]);}catch(Throwable $e){}
            $patientName=trim((string)$appointment['first_name'].' '.(string)$appointment['last_name']);
            $pdo->prepare('INSERT INTO notifications(clinic_id,user_id,type,title,message,action_url,created_at) VALUES(?,?,?,?,?,?,?)')->execute([$clinicId,null,'warning','Appointment cancelled online',$patientName.' cancelled '.(string)$appointment['service_name'].' for '.date('M j, Y g:i A',strtotime((string)$appointment['starts_at'])).'.','index.php?page=appointment_form&id='.$appointmentId,date('Y-m-d H:i:s')]);
            queue_patient_appointment_email($pdo,$appointmentId,'cancelled');
            notify_waitlist_matches($pdo,$clinicId,(int)$appointment['service_id'],(int)$appointment['location_id'],(int)$appointment['professional_id'],(string)$appointment['starts_at']);
            $successMessage='Your appointment has been cancelled.';
        }elseif($action==='reschedule'){
            $slotRaw=(string)($_POST['slot']??'');$parts=explode('|',$slotRaw,2);$pid=(int)($parts[0]??0);$slotStart=(string)($parts[1]??'');
            if($pid!==(int)$appointment['professional_id']||$slotStart===''){$error='Choose a new appointment time.';}else{
                $slots=online_booking_available_slots($pdo,$clinicId,(int)$appointment['service_id'],(int)$appointment['location_id'],$pid,$manageDate,$appointmentId);$chosen=null;
                foreach($slots as $slot)if((int)$slot['professional_id']===$pid&&(string)$slot['start']===$slotStart){$chosen=$slot;break;}
                if(!$chosen){$error='That appointment time is no longer available. Please choose another time.';}else{
                    $lockDate=date('Y-m-d',strtotime((string)$chosen['start']));$lockHeld=acquire_booking_lock($pdo,$clinicId,$pid,$lockDate,5);
                    if(!$lockHeld){$error='That appointment time is being booked by someone else. Please choose another time.';}else{$roomId=(int)($appointment['room_id']??0);$roomLockHeld=false;if($roomId>0){$roomLockHeld=acquire_room_booking_lock($pdo,$clinicId,$roomId,$lockDate,5);if(!$roomLockHeld){release_booking_lock($pdo,$clinicId,$pid,$lockDate);$error='That room is being booked by someone else. Please choose another time.';}}if($roomId===0||$roomLockHeld){try{
                        $fresh=online_booking_available_slots($pdo,$clinicId,(int)$appointment['service_id'],(int)$appointment['location_id'],$pid,$manageDate,$appointmentId);$still=false;
                        foreach($fresh as $slot)if((int)$slot['professional_id']===$pid&&(string)$slot['start']===(string)$chosen['start']){$still=true;break;}
                        if(!$still)throw new RuntimeException('slot_conflict');
                        $buffer=online_booking_buffer_minutes($pdo,$clinicId);$blockEnd=(string)($chosen['block_end']??date('Y-m-d H:i:s',strtotime((string)$chosen['end'])+$buffer*60));
                        $conf=$pdo->prepare("SELECT COUNT(*) FROM appointments WHERE clinic_id=? AND professional_id=? AND id<>? AND status NOT IN ('cancelled','no_show') AND starts_at<? AND DATE_ADD(ends_at, INTERVAL {$buffer} MINUTE) > ?");
                        $conf->execute([$clinicId,$pid,$appointmentId,$blockEnd,(string)$chosen['start']]);if((int)$conf->fetchColumn()>0)throw new RuntimeException('slot_conflict');
                        if($roomId>0){$roomConf=$pdo->prepare("SELECT COUNT(*) FROM appointments WHERE clinic_id=? AND room_id=? AND id<>? AND status NOT IN ('cancelled','no_show') AND starts_at<? AND ends_at>?");$roomConf->execute([$clinicId,$roomId,$appointmentId,$blockEnd,(string)$chosen['start']]);if((int)$roomConf->fetchColumn()>0)throw new RuntimeException('slot_conflict');}
                        $pdo->beginTransaction();
                        $pdo->prepare("UPDATE appointments SET starts_at=?,ends_at=?,status='pending',updated_at=? WHERE id=? AND clinic_id=?")->execute([(string)$chosen['start'],(string)$chosen['end'],date('Y-m-d H:i:s'),$appointmentId,$clinicId]);
                        try{$pdo->prepare('DELETE FROM appointment_reminder_log WHERE appointment_id=?')->execute([$appointmentId]);}catch(Throwable $e){}
                        $patientName=trim((string)$appointment['first_name'].' '.(string)$appointment['last_name']);
                        $pdo->prepare('INSERT INTO notifications(clinic_id,user_id,type,title,message,action_url,created_at) VALUES(?,?,?,?,?,?,?)')->execute([$clinicId,null,'info','Appointment reschedule requested',$patientName.' requested a new time: '.date('M j, Y g:i A',strtotime((string)$chosen['start'])).'.','index.php?page=appointment_form&id='.$appointmentId,date('Y-m-d H:i:s')]);
                        $pdo->commit();queue_patient_appointment_email($pdo,$appointmentId,'rescheduled');notify_waitlist_matches($pdo,$clinicId,(int)$appointment['service_id'],(int)$appointment['location_id'],(int)$appointment['professional_id'],(string)$appointment['starts_at']);$successMessage='Your new time was sent to the clinic for confirmation.';$manageDate=date('Y-m-d',strtotime((string)$chosen['start']));
                    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$error=$e->getMessage()==='slot_conflict'?'That appointment time is no longer available. Please choose another time.':'We could not change your appointment. Please contact the clinic.';}finally{if($roomLockHeld)release_room_booking_lock($pdo,$clinicId,$roomId,$lockDate);release_booking_lock($pdo,$clinicId,$pid,$lockDate);}
                    }
                }
                }
            }
        }
        $appointment=appointment_manage_lookup($pdo,$token)?:$appointment;
    }
    $deadline=appointment_change_deadline_minutes_setting($pdo,$clinicId);$canChange=patient_manage_can_change($appointment,$deadline);
    $windowDays=online_booking_window_days($pdo,$clinicId);$slots=$canChange?online_booking_available_slots($pdo,$clinicId,(int)$appointment['service_id'],(int)$appointment['location_id'],(int)$appointment['professional_id'],$manageDate,$appointmentId):[];
    $calendar=appointment_calendar_url($pdo,$appointmentId,current_language());$phone=trim((string)($appointment['clinic_phone']??''));$email=trim((string)($appointment['clinic_email']??''));$phoneHref=preg_replace('/[^0-9+]/','',$phone);
    $location=trim(implode(', ',array_filter([(string)($appointment['location_address']??''),(string)($appointment['location_city']??''),(string)($appointment['location_province']??''),(string)($appointment['location_postal_code']??''),(string)($appointment['location_country']??'')])));
    ?><!doctype html><html lang="<?=e(current_language())?>" dir="<?=e(language_dir())?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#0f1530"><title>Manage appointment · <?=e($appointment['clinic_name'])?></title><link rel="stylesheet" href="assets/style.css?v=20260901-public-large-type"><link rel="stylesheet" href="assets/brand.css"><link rel="stylesheet" href="assets/premium.css?v=20260902-public-premium-63"><link rel="icon" type="image/png" href="assets/brand/clinivexa-logo-icon.png"><link rel="stylesheet" href="assets/professional.css?v=20261105-staff-schedule-fix"><script defer src="assets/professional.js?v=20261105-sidebar-scroll-restore"></script><link rel="stylesheet" href="assets/experience.css?v=20261201-mfa-account-clean"><noscript><style>@media(max-width:960px){body.app-body .sidebar{position:relative;width:100%;height:auto;transform:none!important}body.app-body .sidebar nav{max-height:45vh}body.app-body .mobile-menu,body.app-body .workspace-search,body.app-body .topbar-search,body.app-body .sidebar-close{display:none!important}}@media(max-width:1280px){body.marketing-body .marketing-nav{flex-wrap:wrap}body.marketing-body .marketing-links{display:flex;position:static;flex:0 0 100%;order:5;max-height:none;box-shadow:none}body.marketing-body .marketing-menu-btn{display:none}}</style></noscript><script defer src="assets/experience.js?v=20260910-80"></script></head><body class="public-booking-body"><main class="public-booking-shell appointment-manage-shell"><section class="public-booking-card appointment-manage-card"><div class="public-brand public-brand-booking"><div class="public-brand-main"><img class="brand-logo-icon public-brand-icon" src="assets/brand/clinivexa-logo-icon.png" alt="Clinivexa"><div><strong><?=e($appointment['clinic_name'])?></strong><small>Secure appointment management</small></div></div><?php render_language_picker('public-language-picker'); ?></div>
    <div class="appointment-manage-title"><span class="eyebrow">YOUR APPOINTMENT</span><h1>Manage appointment</h1><p>View your appointment, add it to your calendar, or request a different time.</p></div>
    <?php if($successMessage!==''):?><div class="alert success"><?=e($successMessage)?></div><?php endif;?><?php if($error!==''):?><div class="alert error"><?=e($error)?></div><?php endif;?>
    <div class="appointment-manage-summary"><div><small>Status</small><strong><?=e(ucwords(str_replace('_',' ',(string)$appointment['status'])))?></strong></div><div><small>Service</small><strong><?=e($appointment['service_name'])?></strong></div><div><small>Professional</small><strong><?=e($appointment['professional_name'])?></strong></div><div><small>Date & time</small><strong><?=e(format_date_local((string)$appointment['starts_at'],true))?></strong></div><div><small>Location</small><strong><?=e($appointment['location_name']?:'Clinic')?></strong><?php if($location!==''):?><span><?=e($location)?></span><?php endif;?></div></div>
    <div class="appointment-manage-actions"><?php if($calendar!==''):?><a class="btn" href="<?=e($calendar)?>">Add to calendar</a><?php endif;?><?php if($phone!==''):?><a class="btn" href="tel:<?=e($phoneHref)?>">Call clinic</a><?php endif;?><?php if($email!==''):?><a class="btn" href="mailto:<?=e($email)?>">Email clinic</a><?php endif;?></div>
    <?php if($canChange):?><section class="appointment-reschedule-section"><div class="card-head"><div><span class="card-kicker">RESCHEDULE</span><h2>Choose another time</h2><p>The clinic will confirm the new time after you submit your request.</p></div></div><form method="get" class="appointment-manage-date-form"><input type="hidden" name="page" value="appointment_manage"><input type="hidden" name="token" value="<?=e($token)?>"><input type="hidden" name="lang" value="<?=e(current_language())?>"><label>New date<input type="date" name="manage_date" min="<?=date('Y-m-d')?>" max="<?=date('Y-m-d',strtotime('+'.$windowDays.' days'))?>" value="<?=e($manageDate)?>"></label><button class="btn" type="submit">Show times</button></form><?php if(!$slots):?><div class="online-no-slots"><strong>No available times on this date</strong><p>Try another date or contact the clinic.</p></div><?php else:?><form method="post" class="appointment-reschedule-form"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="manage_action" value="reschedule"><input type="hidden" name="manage_date" value="<?=e($manageDate)?>"><div class="online-slot-grid"><?php foreach($slots as $i=>$slot):?><label class="online-slot"><input type="radio" name="slot" value="<?=(int)$slot['professional_id']?>|<?=e($slot['start'])?>" <?=$i===0?'checked':''?> required><span><b><?=e($slot['label'])?></b></span></label><?php endforeach;?></div><button class="btn primary full" type="submit">Request new time</button></form><?php endif;?></section><section class="appointment-cancel-section"><div><strong>Need to cancel?</strong><p>Online changes are allowed until <?=e(patient_manage_deadline_label($deadline))?>.</p></div><form method="post" onsubmit="return confirm('Cancel this appointment?')"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="manage_action" value="cancel"><button class="btn danger" type="submit">Cancel appointment</button></form></section><?php else:?><div class="appointment-change-closed"><strong>Online changes are unavailable.</strong><p>This appointment is cancelled, completed, too close to the start time, or otherwise locked. Please contact the clinic if you need help.</p></div><?php endif;?><p class="public-security">This private link gives access only to this appointment. Do not share it publicly.</p></section></main></body></html><?php
}
function appointment_calendar_ics_text(string $value): string {
    $value=str_replace("\\","\\\\",$value);
    $value=str_replace(["\r\n","\r","\n"],"\\n",$value);
    return str_replace([";",","],["\\;","\\,"],$value);
}
function serve_patient_appointment_calendar(PDO $pdo,string $token): void {
    $r=appointment_calendar_lookup($pdo,$token);
    if(!$r){http_response_code(404);exit('Calendar link not found or expired.');}
    try{$tz=new DateTimeZone(valid_timezone((string)($r['clinic_timezone']??'UTC')));}catch(Throwable $e){$tz=new DateTimeZone('UTC');}
    $utc=new DateTimeZone('UTC');
    $start=new DateTime((string)$r['starts_at'],$tz);$end=new DateTime((string)$r['ends_at'],$tz);
    $start->setTimezone($utc);$end->setTimezone($utc);
    $status=(string)$r['status']==='cancelled'?'CANCELLED':'CONFIRMED';
    $summary=appointment_calendar_ics_text(trim((string)($r['patient_name']??''))?:'Clinic appointment');
    $ics="BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Clinivexa//Appointment//EN\r\nCALSCALE:GREGORIAN\r\nMETHOD:PUBLISH\r\nBEGIN:VEVENT\r\n";
    $ics.='UID:clinivexa-'.hash('sha256',$token).'@clinivexa.com'."\r\n";
    $ics.='DTSTAMP:'.gmdate('Ymd\\THis\\Z')."\r\n";
    $ics.='DTSTART:'.$start->format('Ymd\\THis\\Z')."\r\n";
    $ics.='DTEND:'.$end->format('Ymd\\THis\\Z')."\r\n";
    $ics.='SUMMARY:'.$summary."\r\n";
    $ics.="CLASS:PRIVATE\r\nSTATUS:".$status."\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: attachment; filename="clinic-appointment.ics"');
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    echo $ics;
}
function clinic_calendar_ics_escape(string $value): string {
    return str_replace(["\\","\r\n","\r","\n",",",";"],["\\\\",'', '', '\\n','\\,','\\;'],$value);
}
function clinic_calendar_ics_line(string $line): string {
    $out='';$part='';$length=0;
    foreach(preg_split('//u',$line,-1,PREG_SPLIT_NO_EMPTY)?:str_split($line) as $char){$size=strlen($char);if($length+$size>73){$out.=$part."\r\n ";$part='';$length=1;}$part.=$char;$length+=$size;}
    return $out.$part."\r\n";
}
function serve_clinic_calendar_feed(PDO $pdo,string $token): void {
    header('Cache-Control: private, no-store, max-age=0');header('Pragma: no-cache');header('Expires: 0');header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex, nofollow, noarchive');header('X-Content-Type-Options: nosniff');
    if(!preg_match('/^[a-f0-9]{64}$/',$token)){http_response_code(404);exit('Calendar not found.');}
    $q=$pdo->prepare("SELECT f.clinic_id,c.name,c.timezone FROM clinic_calendar_feeds f JOIN clinics c ON c.id=f.clinic_id AND c.status='active' AND c.subscription_status IN ('trial','active','past_due') WHERE f.token_hash=? LIMIT 1");$q->execute([hash('sha256',$token)]);$feed=$q->fetch();
    if(!$feed){http_response_code(404);exit('Calendar not found.');}
    $clinicId=(int)$feed['clinic_id'];$zone=new DateTimeZone(valid_timezone((string)($feed['timezone']??'UTC')));$utc=new DateTimeZone('UTC');
    $now=new DateTimeImmutable('now',$zone);$from=$now->modify('-30 days')->format('Y-m-d H:i:s');$to=$now->modify('+365 days')->format('Y-m-d H:i:s');
    $q=$pdo->prepare("SELECT a.id,a.starts_at,a.ends_at,a.status,a.updated_at,CONCAT_WS(' ',p.first_name,p.last_name) patient_name,l.name location_name,l.address,l.city,l.province,l.postal_code,l.country FROM appointments a JOIN patients p ON p.id=a.patient_id AND p.clinic_id=a.clinic_id LEFT JOIN locations l ON l.id=a.location_id AND l.clinic_id=a.clinic_id WHERE a.clinic_id=? AND a.starts_at>=? AND a.starts_at<? AND a.status IN ('pending','confirmed','arrived','in_consultation','completed','cancelled') ORDER BY a.starts_at ASC");$q->execute([$clinicId,$from,$to]);$rows=$q->fetchAll();
    $lines=['BEGIN:VCALENDAR','VERSION:2.0','PRODID:-//Clinivexa//Clinic Calendar//EN','CALSCALE:GREGORIAN','METHOD:PUBLISH','X-WR-CALNAME:'.clinic_calendar_ics_escape((string)$feed['name'].' appointments'),'X-WR-TIMEZONE:'.clinic_calendar_ics_escape($zone->getName()),'REFRESH-INTERVAL;VALUE=DURATION:PT15M'];
    foreach($rows as $row){try{$start=new DateTime((string)$row['starts_at'],$zone);$end=new DateTime((string)$row['ends_at'],$zone);$modified=new DateTime((string)$row['updated_at'],$zone);}catch(Throwable $e){continue;}$start->setTimezone($utc);$end->setTimezone($utc);$modified->setTimezone($utc);$status=(string)$row['status'];$icalStatus=$status==='cancelled'?'CANCELLED':(($status==='pending')?'TENTATIVE':'CONFIRMED');$location=trim(implode(', ',array_filter([(string)($row['location_name']??''),(string)($row['address']??''),(string)($row['city']??''),(string)($row['province']??''),(string)($row['postal_code']??''),(string)($row['country']??'')])));
        $lines[]='BEGIN:VEVENT';$lines[]='UID:clinivexa-clinic-'.$clinicId.'-appointment-'.(int)$row['id'].'@clinivexa.com';$lines[]='DTSTAMP:'.$modified->format('Ymd\THis\Z');$lines[]='DTSTART:'.$start->format('Ymd\THis\Z');$lines[]='DTEND:'.$end->format('Ymd\THis\Z');$patientName=trim((string)($row['patient_name']??''));$lines[]='SUMMARY:'.clinic_calendar_ics_escape($patientName!==''?$patientName:'Clinic appointment');$lines[]='CLASS:PRIVATE';if($location!=='')$lines[]='LOCATION:'.clinic_calendar_ics_escape($location);$lines[]='STATUS:'.$icalStatus;$lines[]='SEQUENCE:'.max(0,$modified->getTimestamp());$lines[]='END:VEVENT';
    }
    $lines[]='END:VCALENDAR';$body='';foreach($lines as $line)$body.=clinic_calendar_ics_line($line);
    header('Content-Type: text/calendar; charset=utf-8');header('Content-Disposition: inline; filename="clinivexa-clinic-calendar.ics"');echo $body;
}

function online_booking_location_address(array $location): string {
    $parts=[];
    foreach(['address','city','province','postal_code','country'] as $key){$v=trim((string)($location[$key]??''));if($v!=='')$parts[]=$v;}
    return implode(', ',$parts);
}
function online_booking_time_for_clinic(array $clinic,string $time): string {
    $time=trim($time);if($time==='')return '';$ts=strtotime('2000-01-01 '.$time);if($ts===false)return $time;
    return date(($clinic['time_format']??'24')==='12'?'g:i A':'H:i',$ts);
}
function online_booking_location_hours(PDO $pdo,int $clinicId,int $locationId): array {
    try{
        $q=$pdo->prepare("SELECT ss.day_of_week,MIN(ss.start_time) start_time,MAX(ss.end_time) end_time,COUNT(DISTINCT ss.professional_id) staff_count FROM staff_schedules ss JOIN professionals p ON p.id=ss.professional_id AND p.clinic_id=ss.clinic_id AND p.active=1 WHERE ss.clinic_id=? AND ss.location_id=? GROUP BY ss.day_of_week ORDER BY ss.day_of_week");
        $q->execute([$clinicId,$locationId]);$rows=[];foreach($q->fetchAll() as $row)$rows[(int)$row['day_of_week']]=$row;return $rows;
    }catch(Throwable $e){return [];}
}
function online_booking_hours_html(PDO $pdo,array $clinic,array $location,bool $compact=false): string {
    $hours=online_booking_location_hours($pdo,(int)$clinic['id'],(int)$location['id']);
    $days=['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
    if(!$hours){
        $opening=trim((string)($location['opening_hours']??''));
        if($opening!=='')return '<div class="booking-hours-note">'.nl2br(e($opening)).'</div>';
        return '<div class="booking-hours-note">Online booking hours are not configured yet. Add working hours in Staff Schedule before sharing this location.</div>';
    }
    $html='<div class="booking-hours-list '.($compact?'compact':'').'">';
    foreach($days as $i=>$day){
        if(!isset($hours[$i]))continue;$row=$hours[$i];
        $html.='<span><b>'.e($day).'</b><em>'.e(online_booking_time_for_clinic($clinic,(string)$row['start_time'])).' – '.e(online_booking_time_for_clinic($clinic,(string)$row['end_time'])).'</em></span>';
    }
    return $html.'</div>';
}
function page_online_booking(PDO $pdo): void {
    $clinic=current_clinic()?:[];$url=online_booking_public_url($clinic);$cid=clinic_id();
    $counts=[];foreach(['services','professionals','locations'] as $table){$q=$pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE clinic_id=? AND active=1");$q->execute([$cid]);$counts[$table]=(int)$q->fetchColumn();}
    $ready=$counts['services']>0&&$counts['professionals']>0&&$counts['locations']>0;
    $q=$pdo->prepare('SELECT * FROM locations WHERE clinic_id=? AND active=1 ORDER BY name');$q->execute([$cid]);$locations=$q->fetchAll();
    $scheduledDays=0;try{$q=$pdo->prepare("SELECT COUNT(DISTINCT CONCAT(ss.professional_id,'-',ss.location_id,'-',ss.day_of_week)) FROM staff_schedules ss JOIN professionals p ON p.id=ss.professional_id AND p.clinic_id=ss.clinic_id AND p.active=1 WHERE ss.clinic_id=? AND ss.professional_id IS NOT NULL");$q->execute([$cid]);$scheduledDays=(int)$q->fetchColumn();}catch(Throwable $e){}
    $windowDays=online_booking_window_days($pdo,$cid);$minNotice=online_booking_min_notice_minutes($pdo,$cid);$reminderSettings=appointment_reminder_minutes_setting($pdo,$cid);$changeDeadline=appointment_change_deadline_minutes_setting($pdo,$cid);$from=format_date_local(date('Y-m-d'));$until=format_date_local(date('Y-m-d',strtotime('+'.$windowDays.' days')));
    $clinicAddress=trim((string)($clinic['address']??''));$phone=trim((string)($clinic['phone']??''));$email=trim((string)($clinic['email']??''));
    $intervalSetting=online_booking_interval_setting($pdo,$cid);$bufferMinutes=online_booking_buffer_minutes($pdo,$cid);
    $intervalSummary=$intervalSetting==='service'?'Match service duration':('Every '.$intervalSetting.' minutes');
    $bufferSummary=$bufferMinutes===0?'No buffer':($bufferMinutes.' minutes');
    $scheduledProfessionals=0;try{$q=$pdo->prepare('SELECT COUNT(DISTINCT ss.professional_id) FROM staff_schedules ss JOIN professionals p ON p.id=ss.professional_id AND p.clinic_id=ss.clinic_id AND p.active=1 WHERE ss.clinic_id=? AND ss.professional_id IS NOT NULL');$q->execute([$cid]);$scheduledProfessionals=(int)$q->fetchColumn();}catch(Throwable $e){}
    echo '<div class="page-title"><div><span class="eyebrow">PATIENT SCHEDULING</span><h1>Online Booking</h1><p>Manage the clinic information patients see and control exactly how appointment times are offered.</p></div><a class="btn primary" target="_blank" href="'.e($url).'">Open booking page</a></div>';
    if(!$ready)echo '<div class="alert warning"><strong>Finish setup before sharing this page.</strong> Add at least one active service, professional and location so patients can book.</div>';
    echo '<section class="card online-booking-command"><div class="online-booking-command-copy"><span class="card-kicker">YOUR PERMANENT BOOKING PAGE</span><h2>'.e((string)($clinic['name']??'Your clinic')).'</h2><p>Use this link on your website, Google Business Profile, Instagram, WhatsApp, email and QR codes.</p></div><div class="share-row"><input readonly value="'.e($url).'" id="online-booking-url"><button type="button" class="btn" data-copy-target="online-booking-url">Copy link</button><a class="btn" target="_blank" href="https://wa.me/?text='.rawurlencode('Book an appointment: '.$url).'">WhatsApp</a><a class="btn primary" target="_blank" href="'.e($url).'">Preview patient page</a></div></section>';
    echo '<div class="online-booking-info-grid">';
    echo '<section class="card booking-clinic-info-card"><div class="card-head"><div><span class="card-kicker">CLINIC INFORMATION</span><h2>What patients will see</h2><p>Keep this information accurate so patients know how to contact and find your clinic.</p></div>'.(is_owner()?'<a class="btn small" href="'.url('clinic_settings').'">Edit clinic info</a>':'').'</div><div class="booking-clinic-details">';
    echo '<div><span>'.icon_svg('clinic').'</span><p><small>Clinic</small><strong>'.e((string)($clinic['name']??'—')).'</strong></p></div>';
    echo '<div><span>'.icon_svg('phone').'</span><p><small>Phone</small><strong>'.e($phone!==''?$phone:'Not added yet').'</strong></p></div>';
    echo '<div><span>'.icon_svg('mail').'</span><p><small>Email</small><strong>'.e($email!==''?$email:'Not added yet').'</strong></p></div>';
    echo '<div><span>'.icon_svg('location').'</span><p><small>Address</small><strong>'.e($clinicAddress!==''?$clinicAddress:'Add your clinic address').'</strong></p></div>';
    echo '<div><span>'.icon_svg('schedule').'</span><p><small>Timezone</small><strong>'.e((string)($clinic['timezone']??'UTC')).'</strong></p></div>';
    echo '<div><span>'.icon_svg('calendar').'</span><p><small>Booking dates</small><strong>'.e($from).' – '.e($until).'</strong></p></div>';
    echo '</div></section>';
    echo '<section class="card booking-availability-card"><div class="card-head"><div><span class="card-kicker">ONLINE AVAILABILITY</span><h2>Booking availability</h2><p>Patients only see times that are still free in the clinic calendar.</p></div><a class="btn small" href="'.url('staff_schedule').'">Manage hours</a></div><div class="booking-availability-stats"><div><strong>'.$counts['services'].'</strong><span>active services</span></div><div><strong>'.$counts['professionals'].'</strong><span>professionals</span></div><div><strong>'.$counts['locations'].'</strong><span>locations</span></div><div><strong>'.$scheduledDays.'</strong><span>scheduled staff days</span></div><div><strong>'.$scheduledProfessionals.'</strong><span>professionals with schedules</span></div></div><div class="booking-window-callout"><span>'.icon_svg('calendar').'</span><div><strong>Patients can request appointments up to '.(int)$windowDays.' days ahead.</strong><p>Current online booking window: '.e($from).' through '.e($until).'. New requests arrive as Pending for your team to confirm.</p></div></div></section>';
    echo '</div>';
    echo '<section class="card booking-rules-card"><div class="card-head"><div><span class="card-kicker">SCHEDULING RULES</span><h2>Appointment start times</h2><p>Control how often a new appointment may start and how much cleanup or preparation time is protected between appointments.</p></div></div><div class="booking-rules-layout">';
    if(has_permission('booking_links.manage')){
        echo '<form method="post" class="booking-rules-form"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="save_online_booking_settings"><div class="form-grid"><label>Booking time interval<select name="booking_interval"><option value="service" '.($intervalSetting==='service'?'selected':'').'>Match service duration — Recommended</option><option value="15" '.($intervalSetting==='15'?'selected':'').'>Every 15 minutes</option><option value="30" '.($intervalSetting==='30'?'selected':'').'>Every 30 minutes</option><option value="45" '.($intervalSetting==='45'?'selected':'').'>Every 45 minutes</option><option value="60" '.($intervalSetting==='60'?'selected':'').'>Every 60 minutes</option></select><small>Match service duration means a 30-minute service starts every 30 minutes, a 60-minute service every 60 minutes, and so on.</small></label><label>Buffer between appointments<select name="booking_buffer"><option value="0" '.($bufferMinutes===0?'selected':'').'>No buffer</option><option value="5" '.($bufferMinutes===5?'selected':'').'>5 minutes</option><option value="10" '.($bufferMinutes===10?'selected':'').'>10 minutes</option><option value="15" '.($bufferMinutes===15?'selected':'').'>15 minutes</option><option value="30" '.($bufferMinutes===30?'selected':'').'>30 minutes</option></select><small>The buffer blocks time after each service for cleanup, notes, preparation or room reset.</small></label><label>Booking window<select name="booking_window_days">'.implode('',array_map(fn($v)=>'<option value="'.$v.'" '.($windowDays===$v?'selected':'').'>'.$v.' days ahead</option>',[14,30,60,90,180,365])).'</select><small>How far into the future patients can request appointments.</small></label><label>Minimum notice<select name="booking_min_notice">'.implode('',array_map(fn($v)=>'<option value="'.$v.'" '.($minNotice===$v?'selected':'').'>'.($v===0?'No minimum':(($v<1440?(int)($v/60):(int)($v/1440)).' '.($v<1440?(((int)($v/60)===1)?'hour':'hours'):(((int)($v/1440)===1)?'day':'days')))).'</option>',[0,60,120,360,720,1440,2880])).'</select><small>Prevents last-minute online bookings inside this notice period.</small></label><label>Patient changes allowed until<select name="booking_change_deadline"><option value="0" '.($changeDeadline===0?'selected':'').'>Any time before the appointment</option><option value="120" '.($changeDeadline===120?'selected':'').'>2 hours before</option><option value="720" '.($changeDeadline===720?'selected':'').'>12 hours before</option><option value="1440" '.($changeDeadline===1440?'selected':'').'>24 hours before</option><option value="2880" '.($changeDeadline===2880?'selected':'').'>48 hours before</option></select><small>After this deadline patients must contact the clinic to cancel or reschedule.</small></label><div class="booking-reminder-field wide"><span>Automatic email reminders</span><div class="booking-reminder-options"><label class="check-row"><input type="checkbox" name="reminder_2880" '.(in_array(2880,$reminderSettings,true)?'checked':'').'><span><strong>48 hours before</strong><small>Send a reminder two days before.</small></span></label><label class="check-row"><input type="checkbox" name="reminder_1440" '.(in_array(1440,$reminderSettings,true)?'checked':'').'><span><strong>24 hours before</strong><small>Recommended default reminder.</small></span></label><label class="check-row"><input type="checkbox" name="reminder_120" '.(in_array(120,$reminderSettings,true)?'checked':'').'><span><strong>2 hours before</strong><small>Useful as a same-day reminder.</small></span></label></div><small>Reminders are sent only for confirmed appointments with a patient email address.</small></div></div><div class="form-actions"><button class="btn primary" type="submit">Save booking rules</button></div></form>';
    }else{
        echo '<div class="booking-rules-readonly"><div><small>Booking time interval</small><strong>'.e($intervalSummary).'</strong></div><div><small>Buffer between appointments</small><strong>'.e($bufferSummary).'</strong></div></div>';
    }
    echo '<div class="booking-rule-preview"><span>'.icon_svg('calendar').'</span><div><small>CURRENT RULE</small><strong>'.e($intervalSummary).'</strong><p>'.($bufferMinutes>0?'<b>'.e($bufferMinutes.' minutes').'</b> <span>protected after every appointment.</span>':'Appointments can follow one another with no extra buffer.').'</p><em>Service duration always controls how long the appointment itself occupies the calendar.</em></div></div></div></section>';
    echo '<section class="card online-booking-locations-card"><div class="card-head"><div><span class="card-kicker">LOCATIONS & HOURS</span><h2>Where and when patients can book</h2><p>Contact information comes from Locations. Appointment times come from Staff schedule and your existing appointments.</p></div><a class="btn small" href="'.url('locations').'">Manage locations</a></div><div class="booking-location-admin-grid">';
    if(!$locations)echo '<div class="empty-state"><strong>No active locations yet</strong><p>Add a location to show patients where appointments take place.</p></div>';
    foreach($locations as $loc){$address=online_booking_location_address($loc);$locPhone=trim((string)($loc['phone']??''));$locEmail=trim((string)($loc['email']??''));echo '<article class="booking-location-admin"><div class="booking-location-admin-head"><span>'.icon_svg('location').'</span><div><strong>'.e($loc['name']).'</strong><small>'.e($address!==''?$address:'Address not added').'</small></div></div><div class="booking-location-contact">'.($locPhone!==''?'<span><b>Phone</b>'.e($locPhone).'</span>':'').($locEmail!==''?'<span><b>Email</b>'.e($locEmail).'</span>':'').'<span><b>Timezone</b>'.e((string)($loc['timezone']??$clinic['timezone']??'UTC')).'</span></div><div class="booking-location-hours"><b>Available hours</b>'.online_booking_hours_html($pdo,$clinic,$loc,true).'</div><a class="text-link" href="'.url('location_form',['id'=>$loc['id']]).'">Edit location '.icon_svg('arrow','inline-icon').'</a></article>';}
    echo '</div></section>';
    echo '<aside class="card online-booking-note"><span>'.icon_svg('calendar').'</span><div><strong>New online requests go straight to Appointments.</strong><p>They are created as Pending so your team can review, confirm, reschedule or cancel them from the normal appointment workflow.</p></div></aside>';
    $feedQuery=$pdo->prepare('SELECT created_at,updated_at FROM clinic_calendar_feeds WHERE clinic_id=? LIMIT 1');$feedQuery->execute([$cid]);$calendarFeed=$feedQuery->fetch()?:null;
    $revealedCalendarUrl=(string)($_SESSION['clinic_calendar_feed_reveal']??'');unset($_SESSION['clinic_calendar_feed_reveal']);
    echo '<section class="card clinic-calendar-card"><div class="card-head"><div><span class="card-kicker">CLINIC CALENDAR</span><h2>Share appointment times with your calendar apps</h2><p>Add the clinic schedule to Google Calendar, Apple Calendar, Outlook, or another app that supports calendar subscriptions.</p></div></div><div class="clinic-calendar-content"><div><strong>Private, read-only calendar</strong><p>Appointment times, patient names, and locations are included. Services and clinical notes remain hidden. Create, change, and cancel appointments in Clinivexa.</p><small>Add the link in your calendar app using “Subscribe by URL” or “Add calendar subscription.”</small></div>';
    if($revealedCalendarUrl!=='')echo '<div class="clinic-calendar-reveal"><label for="clinic-calendar-feed-url">Copy this private URL now</label><div><input id="clinic-calendar-feed-url" type="url" readonly value="'.e($revealedCalendarUrl).'" onclick="this.select()"><button type="button" class="btn" data-copy-target="clinic-calendar-feed-url">Copy link</button></div><small>For security, Clinivexa will not show this URL again after you leave this page. If you lose it, rotate the link.</small></div>';
    if(has_permission('booking_links.manage')){
        if($calendarFeed){echo '<div class="clinic-calendar-status"><span class="badge badge-confirmed">Calendar feed active</span><small>Created '.e(format_date_local((string)$calendarFeed['created_at'],true)).'</small><div class="clinic-calendar-actions"><form method="post"><input type="hidden" name="csrf" value="'.csrf_token().'"/><input type="hidden" name="action" value="create_clinic_calendar_feed"/><button class="btn" type="submit">Rotate private link</button></form><form method="post" onsubmit="return confirm(\'Revoke this calendar subscription? Connected calendar apps will stop receiving updates.\')"><input type="hidden" name="csrf" value="'.csrf_token().'"/><input type="hidden" name="action" value="revoke_clinic_calendar_feed"/><button class="btn danger" type="submit">Revoke link</button></form></div></div>';}else{echo '<div class="clinic-calendar-status"><span class="badge">No calendar link created</span><form method="post"><input type="hidden" name="csrf" value="'.csrf_token().'"/><input type="hidden" name="action" value="create_clinic_calendar_feed"/><button class="btn primary" type="submit">Create private calendar link</button></form></div>';}
    }
    echo '</div></section>';

}

function page_public_online_booking(PDO $pdo,string $slug): void {
    header('Cache-Control: private, no-store, max-age=0');
    header('Pragma: no-cache');
    header('Referrer-Policy: no-referrer');
    $q=$pdo->prepare("SELECT * FROM clinics WHERE slug=? AND status='active' AND subscription_status IN ('trial','active','past_due') LIMIT 1");$q->execute([$slug]);$clinic=$q->fetch();
    if($clinic&&!empty($clinic['timezone']))date_default_timezone_set(valid_timezone((string)$clinic['timezone']));
    $invalid=!$clinic;$error='';$success=false;$booked=null;
    $serviceId=(int)($_POST['service_id']??$_GET['service_id']??0);$locationId=(int)($_POST['location_id']??$_GET['location_id']??0);$professionalFilter=(int)($_POST['professional_id']??$_GET['professional_id']??0);$date=(string)($_POST['date']??$_GET['date']??date('Y-m-d'));
    if($clinic && $_SERVER['REQUEST_METHOD']==='POST'){
        verify_csrf();
        if(!empty($_POST['website']))$error='Unable to process this request.';else{
            $first=trim((string)($_POST['first_name']??''));$last=trim((string)($_POST['last_name']??''));$email=trim((string)($_POST['email']??''));$phone=trim((string)($_POST['phone']??''));$slotRaw=(string)($_POST['slot']??'');$identityCountry=valid_country_code((string)($clinic['country_code']??'OTHER'));$identityType=trim((string)($_POST['identity_document_type']??''));$identityNumber=trim((string)($_POST['identity_document_number']??''));$identityOptions=patient_identity_document_options($identityCountry);
            if(!$serviceId||!$locationId||$slotRaw===''||$first===''||$last===''||($email===''&&$phone==='')||$identityType===''||!isset($identityOptions[$identityType])||$identityNumber===''||empty($_POST['consent']))$error='Please complete all required fields, including your ID document.';
            elseif($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))$error='Enter a valid email address.';
            else{
                $parts=explode('|',$slotRaw,2);$slotPro=(int)($parts[0]??0);$slotStart=(string)($parts[1]??'');$slots=online_booking_available_slots($pdo,(int)$clinic['id'],$serviceId,$locationId,$professionalFilter,$date);$chosen=null;
                foreach($slots as $slot)if((int)$slot['professional_id']===$slotPro&&(string)$slot['start']===$slotStart){$chosen=$slot;break;}
                if(!$chosen)$error='That appointment time is no longer available. Please choose another time.';else{
                    $svc=$pdo->prepare('SELECT name FROM services WHERE id=? AND clinic_id=? AND active=1');$svc->execute([$serviceId,$clinic['id']]);$serviceName=(string)$svc->fetchColumn();
                    $loc=$pdo->prepare('SELECT name FROM locations WHERE id=? AND clinic_id=? AND active=1');$loc->execute([$locationId,$clinic['id']]);$locationName=(string)$loc->fetchColumn();
                    $buffer=online_booking_buffer_minutes($pdo,(int)$clinic['id']);$blockEnd=(string)($chosen['block_end']??date('Y-m-d H:i:s',strtotime($chosen['end'])+$buffer*60));$lockDate=date('Y-m-d',strtotime($chosen['start']));$lockHeld=acquire_booking_lock($pdo,(int)$clinic['id'],(int)$chosen['professional_id'],$lockDate,5);
                    if(!$lockHeld){$error='That appointment time is being booked by someone else. Please choose another time.';}else try{$freshSlots=online_booking_available_slots($pdo,(int)$clinic['id'],$serviceId,$locationId,(int)$chosen['professional_id'],$date);$stillAvailable=false;foreach($freshSlots as $fresh){if((int)$fresh['professional_id']===(int)$chosen['professional_id']&&(string)$fresh['start']===(string)$chosen['start']){$stillAvailable=true;break;}}if(!$stillAvailable)throw new RuntimeException('slot_conflict');$conflict=$pdo->prepare("SELECT COUNT(*) FROM appointments WHERE clinic_id=? AND professional_id=? AND status NOT IN ('cancelled','no_show') AND starts_at<? AND DATE_ADD(ends_at, INTERVAL {$buffer} MINUTE)>?");$conflict->execute([$clinic['id'],$chosen['professional_id'],$blockEnd,$chosen['start']]);if((int)$conflict->fetchColumn()>0)throw new RuntimeException('slot_conflict');$pdo->beginTransaction();$patientId=0;
                        if($email!==''||$phone!==''){
                            $find=$pdo->prepare('SELECT id,first_name,last_name FROM patients WHERE clinic_id=? AND ((email<>\'\' AND LOWER(email)=LOWER(?)) OR (phone<>\'\' AND phone=?)) ORDER BY id DESC');$find->execute([$clinic['id'],$email,$phone]);
                            $sf=mb_strtolower($first,'UTF-8');$sl=mb_strtolower($last,'UTF-8');foreach($find->fetchAll() as $candidate){if(mb_strtolower(trim((string)$candidate['first_name']),'UTF-8')===$sf&&mb_strtolower(trim((string)$candidate['last_name']),'UTF-8')===$sl){$patientId=(int)$candidate['id'];break;}}
                        }
                        if(!$patientId){$pdo->prepare('INSERT INTO patients(clinic_id,first_name,last_name,email,phone,preferred_language,identity_document_country,identity_document_type,identity_document_number,date_of_birth,gender,allergies,medical_alerts,notes,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$clinic['id'],$first,$last,$email,$phone,valid_locale(current_language()),$identityCountry,$identityType,$identityNumber,($_POST['date_of_birth']??'')?:null,'','','','Created through online booking.',date('Y-m-d H:i:s'),date('Y-m-d H:i:s')]);$patientId=(int)$pdo->lastInsertId();}
                        $notes='Online booking request'.(trim((string)($_POST['notes']??''))!==''?': '.trim((string)$_POST['notes']):'');
                        $pdo->prepare('INSERT INTO appointments(clinic_id,patient_id,professional_id,service_id,location_id,room_id,starts_at,ends_at,status,room,notes,created_by,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$clinic['id'],$patientId,$chosen['professional_id'],$serviceId,$locationId,null,$chosen['start'],$chosen['end'],'pending','',$notes,null,date('Y-m-d H:i:s'),date('Y-m-d H:i:s')]);
                        $appointmentId=(int)$pdo->lastInsertId();$pdo->prepare('INSERT INTO notifications(clinic_id,user_id,type,title,message,action_url,created_at) VALUES(?,?,?,?,?,?,?)')->execute([$clinic['id'],null,'success','New online booking',$first.' '.$last.' requested '.$serviceName.' for '.date('M j, Y g:i A',strtotime($chosen['start'])).'.','index.php?page=appointment_form&id='.$appointmentId,date('Y-m-d H:i:s')]);$pdo->commit();
                        $manageUrl=appointment_manage_url($pdo,$appointmentId,current_language());$calendarUrl=appointment_calendar_url($pdo,$appointmentId,current_language());$portalUrl=patient_portal_url($pdo,$patientId,current_language());create_auto_form_requests_for_appointment($pdo,$appointmentId);try{$wm=$pdo->prepare("UPDATE waitlist_entries SET status='booked',booked_appointment_id=?,updated_at=? WHERE clinic_id=? AND service_id=? AND status IN ('waiting','notified') AND date_from<=? AND date_to>=? AND ((patient_id IS NOT NULL AND patient_id=?) OR (email IS NOT NULL AND email<>'' AND LOWER(email)=LOWER(?)) OR (phone IS NOT NULL AND phone<>'' AND phone=?))");$bookDate=date('Y-m-d',strtotime((string)$chosen['start']));$wm->execute([$appointmentId,date('Y-m-d H:i:s'),$clinic['id'],$serviceId,$bookDate,$bookDate,$patientId,$email,$phone]);}catch(Throwable $ignored){}$success=true;$booked=['service'=>$serviceName,'location'=>$locationName,'professional'=>$chosen['professional_name'],'start'=>$chosen['start'],'manage_url'=>$manageUrl,'calendar_url'=>$calendarUrl,'portal_url'=>$portalUrl];queue_patient_appointment_email($pdo,$appointmentId,'requested');
                    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$error=$e->getMessage()==='slot_conflict'?'That appointment time is no longer available. Please choose another time.':'We could not save your appointment. Please contact the clinic.';}finally{release_booking_lock($pdo,(int)$clinic['id'],(int)$chosen['professional_id'],$lockDate);}
                }
            }
        }
    }
    $services=[];$professionals=[];$locations=[];$slots=[];$selectedServiceDuration=0;$selectedServiceRow=null;$selectedProfessionalRow=null;$effectiveInterval=0;$bookingBuffer=0;
    if($clinic){$a=$pdo->prepare('SELECT id,name,duration_minutes,price,description,category FROM services WHERE clinic_id=? AND active=1 ORDER BY name');$a->execute([$clinic['id']]);$services=$a->fetchAll();foreach($services as $serviceRow)if((int)$serviceRow['id']===$serviceId){$selectedServiceRow=$serviceRow;$selectedServiceDuration=max(5,(int)$serviceRow['duration_minutes']);break;}$bookingBuffer=online_booking_buffer_minutes($pdo,(int)$clinic['id']);if($selectedServiceDuration>0)$effectiveInterval=online_booking_interval_minutes($pdo,(int)$clinic['id'],$selectedServiceDuration);$professionals=($serviceId&&$locationId)?online_booking_eligible_professionals($pdo,(int)$clinic['id'],$serviceId,$locationId,0):[];if(!$serviceId||!$locationId){$a=$pdo->prepare('SELECT p.id,p.user_id,p.name,p.title,p.specialty,p.bio FROM professionals p WHERE p.clinic_id=? AND p.active=1 ORDER BY p.name');$a->execute([$clinic['id']]);$professionals=$a->fetchAll();}foreach($professionals as $professionalRow)if((int)$professionalRow['id']===$professionalFilter){$selectedProfessionalRow=$professionalRow;break;}$a=$pdo->prepare('SELECT * FROM locations WHERE clinic_id=? AND active=1 ORDER BY name');$a->execute([$clinic['id']]);$locations=$a->fetchAll();if($serviceId&&$locationId&&!$success)$slots=online_booking_available_slots($pdo,(int)$clinic['id'],$serviceId,$locationId,$professionalFilter,$date);}
    $clinicPhone=trim((string)($clinic['phone']??''));$clinicEmail=trim((string)($clinic['email']??''));$clinicAddress=trim((string)($clinic['address']??''));$phoneHref=preg_replace('/[^0-9+]/','',$clinicPhone);$windowDays=$clinic?online_booking_window_days($pdo,(int)$clinic['id']):60;$minNotice=$clinic?online_booking_min_notice_minutes($pdo,(int)$clinic['id']):60;$bookFrom=date('F j, Y');$bookUntil=date('F j, Y',strtotime('+'.$windowDays.' days'));
    ?><!doctype html><html lang="<?=e(current_language())?>" dir="<?=e(language_dir())?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="theme-color" content="#0f1530"><title><?=e($clinic['name']??'Book an appointment')?> · Clinivexa</title><link rel="stylesheet" href="assets/style.css?v=20260901-public-large-type"><link rel="stylesheet" href="assets/brand.css"><link rel="stylesheet" href="assets/premium.css?v=20260902-public-premium-63"><link rel="icon" type="image/png" href="assets/brand/clinivexa-logo-icon.png"><link rel="stylesheet" href="assets/professional.css?v=20261105-staff-schedule-fix"><script defer src="assets/professional.js?v=20261105-sidebar-scroll-restore"></script><link rel="stylesheet" href="assets/experience.css?v=20261201-mfa-account-clean"><noscript><style>@media(max-width:960px){body.app-body .sidebar{position:relative;width:100%;height:auto;transform:none!important}body.app-body .sidebar nav{max-height:45vh}body.app-body .mobile-menu,body.app-body .workspace-search,body.app-body .topbar-search,body.app-body .sidebar-close{display:none!important}}@media(max-width:1280px){body.marketing-body .marketing-nav{flex-wrap:wrap}body.marketing-body .marketing-links{display:flex;position:static;flex:0 0 100%;order:5;max-height:none;box-shadow:none}body.marketing-body .marketing-menu-btn{display:none}}</style></noscript><script defer src="assets/experience.js?v=20260910-80"></script></head><body class="public-booking-body"><main class="public-booking-shell online-booking-public-shell"><?php if($invalid):?><section class="public-booking-card"><div class="public-brand"><img class="brand-logo-icon public-brand-icon" src="assets/brand/clinivexa-logo-icon.png" alt="Clinivexa"><div><strong>Clinivexa</strong><small>Online booking</small></div></div><div class="booking-result"><span>!</span><h1>Online booking is unavailable</h1><p>Please contact the clinic directly to schedule your appointment.</p></div></section><?php elseif($success):?><section class="public-booking-card"><div class="public-brand"><img class="brand-logo-icon public-brand-icon" src="assets/brand/clinivexa-logo-icon.png" alt="Clinivexa"><div><strong><?=e($clinic['name'])?></strong><small>Online booking</small></div></div><div class="booking-result success"><span>✓</span><h1>Appointment request received</h1><p>Your request for <b><?=e($booked['service'])?></b> with <b><?=e($booked['professional'])?></b> on <b><?=e(format_date_local($booked['start'],true))?></b> was sent to the clinic. The clinic will confirm it with you.</p><?php if(!empty($booked['manage_url'])||!empty($booked['calendar_url'])):?><div class="booking-success-primary-actions"><?php if(!empty($booked['manage_url'])):?><a class="btn primary" href="<?=e($booked['manage_url'])?>">Manage appointment</a><?php endif;?><?php if(!empty($booked['calendar_url'])):?><a class="btn" href="<?=e($booked['calendar_url'])?>">Add to calendar</a><?php endif;?><?php if(!empty($booked['portal_url'])):?><a class="btn" href="<?=e($booked['portal_url'])?>">My patient portal</a><?php endif;?></div><?php endif;?><?php if($clinicPhone!==''||$clinicEmail!==''):?><div class="booking-success-contact"><?php if($clinicPhone!==''):?><a href="tel:<?=e($phoneHref)?>">Call <?=e($clinicPhone)?></a><?php endif;?><?php if($clinicEmail!==''):?><a href="mailto:<?=e($clinicEmail)?>">Email clinic</a><?php endif;?></div><?php endif;?></div></section><?php else:?><section class="public-booking-card online-booking-public-card"><div class="public-brand public-brand-booking"><div class="public-brand-main"><img class="brand-logo-icon public-brand-icon" src="assets/brand/clinivexa-logo-icon.png" alt="Clinivexa"><div><strong><?=e($clinic['name'])?></strong><small>Online booking</small></div></div><?php render_language_picker('public-language-picker'); ?></div>
    <section class="booking-clinic-hero"><div class="booking-clinic-hero-main"><span class="eyebrow">BOOK DIRECTLY WITH THE CLINIC</span><h1><?=e($clinic['name'])?></h1><p><?=e(trim((string)($clinic['booking_message']??''))!==''?$clinic['booking_message']:($clinic['description']?:'Choose your service and preferred location, then select a real available appointment time.'))?></p><div class="booking-clinic-actions"><?php if($clinicPhone!==''):?><a href="tel:<?=e($phoneHref)?>"><?=icon_svg('phone')?> <span><small>Call the clinic</small><strong><?=e($clinicPhone)?></strong></span></a><?php endif;?><?php if($clinicEmail!==''):?><a href="mailto:<?=e($clinicEmail)?>"><?=icon_svg('mail')?> <span><small>Email</small><strong><?=e($clinicEmail)?></strong></span></a><?php endif;?></div></div><div class="booking-clinic-hero-meta"><div><small>Booking dates</small><strong><?=e($bookFrom)?> – <?=e($bookUntil)?></strong></div><div><small>Clinic timezone</small><strong><?=e((string)$clinic['timezone'])?></strong></div><div><small>Locations</small><strong><?=count($locations)?></strong></div><div><small>Professionals</small><strong><?=count($professionals)?></strong></div></div></section>
    <section class="booking-clinic-profile"><div class="booking-profile-heading"><span class="eyebrow">CLINIC INFORMATION</span><h2>Contact & locations</h2></div><div class="booking-clinic-contact-grid"><?php if($clinicAddress!==''):?><div><?=icon_svg('location')?><span><small>Main address</small><strong><?=e($clinicAddress)?></strong></span></div><?php endif;?><?php if($clinicPhone!==''):?><div><?=icon_svg('phone')?><span><small>Phone</small><strong><?=e($clinicPhone)?></strong></span></div><?php endif;?><?php if($clinicEmail!==''):?><div><?=icon_svg('mail')?><span><small>Email</small><strong><?=e($clinicEmail)?></strong></span></div><?php endif;?><?php if(!empty($clinic['website'])):?><div><?=icon_svg('globe')?><span><small>Website</small><strong><a target="_blank" rel="noopener" href="<?=e($clinic['website'])?>">Visit clinic website</a></strong></span></div><?php endif;?><?php if(!empty($clinic['whatsapp'])):$wa=preg_replace('/\D/','',(string)$clinic['whatsapp']);?><div><?=icon_svg('phone')?><span><small>WhatsApp</small><strong><a target="_blank" rel="noopener" href="https://wa.me/<?=e($wa)?>">Message clinic</a></strong></span></div><?php endif;?><div><?=icon_svg('calendar')?><span><small>Online booking</small><strong>Available up to <?=e((string)$windowDays)?> days ahead</strong></span></div></div>
    <?php if($locations):?><div class="booking-public-location-grid"><?php foreach($locations as $loc):$locAddress=online_booking_location_address($loc);$locPhone=trim((string)($loc['phone']??''));$locEmail=trim((string)($loc['email']??''));?><article class="booking-public-location"><div class="booking-public-location-title"><span><?=icon_svg('location')?></span><div><h3><?=e($loc['name'])?></h3><?php if($locAddress!==''):?><p><?=e($locAddress)?></p><?php endif;?></div></div><div class="booking-public-location-contact"><?php if($locPhone!==''):?><span><b>Phone</b><?=e($locPhone)?></span><?php endif;?><?php if($locEmail!==''):?><span><b>Email</b><?=e($locEmail)?></span><?php endif;?></div><div class="booking-public-hours"><strong>Available hours</strong><?=online_booking_hours_html($pdo,$clinic,$loc,true)?></div></article><?php endforeach;?></div><?php endif;?></section>
    <div class="public-booking-intro booking-form-intro"><span class="eyebrow">CHOOSE YOUR APPOINTMENT</span><h2>Find an available time</h2><p>Select the service, location, professional and date. Only open times are shown.</p></div><?php if($error):?><div class="alert error online-booking-error"><?=e($error)?></div><?php endif;?>
    <form method="get" class="online-booking-selector"><input type="hidden" name="page" value="book_clinic"><input type="hidden" name="clinic" value="<?=e($slug)?>"><input type="hidden" name="lang" value="<?=e(current_language())?>"><div class="form-grid"><label>Service<select name="service_id" required><option value="">Choose a service</option><?php foreach($services as $x):?><option value="<?=(int)$x['id']?>" <?=$serviceId===(int)$x['id']?'selected':''?>><?=e($x['name'])?> · <?=(int)$x['duration_minutes']?> min</option><?php endforeach;?></select></label><label>Location<select name="location_id" required><option value="">Choose a location</option><?php foreach($locations as $x):?><option value="<?=(int)$x['id']?>" <?=$locationId===(int)$x['id']?'selected':''?>><?=e($x['name'])?></option><?php endforeach;?></select></label><label>Professional<select name="professional_id"><option value="0" <?=$professionalFilter===0?'selected':''?>>Any available</option><?php foreach($professionals as $x):?><option value="<?=(int)$x['id']?>" <?=$professionalFilter===(int)$x['id']?'selected':''?>><?=e($x['name'])?><?=!empty($x['title'])?' · '.e($x['title']):''?></option><?php endforeach;?></select></label><label>Date<input type="date" name="date" min="<?=date('Y-m-d')?>" max="<?=date('Y-m-d',strtotime('+'.$windowDays.' days'))?>" value="<?=e($date)?>" required></label></div><button class="btn primary full" type="submit">Show available times</button></form>
    <?php if($selectedServiceRow||$selectedProfessionalRow):?><div class="booking-selection-details"><?php if($selectedServiceRow):?><article><span class="booking-selection-icon"><?=icon_svg('services')?></span><div><small>Selected service</small><h3><?=e($selectedServiceRow['name'])?></h3><p><?=e($selectedServiceRow['description']?:'The clinic will provide details about this service during your visit.')?></p><div class="booking-selection-meta"><span><?=(int)$selectedServiceRow['duration_minutes']?> min</span><?php if((float)$selectedServiceRow['price']>0):?><span><?=money((float)$selectedServiceRow['price'],(string)($clinic['currency']??'USD'))?></span><?php endif;?><?php if(!empty($selectedServiceRow['category'])):?><span><?=e($selectedServiceRow['category'])?></span><?php endif;?></div></div></article><?php endif;?><?php if($selectedProfessionalRow):?><article><span class="booking-selection-icon"><?=icon_svg('professional')?></span><div><small>Selected professional</small><h3><?=e($selectedProfessionalRow['name'])?></h3><?php if(!empty($selectedProfessionalRow['title'])||!empty($selectedProfessionalRow['specialty'])):?><strong><?=e(trim(($selectedProfessionalRow['title']??'').(!empty($selectedProfessionalRow['title'])&&!empty($selectedProfessionalRow['specialty'])?' · ':'').($selectedProfessionalRow['specialty']??'')))?></strong><?php endif;?><p><?=e($selectedProfessionalRow['bio']?:'This professional is available for the selected service and location.')?></p></div></article><?php endif;?></div><?php endif;?>
    <?php if($serviceId&&$locationId):?><div class="online-slot-section"><div class="online-slot-heading"><div><span class="eyebrow">AVAILABLE TIMES</span><h2><?=e(date('l, F j',strtotime($date)))?></h2></div><small><span>Times shown in</span> <?=e((string)$clinic['timezone'])?><?php if($effectiveInterval>0):?> · <span>Start interval</span>: <?=$effectiveInterval?> min<?php endif;?><?php if($bookingBuffer>0):?> · <span>Buffer</span>: <?=$bookingBuffer?> min<?php endif;?></small></div><?php if(!$slots):?><div class="online-no-slots"><span><?=icon_svg('calendar')?></span><strong>No available times on this date</strong><p>Try another date, choose a different professional, or join the smart waitlist.</p><a class="btn primary" href="<?=e(app_base_url().'/index.php?page=waitlist_join&clinic='.rawurlencode($slug).'&lang='.rawurlencode(current_language()).'&service_id='.$serviceId.'&location_id='.$locationId.'&professional_id='.$professionalFilter.'&date='.rawurlencode($date))?>">Join smart waitlist</a></div><?php else:?><form method="post" action="<?=e(online_booking_public_url($clinic).'&service_id='.$serviceId.'&location_id='.$locationId.'&professional_id='.$professionalFilter.'&date='.rawurlencode($date))?>" class="public-booking-form online-booking-request"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="text" name="website" class="hp-field" tabindex="-1" autocomplete="off"><input type="hidden" name="service_id" value="<?=$serviceId?>"><input type="hidden" name="location_id" value="<?=$locationId?>"><input type="hidden" name="professional_id" value="<?=$professionalFilter?>"><input type="hidden" name="date" value="<?=e($date)?>"><div class="online-slot-grid"><?php foreach($slots as $i=>$slot):?><label class="online-slot"><input type="radio" name="slot" value="<?=(int)$slot['professional_id']?>|<?=e($slot['start'])?>" <?=$i===0?'checked':''?> required><span><b><?=e($slot['label'])?></b><?php if($professionalFilter===0):?><small><?=e($slot['professional_name'])?></small><?php endif;?></span></label><?php endforeach;?></div><div class="online-patient-heading"><span class="eyebrow">YOUR DETAILS</span><h2>Tell the clinic who is booking</h2></div><div class="form-grid"><label>First name<input name="first_name" required value="<?=e($_POST['first_name']??'')?>"></label><label>Last name<input name="last_name" required value="<?=e($_POST['last_name']??'')?>"></label><label>Email<input type="email" name="email" value="<?=e($_POST['email']??'')?>"></label><label>Phone<input name="phone" value="<?=e($_POST['phone']??'')?>"></label><label>ID document type<select name="identity_document_type" required><option value="">Select ID document</option><?php foreach(patient_identity_document_options(valid_country_code((string)($clinic['country_code']??'OTHER'))) as $idCode=>$idLabel):?><option value="<?=e($idCode)?>" <?=((string)($_POST['identity_document_type']??'')===(string)$idCode)?'selected':''?>><?=e($idLabel)?></option><?php endforeach;?></select></label><label>ID number<input name="identity_document_number" required value="<?=e($_POST['identity_document_number']??'')?>"></label><label>Date of birth<input type="date" name="date_of_birth" value="<?=e($_POST['date_of_birth']??'')?>"></label><label class="wide">Notes for the clinic<textarea name="notes" placeholder="Anything the clinic should know?"><?=e($_POST['notes']??'')?></textarea></label></div><label class="privacy-check"><input type="checkbox" name="consent" value="1" required><span>I consent to providing this information to <?=e($clinic['name'])?> for appointment scheduling.<?php if(!empty($clinic['privacy_policy_url'])):?><br><a target="_blank" rel="noopener" href="<?=e($clinic['privacy_policy_url'])?>">Privacy policy</a><?php endif;?><?php if(!empty($clinic['terms_url'])):?> · <a target="_blank" rel="noopener" href="<?=e($clinic['terms_url'])?>">Terms</a><?php endif;?></span></label><button class="btn primary full" type="submit">Request appointment</button></form><?php endif;?></div><?php endif;?><p class="public-security">Your information is sent securely to <?=e($clinic['name'])?>.</p></section><?php endif;?></main></body></html><?php
}


function booking_public_url(string $token): string {
    return app_base_url().'/index.php?page=book&token='.rawurlencode($token).'&lang='.rawurlencode(current_language());
}
function page_booking_links(PDO $pdo): void {
    $q=$pdo->prepare("SELECT bl.*,s.name service_name,pr.name professional_name,l.name location_name,u.name creator_name FROM booking_links bl LEFT JOIN services s ON s.id=bl.service_id AND s.clinic_id=bl.clinic_id LEFT JOIN professionals pr ON pr.id=bl.professional_id AND pr.clinic_id=bl.clinic_id LEFT JOIN locations l ON l.id=bl.location_id AND l.clinic_id=bl.clinic_id LEFT JOIN users u ON u.id=bl.created_by AND u.clinic_id=bl.clinic_id WHERE bl.clinic_id=? ORDER BY bl.id DESC");$q->execute([clinic_id()]);$rows=$q->fetchAll();
    echo '<div class="page-title"><div><span class="eyebrow">PUBLIC SCHEDULING</span><h1>Booking Links</h1><p>Create secure links that reception can send by WhatsApp, SMS or email.</p></div><a class="btn primary" href="'.url('booking_link_form').'">+ Create booking link</a></div>';
    echo '<div class="booking-link-grid">';
    if(!$rows)echo '<div class="card empty-state"><span>'.icon_svg('link').'</span><strong>No booking links yet</strong><p>Create your first secure patient booking link.</p></div>';
    foreach($rows as $r){$public=booking_public_url($r['token']);$expired=$r['expires_at']&&strtotime($r['expires_at'])<time();$available=(int)$r['max_bookings']===0||(int)$r['bookings_count']<(int)$r['max_bookings'];$live=(int)$r['active']===1&&!$expired&&$available;
        echo '<article class="card booking-link-card"><div class="booking-link-head"><div><span class="badge '.($live?'badge-confirmed':'badge-cancelled').'">'.($live?'Live':'Inactive').'</span><h2>'.e($r['title']).'</h2><p>'.e($r['message']?:'Public appointment invitation').'</p></div><strong class="booking-count">'.(int)$r['bookings_count'].'<small>bookings</small></strong></div>';
        echo '<div class="booking-meta"><span><b>Service</b>'.e($r['service_name']?:'Patient chooses').'</span><span><b>Professional</b>'.e($r['professional_name']?:'Any available').'</span><span><b>Location</b>'.e($r['location_name']?:'Patient chooses').'</span><span><b>Expires</b>'.e($r['expires_at']?format_date_local($r['expires_at'],true):'Never').'</span></div>';
        echo '<div class="share-row"><input readonly value="'.e($public).'" id="booking-url-'.$r['id'].'"><button type="button" class="btn" data-copy-target="booking-url-'.$r['id'].'">Copy link</button><a class="btn" target="_blank" href="https://wa.me/?text='.rawurlencode('Book your appointment: '.$public).'">WhatsApp</a><a class="btn" target="_blank" href="'.$public.'">Preview</a></div>';
        echo '<div class="booking-actions"><a class="btn small" href="'.url('booking_link_form',['id'=>$r['id']]).'">Edit</a><form method="post"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="toggle_booking_link"><input type="hidden" name="id" value="'.$r['id'].'"><button class="btn small">'.((int)$r['active']?'Disable':'Enable').'</button></form><form method="post" onsubmit="return confirm(\'Delete or archive this booking link?\')"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="delete_booking_link"><input type="hidden" name="id" value="'.$r['id'].'"><button class="btn danger small">Delete</button></form></div></article>';
    }echo '</div>';
}
function page_booking_link_form(PDO $pdo): void {
    $id=(int)($_GET['id']??0);$r=['id'=>0,'token'=>'','title'=>'','service_id'=>'','professional_id'=>'','location_id'=>'','message'=>'','expires_at'=>'','max_bookings'=>0,'active'=>1,'allow_patient_choice'=>1];
    if($id){$q=$pdo->prepare('SELECT * FROM booking_links WHERE id=? AND clinic_id=?');$q->execute([$id,clinic_id()]);$r=$q->fetch()?:$r;if($r['expires_at'])$r['expires_at']=date('Y-m-d\\TH:i',strtotime($r['expires_at']));}
    $services=$pdo->query('SELECT id,name,duration_minutes FROM services WHERE clinic_id='.clinic_id().' AND active=1 ORDER BY name')->fetchAll();$pros=$pdo->query('SELECT id,name FROM professionals WHERE clinic_id='.clinic_id().' AND active=1 ORDER BY name')->fetchAll();$locations=$pdo->query('SELECT id,name FROM locations WHERE clinic_id='.clinic_id().' AND active=1 ORDER BY name')->fetchAll();
    echo '<div class="page-title"><div><span class="eyebrow">BOOKING LINK</span><h1>'.($id?'Edit booking link':'Create booking link').'</h1><p>Configure what the patient can book and when this invitation expires.</p></div><a class="btn" href="'.url('booking_links').'">Back</a></div><form class="card form-card" method="post"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="save_booking_link"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="token" value="'.e($r['token']).'"><div class="form-grid">';
    field('Internal link title','title',$r['title'],'text',true);select_rows('Service','service_id',$r['service_id'],$services,false,true);select_rows('Professional','professional_id',$r['professional_id'],$pros);select_rows('Location','location_id',$r['location_id'],$locations);field('Expiration date and time','expires_at',$r['expires_at'],'datetime-local');field('Maximum bookings (0 = unlimited)','max_bookings',(string)$r['max_bookings'],'number');textarea_field('Message shown to patient','message',$r['message'],'wide');
    echo '<label class="check-row"><input type="checkbox" name="allow_patient_choice" '.((int)$r['allow_patient_choice']?'checked':'').'><span><strong>Allow patient choices</strong><small>Patient can choose any field not preselected above.</small></span></label><label class="check-row"><input type="checkbox" name="active" '.((int)$r['active']?'checked':'').'><span><strong>Active</strong><small>The public link can accept bookings immediately.</small></span></label></div><div class="form-actions"><a class="btn" href="'.url('booking_links').'">Cancel</a><button class="btn primary">Save booking link</button></div></form>';
}
function online_booking_requested_slot_available(PDO $pdo,int $clinicId,int $serviceId,int $locationId,int $professionalId,string $startRaw): bool {
    $requested=DateTime::createFromFormat('!Y-m-d\\TH:i',$startRaw);
    if(!$requested||$requested->format('Y-m-d\\TH:i')!==$startRaw)return false;
    $expected=$requested->format('Y-m-d H:i:s');
    foreach(online_booking_available_slots($pdo,$clinicId,$serviceId,$locationId,$professionalId,$requested->format('Y-m-d')) as $slot){
        if((int)$slot['professional_id']===$professionalId&&(string)$slot['start']===$expected)return true;
    }
    return false;
}

function page_public_booking(PDO $pdo,string $token): void {
    header('Cache-Control: private, no-store, max-age=0');
    header('Pragma: no-cache');
    header('Referrer-Policy: no-referrer');
    $q=$pdo->prepare("SELECT bl.*,c.name clinic_name,c.timezone clinic_timezone,c.country_code,c.privacy_policy_url,c.terms_url,s.name fixed_service,pr.name fixed_professional,l.name fixed_location FROM booking_links bl JOIN clinics c ON c.id=bl.clinic_id AND c.status='active' AND c.subscription_status IN ('trial','active','past_due') LEFT JOIN services s ON s.id=bl.service_id AND s.clinic_id=bl.clinic_id LEFT JOIN professionals pr ON pr.id=bl.professional_id AND pr.clinic_id=bl.clinic_id LEFT JOIN locations l ON l.id=bl.location_id AND l.clinic_id=bl.clinic_id WHERE bl.token=? LIMIT 1");$q->execute([$token]);$link=$q->fetch();
    if($link && !empty($link['clinic_timezone'])) date_default_timezone_set(valid_timezone((string)$link['clinic_timezone']));
    $invalid=!$link||(int)$link['active']!==1||($link['expires_at']&&strtotime($link['expires_at'])<time())||((int)$link['max_bookings']>0&&(int)$link['bookings_count']>=(int)$link['max_bookings']);
    $error='';$success=false;$manageUrl='';$calendarUrl='';
    if($_SERVER['REQUEST_METHOD']==='POST'&&!$invalid){verify_csrf();if(!empty($_POST['website'])){$error='Unable to process this request.';}else{
        $serviceId=(int)($link['service_id']?:($_POST['service_id']??0));$professionalId=(int)($link['professional_id']?:($_POST['professional_id']??0));$locationId=(int)($link['location_id']?:($_POST['location_id']??0));$startRaw=trim($_POST['starts_at']??'');
        $first=trim($_POST['first_name']??'');$last=trim($_POST['last_name']??'');$email=trim($_POST['email']??'');$phone=trim($_POST['phone']??'');$identityCountry=valid_country_code((string)($link['country_code']??'OTHER'));$identityType=trim((string)($_POST['identity_document_type']??''));$identityNumber=trim((string)($_POST['identity_document_number']??''));$identityOptions=patient_identity_document_options($identityCountry);
        if(!$serviceId||!$professionalId||!$locationId||!$startRaw||$first===''||$last===''||($email===''&&$phone==='')||$identityType===''||!isset($identityOptions[$identityType])||$identityNumber===''||empty($_POST['consent']))$error='Please complete all required fields, including your ID document and consent.';
        elseif(!($requestedStart=DateTime::createFromFormat('!Y-m-d\\TH:i',$startRaw))||$requestedStart->format('Y-m-d\\TH:i')!==$startRaw||$requestedStart->getTimestamp()<time()+300)$error='Please choose a valid future appointment time.';
        else{$svc=$pdo->prepare('SELECT duration_minutes FROM services WHERE id=? AND clinic_id=? AND active=1');$svc->execute([$serviceId,$link['clinic_id']]);$duration=(int)$svc->fetchColumn();
        $proCheck=$pdo->prepare('SELECT COUNT(*) FROM professionals WHERE id=? AND clinic_id=? AND active=1');$proCheck->execute([$professionalId,$link['clinic_id']]);
        $locCheck=$pdo->prepare('SELECT COUNT(*) FROM locations WHERE id=? AND clinic_id=? AND active=1');$locCheck->execute([$locationId,$link['clinic_id']]);
        if(!$duration || !(int)$proCheck->fetchColumn() || !(int)$locCheck->fetchColumn() || !online_booking_professional_eligible($pdo,(int)$link['clinic_id'],$professionalId,$serviceId,$locationId)||!online_booking_requested_slot_available($pdo,(int)$link['clinic_id'],$serviceId,$locationId,$professionalId,$startRaw))$error='The selected service, professional, location, or appointment time is unavailable.';else{$start=date('Y-m-d H:i:s',strtotime($startRaw));$end=date('Y-m-d H:i:s',strtotime($start.' +'.$duration.' minutes'));$lockDate=date('Y-m-d',strtotime($start));$lockHeld=acquire_booking_lock($pdo,(int)$link['clinic_id'],$professionalId,$lockDate,5);if(!$lockHeld)$error='That time is being booked by someone else. Please choose another time.';else{
            $pdo->beginTransaction();try{$linkLock=$pdo->prepare('SELECT active,expires_at,max_bookings,bookings_count FROM booking_links WHERE id=? AND clinic_id=? FOR UPDATE');$linkLock->execute([$link['id'],$link['clinic_id']]);$lockedLink=$linkLock->fetch();if(!$lockedLink||(int)$lockedLink['active']!==1||(!empty($lockedLink['expires_at'])&&strtotime((string)$lockedLink['expires_at'])<time())||((int)$lockedLink['max_bookings']>0&&(int)$lockedLink['bookings_count']>=(int)$lockedLink['max_bookings']))throw new RuntimeException('link_unavailable');$conf=$pdo->prepare("SELECT COUNT(*) FROM appointments WHERE clinic_id=? AND professional_id=? AND status NOT IN ('cancelled','no_show') AND starts_at<? AND ends_at>?");$conf->execute([$link['clinic_id'],$professionalId,$end,$start]);if((int)$conf->fetchColumn()>0)throw new RuntimeException('slot_conflict');
                $patientId=0;
                // Reuse a patient only when both the contact information and submitted name match.
                // This prevents a shared/reused phone or email from assigning every booking to the wrong patient.
                if($email!==''||$phone!==''){
                    $find=$pdo->prepare('SELECT id,first_name,last_name FROM patients WHERE clinic_id=? AND ((email<>\'\' AND LOWER(email)=LOWER(?)) OR (phone<>\'\' AND phone=?)) ORDER BY id DESC');
                    $find->execute([$link['clinic_id'],$email,$phone]);
                    $submittedFirst=mb_strtolower(trim($first),'UTF-8');
                    $submittedLast=mb_strtolower(trim($last),'UTF-8');
                    foreach($find->fetchAll() as $candidate){
                        $candidateFirst=mb_strtolower(trim((string)$candidate['first_name']),'UTF-8');
                        $candidateLast=mb_strtolower(trim((string)$candidate['last_name']),'UTF-8');
                        if($candidateFirst===$submittedFirst&&$candidateLast===$submittedLast){
                            $patientId=(int)$candidate['id'];
                            break;
                        }
                    }
                }
                if(!$patientId){
                    $pdo->prepare('INSERT INTO patients(clinic_id,first_name,last_name,email,phone,preferred_language,identity_document_country,identity_document_type,identity_document_number,date_of_birth,gender,allergies,medical_alerts,notes,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$link['clinic_id'],$first,$last,$email,$phone,valid_locale(current_language()),$identityCountry,$identityType,$identityNumber,$_POST['date_of_birth']?:null,'','','','Created through public booking link.',date('Y-m-d H:i:s'),date('Y-m-d H:i:s')]);
                    $patientId=(int)$pdo->lastInsertId();
                }
            $notes='Public booking request'.(trim($_POST['notes']??'')!==''?': '.trim($_POST['notes']):'');$pdo->prepare('INSERT INTO appointments(clinic_id,patient_id,professional_id,service_id,location_id,room_id,starts_at,ends_at,status,room,notes,created_by,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$link['clinic_id'],$patientId,$professionalId,$serviceId,$locationId,null,$start,$end,'pending','',$notes,$link['created_by'],date('Y-m-d H:i:s'),date('Y-m-d H:i:s')]);$appointmentId=(int)$pdo->lastInsertId();$capacityUpdate=$pdo->prepare('UPDATE booking_links SET bookings_count=bookings_count+1,updated_at=? WHERE id=? AND clinic_id=? AND active=1 AND (max_bookings=0 OR bookings_count<max_bookings)');$capacityUpdate->execute([date('Y-m-d H:i:s'),$link['id'],$link['clinic_id']]);if($capacityUpdate->rowCount()!==1)throw new RuntimeException('link_unavailable');$pdo->prepare('INSERT INTO booking_requests(booking_link_id,clinic_id,appointment_id,patient_name,email,phone,created_at) VALUES(?,?,?,?,?,?,?)')->execute([$link['id'],$link['clinic_id'],$appointmentId,$first.' '.$last,$email,$phone,date('Y-m-d H:i:s')]);$pdo->prepare('INSERT INTO notifications(clinic_id,user_id,type,title,message,created_at) VALUES(?,?,?,?,?,?)')->execute([$link['clinic_id'],null,'success','New public booking',$first.' '.$last.' requested an appointment for '.date('M j, Y g:i A',strtotime($start)).'.',date('Y-m-d H:i:s')]);$pdo->commit();$manageUrl=appointment_manage_url($pdo,$appointmentId,current_language());$calendarUrl=appointment_calendar_url($pdo,$appointmentId,current_language());$portalUrl=patient_portal_url($pdo,$patientId,current_language());create_auto_form_requests_for_appointment($pdo,$appointmentId);queue_patient_appointment_email($pdo,$appointmentId,'requested');$success=true;}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$error=$e->getMessage()==='slot_conflict'?'That time was just booked. Please choose another time.':($e->getMessage()==='link_unavailable'?'This booking link has reached its limit or is no longer active. Please contact the clinic.':'We could not save your appointment. Please contact the clinic.');}finally{release_booking_lock($pdo,(int)$link['clinic_id'],$professionalId,$lockDate);}}
        }}
    }}
    ?><!doctype html><html lang="<?=e(current_language())?>" dir="<?=e(language_dir())?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Book an appointment</title><link rel="stylesheet" href="assets/style.css?v=20260901-public-large-type"><link rel="stylesheet" href="assets/brand.css"><link rel="stylesheet" href="assets/premium.css?v=20260902-public-premium-63"><link rel="icon" type="image/png" href="assets/brand/clinivexa-logo-icon.png"><link rel="stylesheet" href="assets/professional.css?v=20261105-staff-schedule-fix"><script defer src="assets/professional.js?v=20261105-sidebar-scroll-restore"></script><link rel="stylesheet" href="assets/experience.css?v=20261201-mfa-account-clean"><noscript><style>@media(max-width:960px){body.app-body .sidebar{position:relative;width:100%;height:auto;transform:none!important}body.app-body .sidebar nav{max-height:45vh}body.app-body .mobile-menu,body.app-body .workspace-search,body.app-body .topbar-search,body.app-body .sidebar-close{display:none!important}}@media(max-width:1280px){body.marketing-body .marketing-nav{flex-wrap:wrap}body.marketing-body .marketing-links{display:flex;position:static;flex:0 0 100%;order:5;max-height:none;box-shadow:none}body.marketing-body .marketing-menu-btn{display:none}}</style></noscript><script defer src="assets/experience.js?v=20260910-80"></script></head><body class="public-booking-body"><main class="public-booking-shell"><?php if($invalid):?><section class="public-booking-card"><div class="public-brand"><img class="brand-logo-icon public-brand-icon" src="assets/brand/clinivexa-logo-icon.png" alt="Clinivexa"><div><strong>Clinivexa</strong><small>Secure appointment booking</small></div></div><div class="booking-result"><span>!</span><h1>This booking link is unavailable</h1><p>It may be expired, disabled, or fully booked. Please contact the clinic.</p></div></section><?php elseif($success):?><section class="public-booking-card"><div class="public-brand"><img class="brand-logo-icon public-brand-icon" src="assets/brand/clinivexa-logo-icon.png" alt="Clinivexa"><div><strong><?=e($link['clinic_name'])?></strong><small>Secure appointment booking</small></div></div><div class="booking-result success"><span>✓</span><h1>Appointment request received</h1><p>The clinic will review and confirm your appointment. Keep an eye on your phone or email.</p><?php if($manageUrl!==''||$calendarUrl!==''):?><div class="booking-success-primary-actions"><?php if($manageUrl!==''):?><a class="btn primary" href="<?=e($manageUrl)?>">Manage appointment</a><?php endif;?><?php if($calendarUrl!==''):?><a class="btn" href="<?=e($calendarUrl)?>">Add to calendar</a><?php endif;?><?php if(!empty($portalUrl)):?><a class="btn" href="<?=e($portalUrl)?>">My patient portal</a><?php endif;?></div><?php endif;?></div></section><?php else:$services=$pdo->prepare('SELECT id,name,duration_minutes FROM services WHERE clinic_id=? AND active=1 ORDER BY name');$services->execute([$link['clinic_id']]);$pros=$pdo->prepare('SELECT id,name FROM professionals WHERE clinic_id=? AND active=1 ORDER BY name');$pros->execute([$link['clinic_id']]);$locs=$pdo->prepare('SELECT id,name FROM locations WHERE clinic_id=? AND active=1 ORDER BY name');$locs->execute([$link['clinic_id']]);?><section class="public-booking-card"><div class="public-brand"><img class="brand-logo-icon public-brand-icon" src="assets/brand/clinivexa-logo-icon.png" alt="Clinivexa"><div><strong><?=e($link['clinic_name'])?></strong><small>Secure appointment booking</small></div></div><div class="public-booking-intro"><span class="eyebrow">APPOINTMENT INVITATION</span><h1><?=e($link['title'])?></h1><p><?=e($link['message']?:'Choose a convenient appointment time and enter your contact information.')?></p></div><?php if($error):?><div class="alert error"><?=e($error)?></div><?php endif;?><form method="post" class="public-booking-form"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="text" name="website" class="hp-field" tabindex="-1" autocomplete="off"><div class="form-grid"><label>First name<input name="first_name" required value="<?=e($_POST['first_name']??'')?>"></label><label>Last name<input name="last_name" required value="<?=e($_POST['last_name']??'')?>"></label><label>Email<input type="email" name="email" value="<?=e($_POST['email']??'')?>"></label><label>Phone<input name="phone" value="<?=e($_POST['phone']??'')?>"></label><label>ID document type<select name="identity_document_type" required><option value="">Select ID document</option><?php foreach(patient_identity_document_options(valid_country_code((string)($link['country_code']??'OTHER'))) as $idCode=>$idLabel):?><option value="<?=e($idCode)?>" <?=((string)($_POST['identity_document_type']??'')===(string)$idCode)?'selected':''?>><?=e($idLabel)?></option><?php endforeach;?></select></label><label>ID number<input name="identity_document_number" required value="<?=e($_POST['identity_document_number']??'')?>"></label><label>Date of birth<input type="date" name="date_of_birth" value="<?=e($_POST['date_of_birth']??'')?>"></label><?php if($link['service_id']):?><label>Service<input readonly value="<?=e($link['fixed_service'])?>"><input type="hidden" name="service_id" value="<?=e($link['service_id'])?>"></label><?php else:select_rows('Service','service_id',$_POST['service_id']??'',$services->fetchAll(),true,true);endif;?><?php if($link['professional_id']):?><label>Professional<input readonly value="<?=e($link['fixed_professional'])?>"><input type="hidden" name="professional_id" value="<?=e($link['professional_id'])?>"></label><?php else:select_rows('Professional','professional_id',$_POST['professional_id']??'',$pros->fetchAll(),true);endif;?><?php if($link['location_id']):?><label>Location<input readonly value="<?=e($link['fixed_location'])?>"><input type="hidden" name="location_id" value="<?=e($link['location_id'])?>"></label><?php else:select_rows('Location','location_id',$_POST['location_id']??'',$locs->fetchAll(),true);endif;?><label>Preferred date and time<input type="datetime-local" name="starts_at" min="<?=date('Y-m-d\\TH:i',time()+900)?>" required value="<?=e($_POST['starts_at']??'')?>"></label><label class="wide">Notes for the clinic<textarea name="notes" placeholder="Anything the clinic should know?"><?=e($_POST['notes']??'')?></textarea></label></div><label class="privacy-check"><input type="checkbox" name="consent" value="1" required><span>I consent to providing this information to <?=e($link['clinic_name'])?> for appointment scheduling.<?php if(!empty($link['privacy_policy_url'])):?><br><a target="_blank" rel="noopener" href="<?=e($link['privacy_policy_url'])?>">Privacy policy</a><?php endif;?><?php if(!empty($link['terms_url'])):?> · <a target="_blank" rel="noopener" href="<?=e($link['terms_url'])?>">Terms</a><?php endif;?></span></label><button class="btn primary full">Request appointment</button></form><p class="public-security">Secure · Your information is sent securely to the clinic.</p></section><?php endif;?></main></body></html><?php
}

function contract_public_url(string $token): string {return app_base_url().'/index.php?page=contract_sign&token='.rawurlencode($token).'&lang='.rawurlencode(current_language());}
function page_contracts(PDO $pdo): void {
    $q=$pdo->prepare("SELECT cl.*,u.name creator_name FROM contract_links cl LEFT JOIN users u ON u.id=cl.created_by AND u.clinic_id=cl.clinic_id WHERE cl.clinic_id=? AND cl.patient_id IS NULL ORDER BY cl.title,cl.id DESC");$q->execute([clinic_id()]);$rows=$q->fetchAll();
    echo '<div class="page-title"><div><span class="eyebrow">CONSENT LIBRARY</span><h1>Consent Documents</h1><p>Upload and manage reusable clinic documents here. Assign a document from the patient’s record when you are ready to send it.</p></div><a class="btn primary" href="'.url('contract_form').'">+ Add consent template</a></div><div class="contract-grid">';
    if(!$rows)echo '<div class="card empty-state" style="text-align:center"><strong>No consent templates yet</strong><p>Upload each clinic consent once, then send it from the patient record.</p><a class="btn primary" href="'.url('contract_form').'">Add first template</a></div>';
    foreach($rows as $r){$expired=!empty($r['expires_at'])&&strtotime($r['expires_at'])<time();$ready=(int)$r['active']===1&&!$expired;echo '<article class="card contract-card"><div class="contract-card-top"><div class="contract-icon">PDF</div><div><span class="badge '.($ready?'badge-confirmed':'badge-cancelled').'">'.($ready?'Template ready':'Inactive').'</span><h2>'.e($r['title']).'</h2><p>Reusable clinic document</p></div></div><div class="contract-details"><span><b>Source file</b>'.e($r['original_name']).'</span><span><b>Created by</b>'.e($r['creator_name']??'—').'</span></div><div class="booking-actions"><a class="btn small" href="'.url('contract_view',['id'=>$r['id']]).'">Preview</a><a class="btn small" href="'.url('contract_form',['id'=>$r['id']]).'">Edit template</a><form method="post"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="toggle_contract_link"><input type="hidden" name="id" value="'.(int)$r['id'].'"><button class="btn small">'.((int)$r['active']?'Disable':'Enable').'</button></form></div></article>';}
    echo '</div>';
}
function page_contract_form(PDO $pdo): void {
    $id=(int)($_GET['id']??0);$cid=clinic_id();
    $r=['title'=>'','message'=>'Please review and sign this document electronically.','original_name'=>'','stored_name'=>'','active'=>1,'patient_id'=>null];
    if($id){$q=$pdo->prepare('SELECT * FROM contract_links WHERE id=? AND clinic_id=? AND patient_id IS NULL');$q->execute([$id,$cid]);$r=$q->fetch()?:$r;}
    ?>
    <div class="page-title"><div><span class="eyebrow">CONSENT LIBRARY</span><h1><?=$id?'Edit consent PDF':'Upload consent PDF'?></h1><p>Store a blank clinic PDF here. Choose the patient and create a filled copy from their record.</p></div><a class="btn" href="<?=e(url('contracts'))?>">Back to Consent Documents</a></div>
    <form class="card form-card" method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="action" value="save_contract_link"><input type="hidden" name="id" value="<?=$id?>"><input type="hidden" name="patient_id" value=""><input type="hidden" name="field_map_json" value="[]">
      <div class="form-grid"><?php field('Document name','title',$r['title'],'text',true);?><label class="wide">Blank consent PDF<?=$id?' · Current: '.e($r['original_name']):''?><input type="file" name="pdf_file" accept="application/pdf,.pdf" <?=$id?'':'required'?>><small>Upload the source PDF once. Patient information will be filled when you choose this document in a patient record.</small></label><?php textarea_field('Signing instructions','message',$r['message'],'wide');?></div>
      <label class="check-row"><input type="checkbox" name="active" <?=((int)$r['active']?'checked':'')?>><span><strong>Available for patient records</strong><small>Only active templates can be selected when creating a patient PDF.</small></span></label>
      <div class="form-actions"><a class="btn" href="<?=e(url('contracts'))?>">Cancel</a><button class="btn primary">Save PDF template</button></div>
    </form>
    <?php
}
function page_contract_view(PDO $pdo): void {
    $id=(int)($_GET['id']??0);
    $q=$pdo->prepare("SELECT cl.*,p.first_name,p.last_name,p.email patient_email,p.identity_document_number patient_id_number,u.name creator_name FROM contract_links cl LEFT JOIN patients p ON p.id=cl.patient_id AND p.clinic_id=cl.clinic_id LEFT JOIN users u ON u.id=cl.created_by AND u.clinic_id=cl.clinic_id WHERE cl.id=? AND cl.clinic_id=?");
    $q->execute([$id,clinic_id()]);$r=$q->fetch();
    if(!$r){echo '<div class="card empty">Consent document not found.</div>';return;}
    $sq=$pdo->prepare('SELECT * FROM contract_signatures WHERE contract_link_id=? ORDER BY signed_at DESC');$sq->execute([$id]);$signatures=$sq->fetchAll();
    $latest=$signatures[0]??null;$signedFieldMap=[];$signedMerge=[];
    if($latest){$tmp=json_decode((string)($latest['field_map_json']??'[]'),true);if(is_array($tmp))$signedFieldMap=$tmp;$tmp=json_decode((string)($latest['merge_snapshot_json']??'[]'),true);if(is_array($tmp))$signedMerge=$tmp;}
    echo '<div class="page-title"><div><span class="eyebrow">CONSENT RECORD</span><h1>'.e($r['title']).'</h1><p>'.e($r['original_name']).'</p></div><a class="btn" href="'.url('contracts').'">Back</a></div>';
    echo '<div class="grid-2"><div class="card contract-preview-admin">';
    if($latest&&$signedFieldMap){echo '<div class="consent-evidence-heading"><div><span class="eyebrow">SIGNED LAYOUT</span><h2>Exact signed document view</h2><p>This view uses the field positions and patient values frozen at signing time.</p></div><span class="badge badge-confirmed">Locked evidence</span></div><div id="signed-consent-pages" class="public-consent-pages consent-admin-pages"></div>';}
    else{echo '<iframe src="index.php?page=contract_file&amp;token='.e($r['token']).'" title="Consent PDF"></iframe>';}
    echo '</div><div class="card action-stack"><h2>Signing record</h2><p><strong>Recipient:</strong> '.e($r['recipient_name']?:trim(($r['first_name']??'').' '.($r['last_name']??''))?:'Open recipient').'</p><p><strong>Email:</strong> '.e($r['recipient_email']?:($r['patient_email']??'—')).'</p><p><strong>SHA-256:</strong><small class="hash-text">'.e($r['file_hash']).'</small></p>';
    if(!$signatures)echo '<div class="alert">Awaiting patient signature.</div>';
    foreach($signatures as $sig){echo '<div class="signature-record"><span class="badge badge-confirmed">Signed</span><h3>'.e($sig['signer_name']).'</h3><p>'.e($sig['signer_email']).'</p><small>'.e(format_date_local($sig['signed_at'],true)).' · IP '.e($sig['ip_address']).'</small>';if($sig['signature_image'])echo '<img src="'.e($sig['signature_image']).'" alt="Electronic signature">';echo '<a class="btn small" target="_blank" href="'.url('contract_view',['id'=>$id,'certificate'=>$sig['id']]).'">Print certificate</a></div>';}
    if($signatures&&!empty($r['patient_id'])){
        if(empty($r['doctor_signed_at'])) echo '<form method="post" class="doctor-consent-signature card"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="sign_doctor_consent"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="doctor_signature_image" id="doctor-signature-image"><h3>Doctor countersignature</h3><p>Review the signed patient consent, then add the responsible professional’s signature.</p><canvas data-signature-pad width="900" height="220" aria-label="Doctor signature pad"></canvas><button type="button" class="btn small" data-clear-signature>Clear</button><button class="btn primary small" type="submit">Add doctor signature</button></form>';
        else echo '<div class="alert">Doctor signed by '.e((string)$r['doctor_signed_by']).' · '.e(format_date_local((string)$r['doctor_signed_at'],true)).'</div>';
    }
    echo '</div></div>';
    if($latest&&$signedFieldMap){
        $pdfUrl='index.php?page=contract_file&token='.rawurlencode((string)$r['token']);
        echo '<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script><script>(async()=>{const host=document.getElementById("signed-consent-pages");if(!host||!window.pdfjsLib)return;pdfjsLib.GlobalWorkerOptions.workerSrc="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js";const fields='.json_encode($signedFieldMap,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE).',merge='.json_encode($signedMerge,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE).',signature='.json_encode((string)($latest['signature_image']??''),JSON_UNESCAPED_SLASHES).',doctorSignature='.json_encode((string)($r['doctor_signature_image']??''),JSON_UNESCAPED_SLASHES).';try{const pdf=await pdfjsLib.getDocument({url:'.json_encode($pdfUrl).'}).promise;for(let n=1;n<=pdf.numPages;n++){const pg=await pdf.getPage(n),base=pg.getViewport({scale:1}),scale=Math.min(1.2,760/base.width),vp=pg.getViewport({scale}),wrap=document.createElement("div");wrap.className="public-consent-page";wrap.style.width=vp.width+"px";wrap.style.height=vp.height+"px";const canvas=document.createElement("canvas");canvas.width=vp.width;canvas.height=vp.height;wrap.appendChild(canvas);host.appendChild(wrap);await pg.render({canvasContext:canvas.getContext("2d"),viewport:vp}).promise;fields.forEach(f=>{if(Number(f.page)!==n)return;const o=document.createElement("div");o.className="public-consent-field "+(f.type==="signature"?"signature-field signed-signature-field":"");o.style.left=(Number(f.x)*100)+"%";o.style.top=(Number(f.y)*100)+"%";o.style.width=(Number(f.w)*100)+"%";o.style.height=(Number(f.h)*100)+"%";if(f.type==="signature"&&signature||f.type==="doctor_signature"&&doctorSignature){const img=document.createElement("img");img.src=f.type==="doctor_signature"?doctorSignature:signature;img.alt=f.type==="doctor_signature"?"Doctor signature":"Patient signature";o.appendChild(img)}else{o.textContent=merge[f.type]||""}wrap.appendChild(o)})}}catch(err){host.innerHTML="<div class=\\"alert error\\">The signed PDF preview could not be rendered. The stored signature evidence is still available in the signing record.</div>"}})();</script>';
    }
    if($signatures) echo '<script>document.querySelectorAll("[data-signature-pad]").forEach(c=>{const x=c.getContext("2d");let d=false;c.addEventListener("pointerdown",e=>{d=true;c.setPointerCapture(e.pointerId);x.beginPath();x.moveTo((e.offsetX/c.clientWidth)*c.width,(e.offsetY/c.clientHeight)*c.height)});c.addEventListener("pointermove",e=>{if(!d)return;x.lineWidth=4;x.lineCap="round";x.strokeStyle="#17233f";x.lineTo((e.offsetX/c.clientWidth)*c.width,(e.offsetY/c.clientHeight)*c.height);x.stroke()});["pointerup","pointercancel"].forEach(n=>c.addEventListener(n,()=>d=false));document.querySelectorAll("[data-clear-signature]").forEach(b=>b.addEventListener("click",()=>x.clearRect(0,0,c.width,c.height)));const f=c.closest("form");if(f)f.addEventListener("submit",()=>{const h=document.getElementById("doctor-signature-image");if(h)h.value=c.toDataURL("image/png")})});</script>';
    if(isset($_GET['certificate'])){$sid=(int)$_GET['certificate'];foreach($signatures as $sig)if((int)$sig['id']===$sid)echo '<script>window.addEventListener("load",()=>window.print())</script>';}
}

function serve_patient_portal_contract(PDO $pdo,string $portalToken,int $contractId): void {
    $patient=patient_portal_lookup($pdo,$portalToken);if(!$patient||$contractId<1){http_response_code(404);exit('Document not found.');}
    $q=$pdo->prepare("SELECT cl.stored_name,cl.original_name FROM contract_links cl JOIN contract_signatures cs ON cs.contract_link_id=cl.id WHERE cl.id=? AND cl.patient_id=? AND cl.clinic_id=? LIMIT 1");$q->execute([$contractId,(int)$patient['id'],(int)$patient['clinic_id']]);$r=$q->fetch();if(!$r){http_response_code(404);exit('Document not found.');}
    $file=app_path('uploads/contracts').'/'.basename((string)$r['stored_name']);if(!is_file($file)){http_response_code(404);exit('PDF file is missing.');}
    header('Content-Type: application/pdf');header('Content-Disposition: inline; filename="'.str_replace('"','',basename((string)$r['original_name'])).'"');header('Content-Length: '.filesize($file));header('X-Content-Type-Options: nosniff');header('Cache-Control: private, no-store, max-age=0');header('Pragma: no-cache');readfile($file);
}

function serve_contract_file(PDO $pdo,string $token): void {
    $q=$pdo->prepare('SELECT clinic_id,stored_name,original_name,active,expires_at FROM contract_links WHERE token=? LIMIT 1');$q->execute([$token]);$r=$q->fetch();if(!$r){http_response_code(404);exit('Contract not found.');}
    $staffAllowed=auth_user() && clinic_id()>0 && (int)$r['clinic_id']===clinic_id() && has_permission('contracts.view');
    $publicAllowed=(int)$r['active']===1 && (!$r['expires_at'] || strtotime($r['expires_at'])>=time());
    if(!$staffAllowed&&!$publicAllowed){http_response_code(403);exit('This contract link is no longer available.');}
    $file=app_path('uploads/contracts').'/'.basename((string)$r['stored_name']);if(!is_file($file)){http_response_code(404);exit('PDF file is missing.');}
    header('Content-Type: application/pdf');header('Content-Disposition: inline; filename="'.str_replace('"','',basename((string)$r['original_name'])).'"');header('Content-Length: '.filesize($file));header('X-Content-Type-Options: nosniff');header('Cache-Control: private, no-store, max-age=0');header('Pragma: no-cache');readfile($file);
}
function serve_patient_photo(PDO $pdo,int $id): void {
    $q=$pdo->prepare('SELECT pp.filename,pp.original_name,pp.patient_id FROM patient_photos pp WHERE pp.id=? AND pp.clinic_id=? LIMIT 1');$q->execute([$id,clinic_id()]);$r=$q->fetch();
    if(!$r){http_response_code(404);exit('Clinical photo not found.');}
    $file=app_path('uploads/patients').'/'.(int)$r['patient_id'].'/'.basename((string)$r['filename']);if(!is_file($file)){http_response_code(404);exit('Clinical photo file is missing.');}
    $mime=mime_content_type($file)?:'application/octet-stream';if(!in_array($mime,['image/jpeg','image/png','image/webp'],true)){http_response_code(415);exit('Unsupported image type.');}
    header('Content-Type: '.$mime);header('Content-Disposition: inline; filename="'.str_replace('"','',basename((string)($r['original_name']?:$r['filename']))).'"');header('Content-Length: '.filesize($file));header('Cache-Control: private, no-store, max-age=0');header('X-Content-Type-Options: nosniff');readfile($file);
}
function page_public_contract(PDO $pdo,string $token): void {
    header('Cache-Control: private, no-store, max-age=0');
    header('Pragma: no-cache');
    header('Referrer-Policy: no-referrer');
    $q=$pdo->prepare("SELECT cl.*,c.name clinic_name,c.timezone clinic_timezone,c.privacy_policy_url,c.terms_url,p.first_name patient_first_name,p.last_name patient_last_name,p.email patient_email,p.identity_document_country patient_id_country,p.identity_document_type patient_id_type,p.gender patient_gender,p.date_of_birth patient_dob,p.phone patient_phone,p.identity_document_number patient_id_number,p.address patient_address,p.city patient_city,p.state_region patient_state_region,p.postal_code patient_postal_code,p.country patient_country,(SELECT COUNT(*) FROM contract_signatures cs WHERE cs.contract_link_id=cl.id) signed_count FROM contract_links cl JOIN clinics c ON c.id=cl.clinic_id LEFT JOIN patients p ON p.id=cl.patient_id AND p.clinic_id=cl.clinic_id WHERE cl.token=? LIMIT 1");
    $q->execute([$token]);$r=$q->fetch();if($r&&!empty($r['clinic_timezone']))date_default_timezone_set(valid_timezone((string)$r['clinic_timezone']));
    $invalid=!$r||(int)$r['active']!==1||($r['expires_at']&&strtotime($r['expires_at'])<time());$already=$r&&(int)$r['signed_count']>0;$error='';$success=false;
    $patientFull=$r?trim((string)($r['patient_first_name']??'').' '.(string)($r['patient_last_name']??'')):'';
    $defaultName=$patientFull!==''?$patientFull:trim((string)($r['recipient_name']??''));$defaultEmail=trim((string)($r['patient_email']??''))?:trim((string)($r['recipient_email']??''));
    $fieldMap=[];if($r){$decoded=json_decode((string)($r['field_map_json']??'[]'),true);if(is_array($decoded))$fieldMap=$decoded;}
    $merge=['name'=>$defaultName,'first_name'=>(string)($r['patient_first_name']??''),'last_name'=>(string)($r['patient_last_name']??''),'email'=>$defaultEmail,'id_number'=>(string)($r['patient_id_number']??''),'phone'=>(string)($r['patient_phone']??''),'date_of_birth'=>(string)($r['patient_dob']??''),'gender'=>(string)($r['patient_gender']??''),'id_type'=>(string)($r['patient_id_type']??''),'id_country'=>(string)($r['patient_id_country']??''),'id_document'=>trim((string)($r['patient_id_type']??'').' '.(string)($r['patient_id_number']??'')),'address'=>(string)($r['patient_address']??''),'city'=>(string)($r['patient_city']??''),'state_region'=>(string)($r['patient_state_region']??''),'postal_code'=>(string)($r['patient_postal_code']??''),'country'=>(string)($r['patient_country']??''),'date'=>date('Y-m-d')];
    if($_SERVER['REQUEST_METHOD']==='POST'&&$r&&!$invalid&&!$already){verify_csrf();$name=trim($_POST['signer_name']??'');$email=trim($_POST['signer_email']??'');$sig=trim($_POST['signature_image']??'');$signatureDrawn=(string)($_POST['signature_drawn']??'')==='1';if($name===''||$email===''||!filter_var($email,FILTER_VALIDATE_EMAIL)||!isset($_POST['consent']))$error='Complete your name and email, draw your signature, and accept the electronic-signature consent.';elseif(!$signatureDrawn||!str_starts_with($sig,'data:image/png;base64,')||strlen($sig)<200||strlen($sig)>1400000||base64_decode(substr($sig,22),true)===false)$error='Please draw a valid signature image smaller than 1 MB.';else{
        $signedMerge=$merge;$signedMerge['name']=$name;$signedMerge['email']=$email;$signedMerge['date']=date('Y-m-d');
        if(trim((string)$signedMerge['first_name'])===''&&trim((string)$signedMerge['last_name'])===''){$parts=preg_split('/\s+/',trim($name))?:[];$signedMerge['first_name']=$parts[0]??'';$signedMerge['last_name']=count($parts)>1?implode(' ',array_slice($parts,1)):'';}
        $fieldSnapshot=json_encode($fieldMap,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);$mergeSnapshot=json_encode($signedMerge,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
        try{
            $pdo->beginTransaction();
            $lock=$pdo->prepare('SELECT active,expires_at FROM contract_links WHERE id=? AND clinic_id=? FOR UPDATE');
            $lock->execute([$r['id'],$r['clinic_id']]);
            $locked=$lock->fetch();
            $count=$pdo->prepare('SELECT COUNT(*) FROM contract_signatures WHERE contract_link_id=?');
            $count->execute([$r['id']]);
            $signedCount=(int)$count->fetchColumn();
            if(!$locked||(int)$locked['active']!==1||(!empty($locked['expires_at'])&&strtotime((string)$locked['expires_at'])<time())){
                $pdo->rollBack();$invalid=true;
            }elseif($signedCount>0){
                $pdo->rollBack();$already=true;
            }else{
                $pdo->prepare('INSERT INTO contract_signatures(contract_link_id,clinic_id,patient_id,signer_name,signer_email,signature_image,consent_text,file_hash,field_map_json,merge_snapshot_json,ip_address,user_agent,signed_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$r['id'],$r['clinic_id'],$r['patient_id']?:null,$name,$email,$sig,'I agree that this electronic signature is the legal equivalent of my handwritten signature.',$r['file_hash'],$fieldSnapshot,$mergeSnapshot,substr($_SERVER['REMOTE_ADDR']??'',0,45),substr($_SERVER['HTTP_USER_AGENT']??'',0,500),date('Y-m-d H:i:s')]);
                $pdo->prepare('UPDATE contract_links SET active=0,updated_at=? WHERE id=? AND clinic_id=?')->execute([date('Y-m-d H:i:s'),$r['id'],$r['clinic_id']]);
                $pdo->prepare('INSERT INTO notifications(clinic_id,user_id,type,title,message,created_at) VALUES(?,?,?,?,?,?)')->execute([$r['clinic_id'],null,'contract_signed','Consent document signed',$name.' signed '.$r['title'],date('Y-m-d H:i:s')]);
                $pdo->commit();$success=true;
            }
        }catch(PDOException $e){
            if($pdo->inTransaction())$pdo->rollBack();
            if((int)($e->errorInfo[1]??0)===1062)$already=true;
            else $error='We could not record your signature. Please try again.';
        }catch(Throwable $e){
            if($pdo->inTransaction())$pdo->rollBack();
            $error='We could not record your signature. Please try again.';
        }}}
?><!doctype html><html lang="<?=e(current_language())?>" dir="<?=e(language_dir())?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e($r['title']??'Consent document')?> · Clinivexa</title><link rel="stylesheet" href="assets/style.css?v=20260901-public-large-type"><link rel="stylesheet" href="assets/brand.css"><link rel="stylesheet" href="assets/premium.css?v=20260902-public-premium-63"><link rel="stylesheet" href="assets/professional.css?v=20261105-staff-schedule-fix"><link rel="stylesheet" href="assets/experience.css?v=20261201-mfa-account-clean"><link rel="icon" type="image/png" href="assets/brand/clinivexa-logo-icon.png"></head><body class="public-contract-body"><main class="public-contract-shell"><section class="public-contract-card"><?php if(!$r||$invalid):?><div class="booking-result"><span>!</span><h1>Link unavailable</h1><p>This document link is invalid, disabled, or expired.</p></div><?php elseif($already||$success):?><div class="booking-result success"><span>✓</span><h1>Document signed</h1><p>Your electronic signature was securely recorded. You may now close this page.</p></div><?php else:?><header class="public-brand"><img class="brand-logo-icon public-brand-icon" src="assets/brand/clinivexa-logo-icon.png" alt="Clinivexa"><div><strong><?=e($r['clinic_name'])?></strong><small>Secure consent signing powered by Clinivexa</small></div><?php render_language_picker('contract-language-picker'); ?></header><div class="public-contract-intro"><span class="eyebrow">REVIEW & E-SIGN</span><h1><?=e($r['title'])?></h1><p><?=e($r['message']?:'Please review the complete document below and sign when ready.')?></p></div><?php if($error):?><div class="alert error public-error"><?=e($error)?></div><?php endif;?>
<form method="post" class="public-sign-form" id="public-consent-sign-form"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="signature_image" id="signature_image"><input type="hidden" name="signature_drawn" id="signature_drawn" value="0"><div class="form-grid"><label>Full legal name<input id="signer-name" name="signer_name" value="<?=e($_POST['signer_name']??$defaultName)?>" required></label><label>Email address<input id="signer-email" type="email" name="signer_email" value="<?=e($_POST['signer_email']??$defaultEmail)?>" required></label></div>
<?php if($fieldMap):?><div class="public-consent-document"><div id="public-consent-pages" class="public-consent-pages"></div></div><?php else:?><div class="pdf-viewer"><iframe src="index.php?page=contract_file&amp;token=<?=e($token)?>" title="Consent PDF"></iframe></div><label class="signature-label">Draw your signature<canvas id="fallback-signature-pad" data-signature-pad width="900" height="220"></canvas><span><button class="btn small" type="button" data-clear-signature>Clear signature</button></span></label><?php endif;?>
<label class="privacy-check"><input type="checkbox" name="consent" required><span>I have read the complete PDF and agree that this electronic signature is the legal equivalent of my handwritten signature. The signing time, IP address, document hash, and signature will be recorded.</span></label><?php if(!empty($r['privacy_policy_url'])||!empty($r['terms_url'])):?><p class="public-policy-links"><?php if(!empty($r['privacy_policy_url'])):?><a target="_blank" rel="noopener" href="<?=e($r['privacy_policy_url'])?>">Privacy policy</a><?php endif;?><?php if(!empty($r['terms_url'])):?> · <a target="_blank" rel="noopener" href="<?=e($r['terms_url'])?>">Terms & conditions</a><?php endif;?></p><?php endif;?><button class="btn primary full" type="submit">Sign document securely</button></form><p class="public-security">Secure document delivery. Document fingerprint: <?=e(substr($r['file_hash'],0,18))?>…</p><?php endif;?></section></main>
<?php if($r&&!$invalid&&!$already&&!$success&&$fieldMap):?><script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script><?php endif;?>
<script>
(()=>{
 const form=document.getElementById('public-consent-sign-form');if(!form)return;
 const fieldMap=<?=json_encode($fieldMap,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)?>;
 const initialMerge=<?=json_encode($merge,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)?>;
 const token=<?=json_encode($token)?>;
 function setupPad(c){if(!c)return;const x=c.getContext('2d');x.lineWidth=3;x.lineCap='round';x.strokeStyle='#182033';let down=false;function pos(e){const r=c.getBoundingClientRect(),t=e.touches?e.touches[0]:e;return[(t.clientX-r.left)*(c.width/r.width),(t.clientY-r.top)*(c.height/r.height)]}function start(e){down=true;const p=pos(e);x.beginPath();x.moveTo(...p);e.preventDefault()}function move(e){if(!down)return;const p=pos(e);x.lineTo(...p);x.stroke();c.dataset.hasInk='1';const marker=document.getElementById('signature_drawn');if(marker)marker.value='1';e.preventDefault()}function end(){down=false}['mousedown','touchstart'].forEach(v=>c.addEventListener(v,start,{passive:false}));['mousemove','touchmove'].forEach(v=>c.addEventListener(v,move,{passive:false}));['mouseup','mouseleave','touchend'].forEach(v=>c.addEventListener(v,end));const clear=c.parentElement.querySelector('[data-clear-signature]')||document.querySelector('[data-clear-signature]');if(clear)clear.addEventListener('click',()=>{x.clearRect(0,0,c.width,c.height);c.dataset.hasInk='0';const marker=document.getElementById('signature_drawn');if(marker)marker.value='0'});}
 async function renderPlaced(){if(!fieldMap.length||!window.pdfjsLib)return;pdfjsLib.GlobalWorkerOptions.workerSrc='https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';const host=document.getElementById('public-consent-pages');const pdf=await pdfjsLib.getDocument({url:'index.php?page=contract_file&token='+encodeURIComponent(token)}).promise;for(let n=1;n<=pdf.numPages;n++){const pg=await pdf.getPage(n),base=pg.getViewport({scale:1}),scale=Math.min(1.35,780/base.width),vp=pg.getViewport({scale});const wrap=document.createElement('div');wrap.className='public-consent-page';wrap.dataset.page=n;wrap.style.width=vp.width+'px';wrap.style.height=vp.height+'px';const canvas=document.createElement('canvas');canvas.width=vp.width;canvas.height=vp.height;wrap.appendChild(canvas);host.appendChild(wrap);await pg.render({canvasContext:canvas.getContext('2d'),viewport:vp}).promise;fieldMap.forEach(field=>{if(Number(field.page)!==n)return;const overlay=document.createElement('div');overlay.className='public-consent-field '+(field.type==='signature'?'signature-field':'');overlay.style.left=(Number(field.x)*100)+'%';overlay.style.top=(Number(field.y)*100)+'%';overlay.style.width=(Number(field.w)*100)+'%';overlay.style.height=(Number(field.h)*100)+'%';if(field.type==='signature'){const sig=document.createElement('canvas');sig.width=900;sig.height=250;sig.dataset.signaturePad='1';const clear=document.createElement('button');clear.type='button';clear.dataset.clearSignature='1';clear.className='signature-overlay-clear';clear.textContent='Clear';overlay.appendChild(sig);overlay.appendChild(clear);wrap.appendChild(overlay);setupPad(sig)}else{overlay.dataset.mergeType=field.type;overlay.textContent=field.type==='doctor_signature'?'Doctor signature · added by clinic':(initialMerge[field.type]||'');wrap.appendChild(overlay)}})}}
 const nameInput=document.getElementById('signer-name'),emailInput=document.getElementById('signer-email');function refreshMerge(){document.querySelectorAll('[data-merge-type="name"]').forEach(el=>el.textContent=nameInput.value);if(!initialMerge.first_name&&!initialMerge.last_name){const parts=nameInput.value.trim().split(/\s+/);document.querySelectorAll('[data-merge-type="first_name"]').forEach(el=>el.textContent=parts[0]||'');document.querySelectorAll('[data-merge-type="last_name"]').forEach(el=>el.textContent=parts.slice(1).join(' '))}document.querySelectorAll('[data-merge-type="email"]').forEach(el=>el.textContent=emailInput.value)}
 nameInput.addEventListener('input',refreshMerge);emailInput.addEventListener('input',refreshMerge);
 renderPlaced().then(refreshMerge).catch(()=>{});document.querySelectorAll('[data-signature-pad]').forEach(setupPad);
 form.addEventListener('submit',e=>{const c=document.querySelector('[data-signature-pad]');if(c)document.getElementById('signature_image').value=c.toDataURL('image/png')});
})();
</script></body></html><?php
}


function render_language_picker(string $class='public-language-picker', bool $showLabel=false): void {
    $lang=current_language();
    echo '<form method="get" class="'.e($class).'">';
    foreach($_GET as $key=>$value){
        if($key==='lang' || !is_scalar($value) || !preg_match('/^[A-Za-z0-9_]+$/',(string)$key)) continue;
        echo '<input type="hidden" name="'.e((string)$key).'" value="'.e((string)$value).'">';
    }
    if($showLabel) echo '<label><span>Language</span>';
    echo '<select name="lang" onchange="this.form.submit()" aria-label="Language">';
    foreach(supported_languages() as $code=>$name) echo '<option value="'.e($code).'" '.($code===$lang?'selected':'').' '.($code==='en'?'data-i18n-skip':'').'>'.e($name).'</option>';
    echo '</select>';
    if($showLabel) echo '</label>';
    echo '</form>';
}

function public_site_header(string $title='Clinivexa'): void {
    global $config;
    $lang=current_language();
    ?><!doctype html>
<html lang="<?=e($lang)?>" dir="<?=e(language_dir())?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="theme-color" content="#0f1530">
<meta name="description" content="Clinivexa is an international clinic operations platform for appointments, patients, clinical records, billing, documents, teams and multi-location management.">
<title><?=e($title)?> · <?=e($config['app_name'])?></title>
<link rel="stylesheet" href="assets/style.css?v=20260901-public-large-type"><link rel="stylesheet" href="assets/brand.css"><link rel="stylesheet" href="assets/premium.css?v=20260902-public-premium-63"><link rel="stylesheet" href="assets/public-nav-register.css?v=20260901-register-purple-57"><link rel="icon" type="image/png" href="assets/brand/clinivexa-logo-icon.png">
<link rel="stylesheet" href="assets/professional.css?v=20261105-staff-schedule-fix"><script defer src="assets/professional.js?v=20261105-sidebar-scroll-restore"></script><link rel="stylesheet" href="assets/experience.css?v=20261201-mfa-account-clean"><link rel="stylesheet" href="assets/marketing-editorial.css?v=20261202-editorial"><link rel="stylesheet" href="assets/marketing-polish.css?v=20261202-product-v5fix1"><link rel="stylesheet" href="assets/marketing-wow.css?v=20261203-wow1"><link rel="stylesheet" href="assets/marketing-saas.css?v=20261203-saas1"><link rel="stylesheet" href="assets/marketing-saas-v4.css?v=20261203-saas4"><link rel="stylesheet" href="assets/marketing-saas-v5.css?v=20261203-layout-i18n5"><link rel="stylesheet" href="assets/marketing-pricing-layout-fix.css?v=20261203-price-layout1"><link rel="stylesheet" href="assets/marketing-homepage-login-fix.css?v=human-big-20261204085358"><noscript><style>@media(max-width:960px){body.app-body .sidebar{position:relative;width:100%;height:auto;transform:none!important}body.app-body .sidebar nav{max-height:45vh}body.app-body .mobile-menu,body.app-body .workspace-search,body.app-body .topbar-search,body.app-body .sidebar-close{display:none!important}}@media(max-width:1280px){body.marketing-body .marketing-nav{flex-wrap:wrap}body.marketing-body .marketing-links{display:flex;position:static;flex:0 0 100%;order:5;max-height:none;box-shadow:none}body.marketing-body .marketing-menu-btn{display:none}}</style></noscript><script defer src="assets/experience.js?v=20260910-80"></script></head>
<body class="marketing-body"><a class="skip-link" href="#main-content">Skip to content</a>
<header class="marketing-nav">
    <a class="marketing-brand brand-image-link" href="<?=url('home')?>" aria-label="Clinivexa home"><img class="brand-logo-full" src="assets/brand/clinivexa-logo-full.png" alt="Clinivexa — Smarter Clinics. Better Care."></a>
    <button type="button" class="marketing-menu-btn" aria-label="Open menu" aria-controls="public-navigation" aria-expanded="false" data-public-menu><span></span><span></span><span></span></button>
    <nav class="marketing-links" id="public-navigation" aria-label="Main navigation">
        <a href="<?=url('home')?>#features">Features</a>
        <a href="<?=url('home')?>#workflow">How it works</a>
        <a href="<?=url('home')?>#pricing">Pricing</a>
        <a href="<?=url('home')?>#international">International</a>
        <a href="<?=url('contact')?>">Contact</a>
        <a class="marketing-demo-link" href="<?=url('consultation')?>">Book a Demo</a>
        <a class="marketing-mobile-login" href="<?=url('login')?>">Log in</a>
        <?php render_language_picker('mobile-language-picker',true); ?>
    </nav>
    <div class="marketing-actions">
        <?php render_language_picker('public-language-picker'); ?>
        <a class="btn marketing-register" href="<?=url('register')?>">Register</a><a class="btn marketing-login" href="<?=url('login')?>">Log in</a>
    </div>
</header>
<?php
}
function clinivexa_public_phone_lines(): array {
    return [
        [
            'region'=>'United States',
            'type'=>'Toll-free',
            'display'=>'+1 (833) 207-5611',
            'tel'=>'+18332075611',
            'detail'=>'United States',
        ],
        [
            'region'=>'Mexico',
            'type'=>'Toll-free',
            'display'=>'+52 (800) 351-0217',
            'tel'=>'+528003510217',
            'detail'=>'Mexico',
        ],
    ];
}

function clinivexa_public_email_lines(): array {
    return [
        [
            'label'=>'General & Sales',
            'email'=>platform_setting('contact_email','contact@clinivexa.com'),
            'description'=>'Product questions, demos, partnerships and general inquiries.',
        ],
        [
            'label'=>'Customer Support',
            'email'=>platform_setting('support_email','support@clinivexa.com'),
            'description'=>'Account access, product help and technical support.',
        ],
        [
            'label'=>'Billing & Subscriptions',
            'email'=>platform_setting('billing_email','billing@clinivexa.com'),
            'description'=>'Invoices, subscription questions and billing assistance.',
        ],
    ];
}

function public_site_footer(): void {
    $emails=clinivexa_public_email_lines();
    $phones=clinivexa_public_phone_lines();
    ?>
<footer class="marketing-footer">
    <div class="marketing-footer-grid">
        <div class="footer-intro">
            <a class="marketing-brand footer-brand brand-image-link" href="<?=url('home')?>" aria-label="Clinivexa home"><img class="brand-logo-full footer-brand-logo" src="assets/brand/clinivexa-logo-full.png" alt="Clinivexa — Smarter Clinics. Better Care."></a>
            <p>One connected workspace for modern clinics, with regional phone support across key markets.</p>
        </div>
        <div><strong>Product</strong><a href="<?=url('home')?>#features">Features</a><a href="<?=url('home')?>#pricing">Pricing</a><a href="<?=url('consultation')?>">Book a Demo</a><a href="<?=url('register')?>">Start Free Trial</a><a href="<?=url('login')?>">Log in</a></div>
        <div><strong>Trust</strong><a href="<?=url('privacy')?>">Privacy</a><a href="<?=url('terms')?>">Terms</a></div>
        <div class="footer-contact-column"><strong>Contact</strong>
            <div class="footer-email-list">
                <?php foreach($emails as $emailLine): $email=trim((string)$emailLine['email']); if($email===''||!filter_var($email,FILTER_VALIDATE_EMAIL)) continue;?>
                    <a class="footer-email" href="mailto:<?=e($email)?>"><span><?=e($emailLine['label'])?></span><b><?=e($email)?></b></a>
                <?php endforeach;?>
            </div>
            <div class="footer-phone-list">
                <?php foreach($phones as $phone):?>
                    <a class="footer-phone" href="tel:<?=e($phone['tel'])?>"><span><?=e($phone['region'])?></span><b><?=e($phone['display'])?></b></a>
                <?php endforeach;?>
            </div>
            <a class="footer-contact-link" href="<?=url('contact')?>">View contact options →</a>
        </div>
    </div>
    <div class="marketing-footer-bottom"><span>© <?=date('Y')?> Clinivexa. All rights reserved.</span><span>Regional phone lines are for sales and support and do not represent physical office locations.</span></div>
</footer>
<script defer src="assets/app.js?v=20260910-81"></script><script defer src="assets/marketing-polish.js?v=20261202-product-v5"></script>
</body></html>
<?php
}
function page_marketing_home(PDO $pdo): void {
    public_site_header('Clinic management software');
    $plans=[];
    try{$plans=$pdo->query("SELECT * FROM plans WHERE active=1 ORDER BY monthly_price ASC,id ASC")->fetchAll();}catch(Throwable $e){}
    $publicCurrency='USD';
    ?>
<main id="main-content" tabindex="-1" class="marketing-main clinivexa-editorial-home cx-v5">
<section class="saas-hero saas-hero-v4"><div class="v5-wrap saas-hero-grid">
  <div class="saas-copy"><span class="saas-eyebrow"><i></i> CLINIC MANAGEMENT SOFTWARE</span><h1>Run your clinic<br>from <em>one clear workspace.</em></h1><p>Appointments, patient records, consent, team schedules and billing—connected around the work your clinic does every day.</p><div class="saas-actions"><a class="saas-btn saas-btn-primary" href="<?=url('register')?>">Start your 30-day trial <span aria-hidden="true">↗</span></a><a class="saas-demo-link" href="<?=url('consultation')?>">Book a live product demo <span aria-hidden="true">→</span></a></div><div class="saas-assurance"><span aria-hidden="true">✓</span><div><b>See the actual workflow before you decide</b><small>Explore the product or bring your clinic’s process to a guided demo.</small></div></div></div>
  <div class="saas-product-stage"><div class="saas-product-label"><span><i></i> CLINIVEXA WORKSPACE</span><span>PRODUCT PREVIEW · SAMPLE DATA</span></div><div class="saas-app-window" aria-label="Illustrative preview of the Clinivexa clinic management workspace"><aside class="saas-app-sidebar"><div class="saas-app-brand"><span>C</span><b>Clinivexa</b></div><small class="saas-clinic-label">CLINIC WORKSPACE</small><nav aria-label="Product preview navigation"><a class="selected" href="#features"><i>▦</i> Calendar</a><a href="#features"><i>◉</i> Patients</a><a href="#features"><i>▤</i> Forms &amp; consents</a><a href="#features"><i>◇</i> Services</a><a href="#features"><i>▧</i> Billing</a></nav><div class="saas-sidebar-foot"><span class="saas-avatar">CT</span><span><b>Clinic team</b><small>Workspace</small></span><i>⌄</i></div></aside><div class="saas-app-main"><div class="saas-app-topbar"><div class="saas-crumb">Workspace <span>/</span> Calendar</div><div class="saas-app-tools"><span class="saas-search-icon">⌕</span><span class="saas-avatar saas-avatar-small">CT</span></div></div><div class="saas-calendar-head"><div><small>WEDNESDAY · CLINIC OVERVIEW</small><h2>Appointments</h2></div><div class="saas-calendar-actions"><button type="button" aria-label="Previous day">‹</button><b>June 12</b><button type="button" aria-label="Next day">›</button><span class="saas-view-select">Day view⌄</span><span class="saas-add-button">＋ New appointment</span></div></div><div class="saas-calendar-grid"><div class="saas-calendar-row"><time>09:00</time><div class="saas-slot"><article class="saas-visit visit-violet"><span class="saas-visit-time">09:30 <i>· 30 min</i></span><b>Consultation</b><small>Sample patient · Dr. Rivera</small><span class="saas-visit-state">Confirmed</span></article><article class="saas-visit visit-blue"><span class="saas-visit-time">10:00 <i>· 45 min</i></span><b>Follow-up</b><small>Sample patient · Dr. Chen</small><span class="saas-visit-state">Scheduled</span></article></div></div><div class="saas-calendar-row"><time>10:00</time><div class="saas-slot"><article class="saas-visit visit-mint"><span class="saas-visit-time">10:30 <i>· 60 min</i></span><b>Treatment visit</b><small>Sample patient · Dr. Rivera</small><span class="saas-visit-state">Checked in</span></article><div class="saas-open-slot"><span>＋</span> Available time</div></div></div><div class="saas-calendar-row"><time>11:00</time><div class="saas-slot"><article class="saas-visit visit-amber"><span class="saas-visit-time">11:15 <i>· 30 min</i></span><b>New patient</b><small>Intake · Dr. Chen</small><span class="saas-visit-state">Forms ready</span></article></div></div><div class="saas-calendar-row"><time>12:00</time><div class="saas-slot"></div></div></div><div class="saas-app-bottom"><span><i></i> Schedule · patient records · clinic operations</span><span>Illustrative screen</span></div></div></div><div class="saas-floating-card"><span>✓</span><div><b>One connected clinic workflow</b><small>From booking through follow-up</small></div><span class="saas-float-arrow">↗</span></div></div>
</div></section>

<div class="v5-capability-strip"><div class="v5-wrap"><span>Appointments</span><i></i><span>Patient records</span><i></i><span>Forms & consent</span><i></i><span>Staff & locations</span><i></i><span>Invoices & payments</span></div></div>

<section class="v5-section v5-tour" id="features"><div class="v5-wrap"><div class="v5-intro"><span class="v5-index">THE PRODUCT / 01</span><div><span class="v5-label">A WORKING DAY, STEP BY STEP</span><h2>See how the pieces<br><em>fit together.</em></h2><p>Choose a moment in the visit to see the work Clinivexa supports. The examples below describe product capabilities, not a live patient account.</p></div></div>
<div class="v5-tour-shell" id="workflow" data-v5-tour><div class="v5-tour-tabs" role="tablist" aria-label="Clinic visit stages"><button type="button" role="tab" aria-selected="true" class="active" data-v5-tab="before"><span>01</span> Before the visit</button><button type="button" role="tab" aria-selected="false" data-v5-tab="during"><span>02</span> During the visit</button><button type="button" role="tab" aria-selected="false" data-v5-tab="after"><span>03</span> After the visit</button></div>
<div class="v5-tour-content" data-v5-panel="before" role="tabpanel"><div class="v5-tour-copy"><span class="v5-label">GET THE DAY READY</span><h3>Start with a clear schedule.</h3><p>Manage appointment requests, availability, professionals and locations. Collect intake details and consent before the visit.</p><a href="<?=url('consultation')?>">See scheduling in a walkthrough <span>↗</span></a></div><div class="v5-feature-list"><article><span>A</span><div><b>Online booking</b><small>Let patients request appointments around your availability.</small></div></article><article><span>B</span><div><b>Team calendar</b><small>Coordinate professionals, services, rooms and locations.</small></div></article><article><span>C</span><div><b>Forms & consent</b><small>Keep patient-submitted information with the visit workflow.</small></div></article></div></div>
<div class="v5-tour-content" data-v5-panel="during" role="tabpanel" hidden><div class="v5-tour-copy"><span class="v5-label">KEEP THE VISIT IN CONTEXT</span><h3>Put patient information within reach.</h3><p>Bring records, clinical notes, forms and consent together so the team can follow the visit without switching between disconnected tools.</p><a href="<?=url('consultation')?>">See patient records in a walkthrough <span>↗</span></a></div><div class="v5-feature-list"><article><span>A</span><div><b>Patient records</b><small>Keep patient details and visit history organized.</small></div></article><article><span>B</span><div><b>Clinical notes</b><small>Document care as part of the clinic workflow.</small></div></article><article><span>C</span><div><b>Role-based access</b><small>Give each team member access suited to their role.</small></div></article></div></div>
<div class="v5-tour-content" data-v5-panel="after" role="tabpanel" hidden><div class="v5-tour-copy"><span class="v5-label">CLOSE THE LOOP</span><h3>Make the next step visible.</h3><p>Keep services, invoices, payments and follow-up connected to the clinic’s day-to-day operations.</p><a href="<?=url('consultation')?>">See billing in a walkthrough <span>↗</span></a></div><div class="v5-feature-list"><article><span>A</span><div><b>Invoices & payments</b><small>Track the business side of visits in the same workspace.</small></div></article><article><span>B</span><div><b>Services & packages</b><small>Organize the services your clinic offers.</small></div></article><article><span>C</span><div><b>Clinic reports</b><small>Review operational and financial activity.</small></div></article></div></div>
</div></div></section>

<section class="v5-section v5-people" id="security"><div class="v5-wrap"><div class="v5-intro"><span class="v5-index">THE PEOPLE / 02</span><div><span class="v5-label">ONE CLINIC, DIFFERENT RESPONSIBILITIES</span><h2>Useful to the people<br><em>doing the work.</em></h2><p>Give the front desk, care team and clinic owner a shared view of the day, with work organized around their responsibilities.</p></div></div><div class="v5-people-grid"><article><span>01 / FRONT DESK</span><h3>Keep appointments moving.</h3><p>Handle requests, confirmations, availability and the daily schedule.</p><a href="<?=url('consultation')?>">Explore the workflow ↗</a></article><article><span>02 / CARE TEAM</span><h3>Keep each visit in context.</h3><p>Find patient details, records, forms, consent and notes in the care workflow.</p><a href="<?=url('consultation')?>">Explore the workflow ↗</a></article><article><span>03 / CLINIC OWNER</span><h3>Stay close to operations.</h3><p>Manage services, team access, locations, invoices and payments.</p><a href="<?=url('consultation')?>">Explore the workflow ↗</a></article></div></div></section>

<section class="v5-section v5-regions" id="international"><div class="v5-wrap v5-region-grid"><div><span class="v5-index">REGIONAL SETUP / 03</span><span class="v5-label">LOCAL SETTINGS, CLEAR LIMITS</span><h2>Set up for the way<br><em>your clinic works.</em></h2><p>Choose language, currency, date and time-zone preferences for your clinic. These settings support local operations; they do not certify legal, tax or clinical compliance.</p></div><div class="v5-region-cards"><article><span>EUROPE</span><h3>Use the settings your team expects.</h3><p>GDPR, national health-record rules, EHDS obligations and fiscal requirements need jurisdiction-specific review.</p></article><article><span>UNITED STATES & MEXICO</span><h3>Make room for local workflows.</h3><p>HIPAA applicability, state privacy laws, LFPDPPP, record retention and e-invoicing obligations depend on the clinic and require local review.</p></article></div></div></section>

<section class="v5-section v5-pricing" id="pricing"><div class="v5-wrap"><div class="v5-intro"><span class="v5-index">PLANS / 04</span><div><span class="v5-label">STRAIGHTFORWARD PRICING</span><h2>Try it with your team.</h2><p>Start with 30 days, then choose monthly or annual billing. Local currency amounts are estimates; Stripe Checkout confirms the final price.</p><div class="v5-price-controls"><div class="ce-price-switch" data-price-toggle><button class="active" type="button" data-cycle="monthly">Monthly</button><button type="button" data-cycle="annual">Annual</button></div><label class="ce-region-picker">Country / region<select data-price-region aria-label="Country or region for price display"><option value="us" data-currency="USD">United States · USD</option><option value="mx" data-currency="MXN">Mexico · MXN</option><option value="eu" data-currency="EUR">Euro area · EUR</option><option value="other" data-currency="USD">Other countries · USD</option></select></label><p class="ce-region-note" data-price-region-note aria-live="polite">Prices are shown in USD, the subscription billing currency. Stripe Checkout confirms the final charge.</p></div></div></div><div class="ce-plan-grid">
<?php if(!$plans): ?><article class="ce-plan"><h3>Plans unavailable</h3><p>Contact Clinivexa for current plan information.</p></article>
<?php else: foreach($plans as $plan): $features=array_values(array_filter(array_map('trim',preg_split('/[\r\n]+/',(string)($plan['features']??'')))));$monthly=(float)$plan['monthly_price'];$annual=(float)$plan['annual_price']; ?>
<article class="ce-plan <?=!empty($plan['featured'])?'featured':''?>" data-plan-card><?php if(!empty($plan['featured'])):?><span class="v5-popular">MOST CHOSEN</span><?php endif;?><small><?=e(strtoupper((string)$plan['code']))?></small><h3><?=e((string)$plan['name'])?></h3><p><?=e((string)($plan['description']??''))?></p><div class="ce-plan-price cx-dynamic-price" data-monthly="<?=e(money($monthly,$publicCurrency))?>" data-annual="<?=e($annual>0?money($annual,$publicCurrency):'Unavailable')?>" data-monthly-usd="<?=e(number_format($monthly,2,'.',''))?>" data-annual-usd="<?=e(number_format($annual,2,'.',''))?>" data-annual-available="<?=$annual>0?'true':'false'?>"><strong><?=money($monthly,$publicCurrency)?></strong><span>/ month</span></div><small data-billing-note>Billed monthly after the trial</small><ul><?php foreach(array_slice($features,0,5) as $feature):?><li><span>✓</span> <?=e($feature)?></li><?php endforeach;?><li><span>✓</span> <?=e((string)$plan['max_users'])?> active users</li><li><span>✓</span> <?=e((string)$plan['max_locations'])?> locations</li></ul><a class="v5-btn v5-btn-dark cx-plan-cta" data-base-href="<?=e(url('register',['plan'=>(int)$plan['id']]))?>" href="<?=url('register',['plan'=>(int)$plan['id']])?>">Start 30-day trial ↗</a><a class="v5-plan-demo" href="<?=url('consultation',['plan'=>(string)$plan['code']])?>">Prefer a conversation? Book a demo</a></article>
<?php endforeach; endif; ?></div><p class="v5-trial-note">The trial starts after account setup and requires a payment method. The selected plan renews automatically after the trial unless cancelled.</p></div></section>

<section class="v5-section v5-faq"><div class="v5-wrap v5-faq-grid"><div><span class="v5-index">GOOD TO KNOW / 05</span><span class="v5-label">BEFORE YOU START</span><h2>Questions, answered.</h2><p><a href="<?=url('contact')?>">Talk with our team ↗</a></p></div><div class="v5-faq-list"><details><summary>What happens during the 30-day trial?</summary><p>You can set up your clinic workspace and explore the selected plan. A payment method is required at setup; the plan renews after the trial unless cancelled.</p></details><details><summary>Does the local price match the checkout charge?</summary><p>USD is the base subscription price. EUR and MXN amounts are reference estimates. Stripe Checkout shows the final amount and currency available for your payment.</p></details><details><summary>Can I get a guided walkthrough?</summary><p>Yes. We can focus the walkthrough on scheduling, patient records, team workflows and billing for your clinic.</p></details></div></div></section>

<section class="v5-close"><div class="v5-wrap"><div><span class="v5-label">BRING YOUR REAL WORKFLOW</span><h2>Let’s talk about the way<br>your clinic runs.</h2></div><a class="v5-btn v5-btn-light" href="<?=url('consultation')?>">Book a product walkthrough <span>↗</span></a></div></section>
</main>
<?php public_site_footer();
}
function public_registration_slug(PDO $pdo,string $clinicName): string {
    $base=strtolower(trim((string)preg_replace('/[^a-zA-Z0-9]+/','-',iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$clinicName) ?: $clinicName),'-'));
    if($base==='')$base='clinic';$base=substr($base,0,90);$slug=$base;$i=2;
    $q=$pdo->prepare('SELECT COUNT(*) FROM clinics WHERE slug=?');
    while(true){$q->execute([$slug]);if(!(int)$q->fetchColumn())return $slug;$slug=substr($base,0,82).'-'.$i;$i++;}
}
function page_public_register(PDO $pdo): void {
    if(auth_user()) redirect(is_super_admin()?'saas_dashboard':'dashboard');
    $plans=[];try{$plans=$pdo->query("SELECT * FROM plans WHERE active=1 ORDER BY monthly_price ASC,id ASC")->fetchAll();}catch(Throwable $e){}
    $defaultCountry=valid_country_code(platform_setting('default_country','CA'));$countryDefaults=country_defaults($defaultCountry);
    $selectedPlan=(int)($_POST['plan_id']??$_GET['plan']??($plans[0]['id']??0));
    $selectedCycle=in_array((string)($_POST['billing_cycle']??$_GET['cycle']??'monthly'),['monthly','annual'],true)?(string)($_POST['billing_cycle']??$_GET['cycle']??'monthly'):'monthly';
    $promotionCode=trim((string)($_POST['promotion_code']??''));
    $country=valid_country_code((string)($_POST['country_code']??$defaultCountry));$defaults=country_defaults($country);
    $currency=valid_currency((string)($_POST['currency']??$defaults['currency']??platform_currency()));$locale=valid_locale((string)($_POST['locale']??current_language()));$timezone=valid_timezone((string)($_POST['timezone']??$defaults['timezone']??'UTC'));
    $error='';
    if($_SERVER['REQUEST_METHOD']==='POST'){
        verify_csrf();
        $attempts=array_values(array_filter((array)($_SESSION['public_register_attempts']??[]),fn($t)=>is_int($t)&&$t>time()-3600));$_SESSION['public_register_attempts']=$attempts;
        if(count($attempts)>=8){$error='Too many registration attempts from this browser. Please wait before trying again.';}
        elseif(trim((string)($_POST['website']??''))!==''){http_response_code(400);$error='Registration could not be completed.';}
        elseif(!platform_stripe_configured()){$error='Online registration is temporarily unavailable. Please contact Clinivexa support.';}
        else{
            $_SESSION['public_register_attempts'][]=time();
            $clinicName=trim((string)($_POST['clinic_name']??''));$clinicEmail=strtolower(trim((string)($_POST['clinic_email']??'')));$phone=trim((string)($_POST['phone']??''));$address=trim((string)($_POST['address']??''));
            $ownerName=trim((string)($_POST['owner_name']??''));$ownerEmail=strtolower(trim((string)($_POST['owner_email']??'')));$ownerUsername=strtolower(trim((string)($_POST['owner_username']??'')));$password=(string)($_POST['password']??'');$password2=(string)($_POST['password_confirm']??'');
            $selectedPlan=(int)($_POST['plan_id']??0);$selectedCycle=in_array((string)($_POST['billing_cycle']??''),['monthly','annual'],true)?(string)$_POST['billing_cycle']:'monthly';$promotionCode=trim((string)($_POST['promotion_code']??''));
            $country=valid_country_code((string)($_POST['country_code']??$defaultCountry));$defaults=country_defaults($country);$currency=valid_currency((string)($_POST['currency']??$defaults['currency']));$locale=valid_locale((string)($_POST['locale']??'en'));$timezone=valid_timezone((string)($_POST['timezone']??$defaults['timezone']));
            $pq=$pdo->prepare('SELECT * FROM plans WHERE id=? AND active=1 LIMIT 1');$pq->execute([$selectedPlan]);$plan=$pq->fetch();
            if($clinicName===''||mb_strlen($clinicName)>190)$error='Enter a valid clinic name.';
            elseif(!filter_var($clinicEmail,FILTER_VALIDATE_EMAIL))$error='Enter a valid clinic email address.';
            elseif($ownerName===''||mb_strlen($ownerName)>190)$error='Enter the clinic owner’s full name.';
            elseif(!preg_match('/^[a-z0-9._-]{3,100}$/',$ownerUsername))$error='Username must be 3–100 characters and use only letters, numbers, dots, underscores or hyphens.';
            elseif(!filter_var($ownerEmail,FILTER_VALIDATE_EMAIL))$error='Enter a valid owner email address.';
            elseif(strlen($password)<8)$error='Password must contain at least 8 characters.';
            elseif($password!==$password2)$error='The passwords do not match.';
            elseif(!$plan)$error='Choose a valid subscription plan.';
            elseif(mb_strlen($promotionCode)>100)$error='Promotion code must be 100 characters or fewer.';
            elseif($selectedCycle==='annual' && (float)($plan['annual_price']??0)<=0)$error='Annual billing is not available for this plan.';
            elseif($selectedCycle==='monthly' && (float)($plan['monthly_price']??0)<=0)$error='Monthly billing is not available for this plan.';
            elseif(empty($_POST['accept_terms']))$error='You must accept the Clinivexa Terms of Service and Privacy Policy.';
            else{
                $dup=$pdo->prepare("SELECT u.id,u.clinic_id,u.username,u.email,u.password,u.role,c.subscription_status,c.plan_id,c.billing_cycle,c.stripe_subscription_id FROM users u LEFT JOIN clinics c ON c.id=u.clinic_id WHERE u.username=? OR u.email=? LIMIT 1");$dup->execute([$ownerUsername,$ownerEmail]);$dupe=$dup->fetch();
                if($dupe){
                    $sameIdentity=strcasecmp((string)$dupe['username'],$ownerUsername)===0 && strcasecmp((string)$dupe['email'],$ownerEmail)===0;
                    $canResume=$sameIdentity && (string)$dupe['role']==='owner' && (string)($dupe['subscription_status']??'')==='pending_setup' && password_verify($password,(string)$dupe['password']);
                    if($canResume){
                        $clinicId=(int)$dupe['clinic_id'];
                        try{
                            // An unfinished registration may already have a Checkout session for an older selection.
                            // Always persist the plan/cycle currently submitted by the user and create a fresh session,
                            // Always rebuild checkout from the plan and cycle currently selected by the customer.
                            $pdo->prepare('UPDATE clinics SET plan_id=?,billing_cycle=?,updated_at=? WHERE id=? AND subscription_status=\'pending_setup\'')->execute([$selectedPlan,$selectedCycle,date('Y-m-d H:i:s'),$clinicId]);
                            $req=create_saas_subscription_checkout($pdo,$clinicId,$selectedCycle,0,30,$promotionCode);
                            $checkoutUrl=(string)($req['payment_url']??'');
                            if($checkoutUrl==='')throw new RuntimeException('Payment setup could not be started.');
                            $_SESSION['public_registration_clinic_id']=$clinicId;$_SESSION['public_registration_owner_id']=(int)$dupe['id'];$_SESSION['public_registration_username']=$ownerUsername;$_SESSION['public_registration_email']=$ownerEmail;
                            send_clinic_onboarding_email($pdo,$clinicId,$checkoutUrl);header('Location: '.$checkoutUrl,true,303);exit;
                        }catch(Throwable $e){error_log('Clinivexa registration resume billing error: '.$e->getMessage());$error='Your clinic exists, but payment setup could not be resumed. Please try again or contact Clinivexa support.';}
                    }elseif($sameIdentity && in_array((string)($dupe['subscription_status']??''),['trial','active','past_due'],true)){$error='This Clinivexa account already exists. Please use the Log in page.';}
                    else{$error='That username or email already belongs to a Clinivexa account. Please log in or use different account details.';}
                }
                else{
                    $slug=public_registration_slug($pdo,$clinicName);$now=date('Y-m-d H:i:s');$checkout=[];
                    try{
                        $pdo->beginTransaction();
                        $pdo->prepare('INSERT INTO clinics(name,slug,email,phone,address,plan_id,status,subscription_status,trial_ends_at,current_period_end,country_code,currency,locale,timezone,date_format,time_format,tax_label,tax_number,default_tax_rate,invoice_prefix,billing_cycle,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$clinicName,$slug,$clinicEmail,$phone,$address,$selectedPlan,'active','pending_setup',null,null,$country,$currency,$locale,$timezone,$defaults['date_format'],$defaults['time_format'],$defaults['tax_label'],'',0,invoice_prefix_for_country($country),$selectedCycle,$now,$now]);
                        $clinicId=(int)$pdo->lastInsertId();
                        $pdo->prepare('INSERT INTO users(clinic_id,name,username,email,password,role,language,active,must_change_password,created_at) VALUES(?,?,?,?,?,?,?,?,?,?)')->execute([$clinicId,$ownerName,$ownerUsername,$ownerEmail,password_hash($password,PASSWORD_DEFAULT),'owner',$locale,1,0,$now]);
                        $ownerId=(int)$pdo->lastInsertId();
                        $checkout=create_saas_subscription_checkout($pdo,$clinicId,$selectedCycle,0,30,$promotionCode);
                        $pdo->commit();
                        $_SESSION['public_registration_clinic_id']=$clinicId;$_SESSION['public_registration_owner_id']=$ownerId;$_SESSION['public_registration_username']=$ownerUsername;$_SESSION['public_registration_email']=$ownerEmail;
                        send_clinic_onboarding_email($pdo,$clinicId,(string)($checkout['payment_url']??''));
                        $url=(string)($checkout['payment_url']??'');if($url==='')throw new RuntimeException('Payment setup could not be started.');
                        header('Location: '.$url,true,303);exit;
                    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('Clinivexa registration billing error: '.$e->getMessage());$error='We could not start your subscription. Please try again or contact Clinivexa support.';}
                }
            }
        }
    }
    public_site_header('Create your clinic account');
    ?>
<main class="register-page" id="main-content" tabindex="-1">
<section class="register-hero"><div class="marketing-container register-hero-inner"><div><span class="marketing-eyebrow light">START YOUR 30-DAY FREE TRIAL</span><h1>Create your clinic workspace.</h1><p>Choose your plan, create the clinic owner account, and complete secure payment setup. Your clinic can use its own operating currency for patient invoices and reports.</p></div><div class="register-trust"><span>✓ Secure payment setup</span><span>✓ Monthly or annual automatic renewal</span><span>✓ Manage billing anytime</span></div></div></section>
<section class="register-section"><div class="marketing-container register-layout">
<form method="post" class="register-form" autocomplete="on"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="text" name="website" class="hp-field" tabindex="-1" autocomplete="off">
<?php if($error):?><div class="alert error register-alert"><?=e($error)?></div><?php endif;?>
<section class="register-card"><div class="register-card-head"><span>01</span><div><h2>Your clinic</h2><p>Tell us about the business that will use Clinivexa.</p></div></div><div class="register-grid"><label>Clinic name<input name="clinic_name" required maxlength="190" value="<?=e($_POST['clinic_name']??'')?>" placeholder="Example: Centro Médico Madrid"></label><label>Clinic email<input type="email" name="clinic_email" required value="<?=e($_POST['clinic_email']??'')?>" placeholder="clinic@example.com"></label><label>Phone<input name="phone" value="<?=e($_POST['phone']??'')?>" placeholder="+34 ..."></label><label class="wide">Address<input name="address" value="<?=e($_POST['address']??'')?>" placeholder="Street, city, region"></label></div></section>
<section class="register-card"><div class="register-card-head"><span>02</span><div><h2>Clinic owner</h2><p>This will be the first administrator account for the clinic.</p></div></div><div class="register-grid"><label>Full name<input name="owner_name" required maxlength="190" value="<?=e($_POST['owner_name']??'')?>"></label><label>Username<input name="owner_username" required minlength="3" maxlength="100" autocomplete="username" value="<?=e($_POST['owner_username']??'')?>"></label><label>Owner email<input type="email" name="owner_email" required autocomplete="email" value="<?=e($_POST['owner_email']??'')?>"></label><label>Password<input type="password" name="password" required minlength="8" autocomplete="new-password"></label><label>Password confirmation<input type="password" name="password_confirm" required minlength="8" autocomplete="new-password"></label></div></section>
<section class="register-card"><div class="register-card-head"><span>03</span><div><h2>Plan & billing</h2><p>Choose the plan and billing cycle that fit your clinic. Your 30-day trial begins after setup is completed.</p></div></div>
<div class="register-plan-grid"><?php foreach($plans as $plan):$features=array_values(array_filter(array_map('trim',preg_split('/[\r\n]+/',(string)($plan['features']??'')))));?><label class="register-plan-choice <?=!empty($plan['featured'])?'featured':''?>"><input type="radio" name="plan_id" value="<?=(int)$plan['id']?>" data-monthly="<?=e((string)$plan['monthly_price'])?>" data-annual="<?=e((string)$plan['annual_price'])?>" <?=((int)$plan['id']===$selectedPlan?'checked':'')?> required><span class="register-plan-box"><?php if(!empty($plan['featured'])):?><b class="register-popular">Popular</b><?php endif;?><small><?=e(strtoupper((string)$plan['code']))?></small><strong><?=e((string)$plan['name'])?></strong><p><?=e((string)($plan['description']??''))?></p><em class="register-plan-price"><span class="plan-currency">USD</span> <span class="plan-price-amount"><?=number_format((float)$plan['monthly_price'],2)?></span> <small class="plan-price-period">/ month</small></em><small class="plan-price-detail" aria-live="polite"></small><?php render_annual_plan_savings((float)$plan['monthly_price'],(float)$plan['annual_price']); ?><ul><?php foreach(array_slice($features,0,4) as $f):?><li>✓ <?=e($f)?></li><?php endforeach;?><li>✓ <?=(int)$plan['max_users']?> users</li><li>✓ <?=(int)$plan['max_locations']?> location<?=((int)$plan['max_locations']===1?'':'s')?></li></ul></span></label><?php endforeach;?></div>
<div class="register-cycle-grid"><label><input type="radio" name="billing_cycle" value="monthly" <?=$selectedCycle==='monthly'?'checked':''?>><span><strong>Monthly</strong><small>Automatic charge every month after the trial.</small></span></label><label><input type="radio" name="billing_cycle" value="annual" <?=$selectedCycle==='annual'?'checked':''?>><span><strong>Annually</strong><small>Automatic charge once per year after the trial.</small></span></label></div>
<div class="register-promo"><label for="promotion-code"><span>Promotion code <small>Optional</small></span><input id="promotion-code" name="promotion_code" maxlength="100" autocomplete="off" value="<?=e($promotionCode)?>" placeholder="Enter promotion code"><small>Enter an active promotion code if you have one. You can also enter it on the secure payment page.</small></label></div></section>
<section class="register-card"><div class="register-card-head"><span>04</span><div><h2>Country & localization</h2><p>Your Clinivexa subscription is priced in USD. These settings control how your clinic operates and displays patient billing.</p></div></div><div class="register-grid"><label>Country<select name="country_code" id="register-country"><?php foreach(country_options() as $code=>$name):?><option value="<?=e($code)?>" <?=$code===$country?'selected':''?>><?=e($name)?></option><?php endforeach;?></select></label><label>Clinic operating currency<select name="currency" id="register-currency"><?php foreach(currency_options() as $code=>$name):?><option value="<?=e($code)?>" <?=$code===$currency?'selected':''?>><?=e($name)?></option><?php endforeach;?></select><small>Used for the clinic’s patient invoices, checkout and financial reports.</small></label><label>Interface language<select name="locale"><?php foreach(locale_options() as $code=>$name):?><option value="<?=e($code)?>" <?=$code===$locale?'selected':''?>><?=e($name)?></option><?php endforeach;?></select></label><label>Timezone<select name="timezone"><?php foreach(timezone_options() as $zone=>$name):?><option value="<?=e($zone)?>" <?=$zone===$timezone?'selected':''?>><?=e($name)?></option><?php endforeach;?></select></label></div><div class="currency-confirmation"><span>Clinivexa subscription pricing</span><strong>USD</strong><small>Your clinic can still use a different operating currency for patient invoices, checkout and financial reports.</small></div></section>
<label class="register-terms"><input type="checkbox" name="accept_terms" value="1" required <?=!empty($_POST['accept_terms'])?'checked':''?>><span>I agree to the <a href="<?=url('terms')?>" target="_blank">Clinivexa Terms of Service</a> and acknowledge the <a href="<?=url('privacy')?>" target="_blank">Privacy Policy</a>. I understand the subscription will renew automatically after the 30-day trial until cancelled.</span></label>
<div class="register-submit-card"><div><span class="eyebrow">NEXT STEP</span><h2>Complete secure payment setup</h2><p>After clicking continue, you’ll securely add your payment method and confirm the selected plan. Clinivexa does not store your card number.</p></div><button class="btn primary register-submit" type="submit" <?=(!$plans||!platform_stripe_configured())?'disabled':''?>>Continue securely →</button></div>
</form>
<aside class="register-aside"><div class="register-side-card"><img class="brand-logo-icon public-brand-icon" src="assets/brand/clinivexa-logo-icon.png" alt="Clinivexa"><h3>What happens next?</h3><ol><li><b>1</b><span>We create your private clinic workspace.</span></li><li><b>2</b><span>You securely add your payment method.</span></li><li><b>3</b><span>Your 30-day trial starts after setup is completed.</span></li><li><b>4</b><span>Your plan renews monthly or annually after the trial.</span></li></ol></div><div class="register-side-card soft"><h3>Already registered?</h3><p>Use your clinic owner account to access Clinivexa.</p><a class="btn full" href="<?=url('login')?>">Log in</a></div></aside>
</div></section></main>

<?php public_site_footer();
}

function page_public_contact(): void {
    $emails=clinivexa_public_email_lines();
    $contact=trim(platform_setting('contact_email','contact@clinivexa.com'));
    $phones=clinivexa_public_phone_lines();
    public_site_header('Contact');
    ?>
<main class="public-contact-page" id="main-content" tabindex="-1">
<section class="contact-hero">
    <div class="marketing-container contact-hero-layout">
        <div><span class="marketing-eyebrow">CONTACT CLINIVEXA</span><h1>Talk to the right Clinivexa team.</h1><p>Sales, product support and billing each have a dedicated inbox. You can also call a regional Clinivexa number for direct assistance.</p><div class="contact-hero-actions"><a class="btn primary" href="<?=url('consultation')?>">Book a Demo</a><?php if(filter_var($contact,FILTER_VALIDATE_EMAIL)):?><a class="btn" href="mailto:<?=e($contact)?>">Email <?=e($contact)?></a><?php endif;?><a class="btn" href="<?=url('register')?>">Start 30-day trial</a></div></div>
        <aside class="contact-status-card"><span>REMOTE-FIRST</span><strong>One Clinivexa team, available across multiple markets.</strong><p>Our regional phone numbers provide convenient access to sales and support. They are not physical office locations.</p></aside>
    </div>
</section>
<section class="marketing-section contact-email-section">
    <div class="marketing-container">
        <div class="section-heading"><span class="marketing-eyebrow">EMAIL</span><h2>Choose the inbox that matches your request.</h2><p>Using the right address helps your message reach the right workflow from the start.</p></div>
        <div class="contact-email-grid">
            <?php foreach($emails as $emailLine): $email=trim((string)$emailLine['email']); if($email===''||!filter_var($email,FILTER_VALIDATE_EMAIL)) continue;?>
            <article class="contact-email-card">
                <span class="contact-email-icon"><?=icon_svg('mail')?></span>
                <small><?=e($emailLine['label'])?></small>
                <a href="mailto:<?=e($email)?>"><?=e($email)?></a>
                <p><?=e($emailLine['description'])?></p>
                <a class="contact-email-action" href="mailto:<?=e($email)?>">Send email →</a>
            </article>
            <?php endforeach;?>
        </div>
    </div>
</section>
<section class="marketing-section contact-lines-section">
    <div class="marketing-container">
        <div class="section-heading"><span class="marketing-eyebrow">PHONE SUPPORT</span><h2>Regional numbers for easier calling.</h2><p>Tap a number on mobile to call directly.</p></div>
        <div class="contact-phone-grid">
            <?php foreach($phones as $phone):?>
            <article class="contact-phone-card">
                <div class="contact-phone-top"><span class="contact-phone-icon"><?=icon_svg('phone')?></span><span class="contact-phone-type"><?=e($phone['type'])?></span></div>
                <small><?=e($phone['detail'])?></small>
                <h3><?=e($phone['region'])?></h3>
                <a href="tel:<?=e($phone['tel'])?>"><?=e($phone['display'])?></a>
                <p>Sales & support</p>
            </article>
            <?php endforeach;?>
        </div>
        <div class="contact-disclosure"><strong>Remote-first company.</strong><span>These phone numbers are regional sales and support lines and do not represent physical Clinivexa office locations.</span></div>
    </div>
</section>
</main>
<?php public_site_footer();
}


function consultation_time_options(): array {
    return [
        '09:00'=>'9:00 AM','10:00'=>'10:00 AM','11:00'=>'11:00 AM',
        '13:00'=>'1:00 PM','14:00'=>'2:00 PM','15:00'=>'3:00 PM','16:00'=>'4:00 PM'
    ];
}
function consultation_timezone_options(): array {
    return [
        'America/Toronto'=>'Eastern Time (Canada / U.S.)',
        'America/Chicago'=>'Central Time (U.S.)',
        'America/Denver'=>'Mountain Time (U.S.)',
        'America/Los_Angeles'=>'Pacific Time (U.S.)',
        'America/Mexico_City'=>'Central Mexico',
        'Europe/Madrid'=>'Spain / Central European Time',
        'Europe/London'=>'United Kingdom',
        'Europe/Paris'=>'Central Europe',
        'other'=>'Other — confirm by email',
    ];
}
function consultation_team_size_options(): array {
    return [
        '1'=>'1 person',
        '2-5'=>'2–5 people',
        '6-15'=>'6–15 people',
        '16-50'=>'16–50 people',
        '51+'=>'51+ people',
    ];
}
function send_consultation_request_emails(PDO $pdo,int $requestId,array $lead): array {
    $contact=trim(platform_setting('contact_email','contact@clinivexa.com'));
    if(!filter_var($contact,FILTER_VALIDATE_EMAIL)) $contact='contact@clinivexa.com';
    $lang=valid_locale((string)($lead['language']??'en'));
    $copy=[
        'en'=>[
            'subject'=>'We received your Clinivexa demo request',
            'title'=>'Your demo request is in',
            'intro'=>'Thank you for your interest in Clinivexa. Our team will review your preferred time and confirm the consultation by email.',
            'next'=>'What happens next',
            'note'=>'Your requested time is not final until a Clinivexa team member confirms it. If you need to change anything, simply reply to this email.',
        ],
        'es'=>[
            'subject'=>'Recibimos tu solicitud de demo de Clinivexa',
            'title'=>'Recibimos tu solicitud de demo',
            'intro'=>'Gracias por tu interés en Clinivexa. Nuestro equipo revisará tu horario preferido y confirmará la consulta por correo electrónico.',
            'next'=>'Qué sigue',
            'note'=>'El horario solicitado no es definitivo hasta que un miembro del equipo de Clinivexa lo confirme. Si necesitas cambiar algo, responde a este correo.',
        ],
        'fr'=>[
            'subject'=>'Nous avons reçu votre demande de démo Clinivexa',
            'title'=>'Votre demande de démo est reçue',
            'intro'=>'Merci de votre intérêt pour Clinivexa. Notre équipe vérifiera l’heure souhaitée et confirmera la consultation par courriel.',
            'next'=>'Prochaine étape',
            'note'=>'L’heure demandée n’est définitive qu’après confirmation par un membre de l’équipe Clinivexa. Pour modifier votre demande, répondez simplement à ce courriel.',
        ],
        'it'=>[
            'subject'=>'Abbiamo ricevuto la tua richiesta demo Clinivexa',
            'title'=>'La tua richiesta demo è stata ricevuta',
            'intro'=>'Grazie per l’interesse in Clinivexa. Il nostro team verificherà l’orario preferito e confermerà la consulenza via email.',
            'next'=>'Cosa succede ora',
            'note'=>'L’orario richiesto non è definitivo finché un membro del team Clinivexa non lo conferma. Per modifiche, rispondi a questa email.',
        ],
        'el'=>[
            'subject'=>'Λάβαμε το αίτημά σας για επίδειξη Clinivexa',
            'title'=>'Λάβαμε το αίτημά σας για επίδειξη',
            'intro'=>'Ευχαριστούμε για το ενδιαφέρον σας για το Clinivexa. Η ομάδα μας θα ελέγξει την προτιμώμενη ώρα και θα επιβεβαιώσει τη συνάντηση μέσω email.',
            'next'=>'Τι ακολουθεί',
            'note'=>'Η ώρα που ζητήσατε δεν είναι οριστική μέχρι να επιβεβαιωθεί από μέλος της ομάδας Clinivexa. Για αλλαγές, απαντήστε σε αυτό το email.',
        ],
        'ar'=>[
            'subject'=>'لقد استلمنا طلب عرض Clinivexa',
            'title'=>'تم استلام طلب العرض',
            'intro'=>'شكرًا لاهتمامك بـ Clinivexa. سيراجع فريقنا الوقت المفضل لديك وسيؤكد موعد الاستشارة عبر البريد الإلكتروني.',
            'next'=>'ما الخطوة التالية',
            'note'=>'الوقت المطلوب غير نهائي حتى يؤكده أحد أعضاء فريق Clinivexa. إذا أردت تعديل الطلب، ما عليك سوى الرد على هذا البريد.',
        ],
        'pt'=>[
            'subject'=>'Recebemos sua solicitação de demonstração Clinivexa',
            'title'=>'Sua solicitação de demonstração foi recebida',
            'intro'=>'Obrigado pelo interesse no Clinivexa. Nossa equipe revisará o horário preferido e confirmará a consulta por e-mail.',
            'next'=>'O que acontece agora',
            'note'=>'O horário solicitado só será definitivo após a confirmação de um membro da equipe Clinivexa. Para alterar algo, basta responder a este e-mail.',
        ],
    ];
    $t=$copy[$lang]??$copy['en'];
    $dateLabel=(string)$lead['preferred_date'];
    try{$dateLabel=(new DateTimeImmutable((string)$lead['preferred_date']))->format('F j, Y');}catch(Throwable $e){}
    $timeOptions=consultation_time_options();$tzOptions=consultation_timezone_options();
    $timeLabel=$timeOptions[(string)$lead['preferred_time']]??(string)$lead['preferred_time'];
    $tzLabel=$tzOptions[(string)$lead['timezone']]??(string)$lead['timezone'];
    $esc=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');

    $body='<p style="font-size:16px;line-height:1.7;color:#4f586b;margin:0 0 20px">'.$esc($t['intro']).'</p>'
      .'<div style="background:#f6f5ff;border:1px solid #e7e3ff;padding:18px;border-radius:14px;margin:22px 0">'
      .'<div style="font-size:17px;font-weight:800;color:#1d2440">'.$esc((string)$lead['clinic_name']).'</div>'
      .'<div style="margin-top:8px;color:#697187;font-size:14px"><strong>'.$esc($dateLabel).' · '.$esc($timeLabel).'</strong><br>'.$esc($tzLabel).'</div>'
      .'<div style="margin-top:10px;color:#697187;font-size:14px">20-minute Clinivexa consultation</div></div>'
      .'<h3 style="font-size:16px;color:#1d2440;margin:22px 0 8px">'.$esc($t['next']).'</h3>'
      .'<p style="font-size:14px;line-height:1.7;color:#687086;margin:0">'.$esc($t['note']).'</p>';
    $customerHtml=clinivexa_email_shell($t['title'],$body,$t['intro'],'contact');
    $customer=send_or_queue_transactional_email($pdo,(string)$lead['email'],$t['subject'],$customerHtml,'','consultation-confirm:'.$requestId);

    $internalBody='<p style="font-size:15px;line-height:1.65;color:#4f586b;margin:0 0 18px">A new website visitor requested a Clinivexa demo.</p>'
      .'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;font-size:14px">'
      .'<tr><td style="padding:8px 0;color:#7a8192;width:145px">Name</td><td style="padding:8px 0;font-weight:700">'.$esc($lead['full_name']).'</td></tr>'
      .'<tr><td style="padding:8px 0;color:#7a8192">Clinic</td><td style="padding:8px 0;font-weight:700">'.$esc($lead['clinic_name']).'</td></tr>'
      .'<tr><td style="padding:8px 0;color:#7a8192">Email</td><td style="padding:8px 0"><a href="mailto:'.$esc($lead['email']).'">'.$esc($lead['email']).'</a></td></tr>'
      .'<tr><td style="padding:8px 0;color:#7a8192">Phone</td><td style="padding:8px 0">'.$esc($lead['phone']?:'—').'</td></tr>'
      .'<tr><td style="padding:8px 0;color:#7a8192">Country</td><td style="padding:8px 0">'.$esc($lead['country']).'</td></tr>'
      .'<tr><td style="padding:8px 0;color:#7a8192">Team size</td><td style="padding:8px 0">'.$esc($lead['team_size']).'</td></tr>'
      .'<tr><td style="padding:8px 0;color:#7a8192">Preferred time</td><td style="padding:8px 0"><strong>'.$esc($dateLabel).' · '.$esc($timeLabel).'</strong><br>'.$esc($tzLabel).'</td></tr>'
      .'<tr><td style="padding:8px 0;color:#7a8192">Current software</td><td style="padding:8px 0">'.$esc($lead['current_software']?:'—').'</td></tr>'
      .'</table>'
      .($lead['message']!==''?'<div style="margin-top:20px;padding:16px;border-radius:12px;background:#f8f9fc"><strong>What they want to discuss</strong><p style="margin:8px 0 0;line-height:1.65;color:#5c6578">'.$esc($lead['message']).'</p></div>':'')
      .'<p style="font-size:13px;line-height:1.6;color:#7a8192;margin:20px 0 0">Request #'.$requestId.' · Reply manually to '.$esc($lead['email']).' to confirm the consultation.</p>';
    $internalHtml=clinivexa_email_shell('New Clinivexa demo request',$internalBody,'New demo request from '.$esc($lead['clinic_name']),'contact');
    $internal=send_or_queue_transactional_email($pdo,$contact,'New demo request — '.substr((string)$lead['clinic_name'],0,120),$internalHtml,'','consultation-lead:'.$requestId);
    return ['customer'=>$customer,'internal'=>$internal];
}
function page_public_consultation(PDO $pdo): void {
    $error='';$success=false;$requestId=0;
    $teamOptions=consultation_team_size_options();
    $timeOptions=consultation_time_options();
    $timezoneOptions=consultation_timezone_options();
    $planHint=trim((string)($_GET['plan']??$_POST['plan_hint']??''));
    $values=[
        'full_name'=>trim((string)($_POST['full_name']??'')),
        'clinic_name'=>trim((string)($_POST['clinic_name']??'')),
        'email'=>strtolower(trim((string)($_POST['email']??''))),
        'phone'=>trim((string)($_POST['phone']??'')),
        'country'=>trim((string)($_POST['country']??'')),
        'team_size'=>(string)($_POST['team_size']??''),
        'preferred_date'=>(string)($_POST['preferred_date']??''),
        'preferred_time'=>(string)($_POST['preferred_time']??''),
        'timezone'=>(string)($_POST['timezone']??''),
        'current_software'=>trim((string)($_POST['current_software']??'')),
        'message'=>trim((string)($_POST['message']??'')),
    ];
    if($_SERVER['REQUEST_METHOD']==='POST'){
        verify_csrf();
        $now=time();$attempts=array_values(array_filter((array)($_SESSION['consultation_attempts']??[]),fn($t)=>is_int($t)&&$t>$now-3600));$_SESSION['consultation_attempts']=$attempts;
        $ip=substr((string)($_SERVER['REMOTE_ADDR']??''),0,45);
        $ipCount=0;try{$q=$pdo->prepare("SELECT COUNT(*) FROM consultation_requests WHERE ip_address=? AND created_at>=DATE_SUB(NOW(),INTERVAL 1 HOUR)");$q->execute([$ip]);$ipCount=(int)$q->fetchColumn();}catch(Throwable $e){}
        if(count($attempts)>=5||$ipCount>=8){$error='Too many demo requests were submitted recently. Please wait and try again, or contact our team directly.';}
        elseif(trim((string)($_POST['website']??''))!==''){$error='Your request could not be submitted.';}
        elseif(mb_strlen($values['full_name'])<2||mb_strlen($values['full_name'])>190){$error='Enter your full name.';}
        elseif(mb_strlen($values['clinic_name'])<2||mb_strlen($values['clinic_name'])>190){$error='Enter your clinic or organization name.';}
        elseif(!filter_var($values['email'],FILTER_VALIDATE_EMAIL)){$error='Enter a valid business email address.';}
        elseif(mb_strlen($values['phone'])>80){$error='Enter a valid phone number.';}
        elseif($values['country']===''||mb_strlen($values['country'])>100){$error='Enter your country.';}
        elseif(!array_key_exists($values['team_size'],$teamOptions)){$error='Choose your team size.';}
        elseif(!array_key_exists($values['preferred_time'],$timeOptions)){$error='Choose a preferred time.';}
        elseif(!array_key_exists($values['timezone'],$timezoneOptions)){$error='Choose your timezone.';}
        elseif(empty($_POST['consent'])){$error='Please confirm that Clinivexa may contact you about this demo request.';}
        else{
            $dateTs=strtotime($values['preferred_date'].' 12:00:00');
            $today=strtotime(date('Y-m-d').' 00:00:00');
            $max=strtotime('+120 days',$today);
            if(!$dateTs||$dateTs<$today||$dateTs>$max){$error='Choose a preferred date within the next 120 days.';}
            elseif(mb_strlen($values['current_software'])>190||mb_strlen($values['message'])>3000){$error='Please shorten your message and try again.';}
            else{
                $_SESSION['consultation_attempts'][]=$now;
                try{
                    $q=$pdo->prepare('INSERT INTO consultation_requests(full_name,clinic_name,email,phone,country,team_size,preferred_date,preferred_time,timezone,current_software,message,plan_hint,language,status,ip_address,user_agent,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                    $q->execute([$values['full_name'],$values['clinic_name'],$values['email'],$values['phone']?:null,$values['country'],$values['team_size'],$values['preferred_date'],$values['preferred_time'],$values['timezone'],$values['current_software']?:null,$values['message']?:null,$planHint?:null,current_language(),'new',$ip,substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,500),date('Y-m-d H:i:s')]);
                    $requestId=(int)$pdo->lastInsertId();
                    send_consultation_request_emails($pdo,$requestId,$values+['language'=>current_language()]);
                    $success=true;
                }catch(Throwable $e){
                    error_log('Clinivexa consultation request failed: '.$e->getMessage());
                    $error='We could not save your request right now. Please email contact@clinivexa.com or call our toll-free number.';
                }
            }
        }
    }
    public_site_header('Book a Demo');
    $minDate=date('Y-m-d');$maxDate=date('Y-m-d',strtotime('+120 days'));
    ?>
<main class="consultation-page" id="main-content" tabindex="-1">
<section class="consultation-hero">
    <div class="marketing-container consultation-layout">
        <div class="consultation-copy">
            <span class="marketing-eyebrow">FREE 20-MINUTE CONSULTATION</span>
            <h1>See how Clinivexa can fit your clinic.</h1>
            <p>Tell us a little about your team and choose a preferred time. We’ll walk through the workflows that matter to you and answer your questions without a sales-pressure pitch.</p>
            <div class="consultation-benefits">
                <div><span>01</span><strong>See the platform</strong><p>Appointments, patient workflows, billing, clinical records, forms and more.</p></div>
                <div><span>02</span><strong>Talk about your clinic</strong><p>We focus the conversation on your team size, locations and daily workflow.</p></div>
                <div><span>03</span><strong>Get clear answers</strong><p>Pricing, setup, migration questions and the best Clinivexa plan for your clinic.</p></div>
            </div>
            <div class="consultation-trust"><strong>Prefer to call?</strong><a href="tel:+18332075611">+1 (833) 207-5611</a><span>U.S. & Canada toll-free</span></div>
        </div>
        <div class="consultation-form-wrap">
        <?php if($success):?>
            <section class="consultation-success">
                <span class="consultation-success-icon">✓</span>
                <span class="marketing-eyebrow">REQUEST RECEIVED</span>
                <h2>Your Clinivexa demo request is in.</h2>
                <p>We sent a confirmation to <strong><?=e($values['email'])?></strong>. Our team will confirm the requested time by email.</p>
                <div class="consultation-success-details"><span>Requested date<strong><?=e($values['preferred_date'])?></strong></span><span>Requested time<strong><?=e($timeOptions[$values['preferred_time']]??$values['preferred_time'])?></strong></span></div>
                <div class="consultation-confirmation-note">Your requested time is not final until a Clinivexa team member confirms it.</div>
                <div class="consultation-success-actions"><a class="btn primary" href="<?=url('home')?>">Back to Clinivexa</a><a class="btn" href="mailto:<?=e(platform_setting('contact_email','contact@clinivexa.com'))?>">Contact sales</a></div>
            </section>
        <?php else:?>
            <form class="consultation-form" method="post" action="<?=url('consultation')?>">
                <input type="hidden" name="csrf" value="<?=csrf_token()?>">
                <input type="hidden" name="plan_hint" value="<?=e($planHint)?>">
                <div class="consultation-form-head"><span>BOOK A DEMO</span><h2>Request your consultation</h2><p>Free · 20 minutes · No commitment</p></div>
                <?php if($error):?><div class="alert error"><?=e($error)?></div><?php endif;?>
                <div class="consultation-form-grid">
                    <label><span>Full name *</span><input name="full_name" autocomplete="name" maxlength="190" required value="<?=e($values['full_name'])?>" placeholder="Your name"></label>
                    <label><span>Clinic / organization *</span><input name="clinic_name" autocomplete="organization" maxlength="190" required value="<?=e($values['clinic_name'])?>" placeholder="Clinic name"></label>
                    <label><span>Business email *</span><input type="email" name="email" autocomplete="email" maxlength="190" required value="<?=e($values['email'])?>" placeholder="you@clinic.com"></label>
                    <label><span>Phone</span><input name="phone" autocomplete="tel" maxlength="80" value="<?=e($values['phone'])?>" placeholder="+1 555 000 0000"></label>
                    <label><span>Country *</span><input name="country" autocomplete="country-name" maxlength="100" required value="<?=e($values['country'])?>" placeholder="Canada, United States, Mexico..."></label>
                    <label><span>Team size *</span><select name="team_size" required><option value="">Choose team size</option><?php foreach($teamOptions as $value=>$label):?><option value="<?=e($value)?>" <?=$values['team_size']===$value?'selected':''?>><?=e($label)?></option><?php endforeach;?></select></label>
                </div>
                <div class="consultation-schedule-block">
                    <div><span class="consultation-step">PREFERRED TIME</span><h3>When would you like to talk?</h3><p>Choose a preferred time. We’ll confirm availability by email.</p></div>
                    <div class="consultation-form-grid consultation-schedule-grid">
                        <label><span>Date *</span><input type="date" name="preferred_date" min="<?=e($minDate)?>" max="<?=e($maxDate)?>" required value="<?=e($values['preferred_date'])?>"></label>
                        <label><span>Time *</span><select name="preferred_time" required><option value="">Choose a time</option><?php foreach($timeOptions as $value=>$label):?><option value="<?=e($value)?>" <?=$values['preferred_time']===$value?'selected':''?>><?=e($label)?></option><?php endforeach;?></select></label>
                        <label class="wide"><span>Timezone *</span><select name="timezone" required><option value="">Choose your timezone</option><?php foreach($timezoneOptions as $value=>$label):?><option value="<?=e($value)?>" <?=$values['timezone']===$value?'selected':''?>><?=e($label)?></option><?php endforeach;?></select></label>
                    </div>
                </div>
                <div class="consultation-form-grid consultation-extra-grid">
                    <label class="wide"><span>Current clinic software <small>Optional</small></span><input name="current_software" maxlength="190" value="<?=e($values['current_software'])?>" placeholder="What do you use today?"></label>
                    <label class="wide"><span>What would you like to discuss? <small>Optional</small></span><textarea name="message" maxlength="3000" rows="4" placeholder="Tell us what you want Clinivexa to help you improve."><?=e($values['message'])?></textarea></label>
                    <label class="consultation-consent wide"><input type="checkbox" name="consent" value="1" required <?=!empty($_POST['consent'])?'checked':''?>><span>I agree that Clinivexa may contact me about this demo request and I acknowledge the <a href="<?=url('privacy')?>" target="_blank">Privacy Policy</a>.</span></label>
                    <label class="consultation-honeypot" aria-hidden="true">Website<input name="website" tabindex="-1" autocomplete="off"></label>
                </div>
                <button class="btn primary consultation-submit" type="submit">Request my demo →</button>
                <p class="consultation-form-foot">No payment information is required. We use your details only to respond to this consultation request.</p>
            </form>
        <?php endif;?>
        </div>
    </div>
</section>
<section class="consultation-after">
    <div class="marketing-container consultation-after-grid">
        <div><span class="marketing-eyebrow">WHAT WE CAN COVER</span><h2>Use the 20 minutes for what matters most.</h2></div>
        <div class="consultation-topic-grid"><span>Online booking</span><span>Patient records</span><span>Forms & intake</span><span>E-signatures</span><span>Billing</span><span>Multi-location</span><span>Team permissions</span><span>Reporting</span></div>
    </div>
</section>
</main>
<?php public_site_footer();
}

function page_public_privacy(): void {
    public_site_header('Privacy');
    ?>
<main class="legal-page" id="main-content" tabindex="-1"><div class="legal-shell">
<span class="marketing-eyebrow">PRIVACY</span>
<h1>Privacy Policy</h1>
<p class="legal-lead">This policy explains how Clinivexa handles personal information when you visit our website, contact us, subscribe to our clinic software or use the platform.</p>
<p><strong>Last updated: November 3, 2026</strong></p>

<section><h2>Who we are and clinic information</h2>
<p>Clinivexa provides clinic-management software and operates from Canada. Clinics decide why they collect patient information and are responsible for their patient notices, permissions, records and legal obligations. Clinivexa hosts and processes clinic and patient information to provide the service and support the clinic.</p>
<p>Patients with questions about how a clinic uses their information should contact that clinic first. Clinivexa will work with the clinic on requests involving information held in its workspace.</p></section>

<section><h2>Information we handle</h2>
<p>Depending on how you use Clinivexa, this may include account and contact details; clinic settings and team information; appointments, patient records, forms and clinical documents entered by a clinic; subscription, invoice and payment-status information; messages sent to us; and technical or audit information used to operate and protect the service.</p></section>

<section><h2>How we use information</h2>
<p>We use information to provide and maintain clinic workspaces, manage accounts and subscriptions, respond to requests, support clinics, protect the service and meet applicable legal obligations. We use patient information in the clinic workspace to provide the software features requested by that clinic.</p></section>

<section><h2>Hosting, payments and service providers</h2>
<p>Clinivexa is hosted with OVHcloud in Montreal, Canada. Stripe processes subscription payments. Stripe may collect payment details directly under its own privacy practices; Clinivexa receives the billing and transaction information needed to manage subscriptions. See <a href="https://stripe.com/privacy" target="_blank" rel="noopener noreferrer">Stripe’s Privacy Policy</a>.</p>
<p>We may use service providers for functions such as email delivery, technical support and service security. They receive information only as needed to provide those services. Depending on the provider, information may be processed outside Quebec or Canada.</p></section>

<section><h2>Retention and deletion</h2>
<p>After a clinic cancels its subscription, Clinivexa schedules that clinic’s workspace and patient data for deletion from the active service within seven days. Clinics should export any records they need before cancellation. Clinivexa creates backups every two weeks and retains each backup for one month. Clinic or patient data may remain in a backup until that backup expires, even after the data has been removed from the active service. We may keep limited account, billing or security records when needed for legal, accounting or service-protection purposes.</p></section>

<section><h2>Security</h2>
<p>Clinivexa provides role-based access, separated clinic workspaces, audit history and protected document delivery to help clinics control access to sensitive information. Clinics are responsible for managing their users and permissions.</p></section>

<section><h2>Your privacy requests</h2>
<p>You may ask us about personal information associated with your Clinivexa account, or request access or correction, by contacting our privacy contact below. Requests about patient records should usually be sent to the clinic that manages those records. We will handle requests under applicable privacy laws.</p></section>

<section><h2>Contact our Privacy Officer</h2>
<p>For privacy questions or requests, contact the Clinivexa Privacy Officer at <a href="mailto:<?=e(platform_setting('support_email','support@clinivexa.com'))?>"><?=e(platform_setting('support_email','support@clinivexa.com'))?></a>.</p></section>

<a class="btn" href="<?=url('home')?>">Back to website</a>
</div></main>
<?php public_site_footer();
}

function page_public_terms(): void {
    public_site_header('Terms');
    ?>
<main class="legal-page" id="main-content" tabindex="-1"><div class="legal-shell">
<span class="marketing-eyebrow">TERMS</span>
<h1>Terms of Service</h1>
<p class="legal-lead">These Terms explain the rules for using Clinivexa’s clinic-management software and subscription service.</p>
<p><strong>Last updated: November 3, 2026</strong></p>

<section><h2>1. Accounts and authority</h2>
<p>The person creating a clinic account must be authorized to accept these Terms for that clinic. The clinic is responsible for its account, its authorized users, keeping account details current and protecting sign-in credentials. Tell us promptly if you suspect unauthorized account access.</p></section>

<section><h2>2. The service and clinic responsibilities</h2>
<p>Clinivexa provides software for clinic administration, including appointments, patient and clinical records, forms, billing and team workflows, subject to the selected plan and its limits. It does not provide medical advice or emergency services, or make clinical decisions. Clinics and their professionals remain responsible for patient care, clinical decisions, the accuracy of their records, user permissions, patient notices and compliance with laws that apply to their practice.</p></section>

<section><h2>3. Trial, plan and subscription charges</h2>
<p>The 30-day free trial begins after payment setup is completed. A payment method is required. Unless the subscription is cancelled before the trial ends, the selected plan will be charged automatically when the trial ends and will renew on the selected monthly or annual cycle until cancelled.</p>
<p>Clinivexa subscription prices are shown in U.S. dollars (USD). Annual plans are billed on the annual cycle selected at signup. A clinic’s operating currency is used for its patient invoices and financial reports; it does not change the USD currency of the Clinivexa subscription. Stripe processes subscription payments. Clinivexa does not store card numbers.</p></section>

<section><h2>4. Cancellation and refunds</h2>
<p>You may cancel through the billing controls available in your account or by contacting <a href="mailto:billing@clinivexa.com">billing@clinivexa.com</a>. Cancellation stops future renewals. Access continues through the current trial or paid subscription period unless the account is suspended or terminated for a reason described in these Terms.</p>
<p>Cancel before the trial ends to avoid the first subscription charge. Subscription charges already made are generally not refundable, except where a refund is required by law or agreed by Clinivexa in writing. Applicable statutory rights are not limited by these Terms.</p></section>

<section><h2>5. Clinic data</h2>
<p>The clinic retains its rights to the information it enters into Clinivexa. The clinic gives Clinivexa permission to host, process, display and back up that information as needed to provide and protect the service, following the <a href="<?=url('privacy')?>">Privacy Policy</a>.</p>
<p>After the subscription ends, clinic and patient data is scheduled for deletion from the active service within seven days. Backups are made every two weeks and each backup is retained for one month; information may remain in a backup until that copy expires. Clinics should export any records they need before their subscription ends.</p></section>

<section><h2>6. Acceptable use</h2>
<p>You and your users may not access accounts or information without authorization, disrupt or probe the service, upload malicious code, misuse another person’s information, or use Clinivexa in violation of applicable law. The clinic must ensure each user is authorized to access the clinic workspace and its patient information.</p></section>

<section><h2>7. Clinivexa software and changes</h2>
<p>Clinivexa and its software, branding and documentation belong to Clinivexa or its licensors. While the subscription is active, the clinic receives a limited, non-exclusive right for its authorized users to use the service for the clinic’s internal operations, subject to these Terms and the plan limits. The clinic may not copy, resell or attempt to reverse engineer the service except where applicable law permits.</p>
<p>We may update features and plan limits as the service develops. If we change subscription prices, the new price will apply no earlier than a future renewal, and the clinic may cancel before that renewal.</p></section>

<section><h2>8. Availability and suspension</h2>
<p>We work to operate and maintain Clinivexa, but do not promise uninterrupted or error-free availability. Maintenance, outages, third-party services or events outside our reasonable control may temporarily affect access. We may restrict or suspend access when reasonably necessary to address non-payment, security risks, suspected misuse or legal requirements. Where practical, we will provide notice and an opportunity to address the issue.</p></section>

<section><h2>9. Limits required by law</h2>
<p>Clinivexa is provided subject to the rights and protections that apply under law. Nothing in these Terms removes a right or liability that cannot legally be excluded or limited. These Terms do not limit any mandatory consumer protection rights that apply to you.</p></section>

<section><h2>10. Updates and contact</h2>
<p>We may update these Terms as the service or legal requirements change. We will post the current version here and update the date above. For billing questions, contact <a href="mailto:billing@clinivexa.com">billing@clinivexa.com</a>. For other support questions, contact <a href="mailto:support@clinivexa.com">support@clinivexa.com</a>.</p></section>

<a class="btn" href="<?=url('home')?>">Back to website</a>
</div></main>
<?php public_site_footer();
}

function page_forgot_password(PDO $pdo): void {
    if(auth_user())redirect(is_super_admin()?'saas_dashboard':'dashboard');$sent=false;$error='';
    if($_SERVER['REQUEST_METHOD']==='POST'){
        verify_csrf();$email=trim((string)($_POST['email']??''));
        if(!filter_var($email,FILTER_VALIDATE_EMAIL))$error='Enter a valid email address.';else{create_password_reset($pdo,$email,(string)($_SERVER['REMOTE_ADDR']??''));$sent=true;}
    }
    public_site_header('Forgot password');
    echo '<main class="auth-recovery-page" id="main-content" tabindex="-1"><section class="auth-recovery-card"><img class="brand-logo-full" src="assets/brand/clinivexa-logo-full.png" alt="Clinivexa"><span class="marketing-eyebrow">ACCOUNT RECOVERY</span><h1>Forgot your password?</h1>';
    if($sent)echo '<div class="alert success"><strong>Check your email.</strong> If an active Clinivexa account uses that address, a secure reset link has been sent.</div><a class="btn full" href="'.url('login').'">Return to login</a>';
    else{if($error)echo '<div class="alert error">'.e($error).'</div>';echo '<p>Enter the email address on your Clinivexa account. The reset link expires after 60 minutes.</p><form method="post"><input type="hidden" name="csrf" value="'.csrf_token().'"><label>Email address<input type="email" name="email" required autocomplete="email"></label><button class="btn primary full">Send reset link</button></form><a class="text-link recovery-back" href="'.url('login').'">Back to login</a>';}
    echo '</section></main>';public_site_footer();
}
function page_reset_password(PDO $pdo,string $token): void {
    if(auth_user())redirect(is_super_admin()?'saas_dashboard':'dashboard');$error='';$done=false;$row=null;$hash=$token!==''?hash('sha256',$token):'';
    if($hash!==''){try{$q=$pdo->prepare('SELECT prt.*,u.email FROM password_reset_tokens prt JOIN users u ON u.id=prt.user_id WHERE prt.token_hash=? AND prt.used_at IS NULL AND prt.expires_at>=NOW() AND u.active=1 LIMIT 1');$q->execute([$hash]);$row=$q->fetch();}catch(Throwable $e){}}
    if($_SERVER['REQUEST_METHOD']==='POST'){
        verify_csrf();$password=(string)($_POST['password']??'');$confirm=(string)($_POST['password_confirm']??'');
        if(!$row)$error='This password reset link is invalid or has expired.';elseif(strlen($password)<10)$error='Use at least 10 characters for the new password.';elseif($password!==$confirm)$error='The passwords do not match.';else{$now=date('Y-m-d H:i:s');$pdo->beginTransaction();try{$q=$pdo->prepare('SELECT id,user_id FROM password_reset_tokens WHERE id=? AND used_at IS NULL AND expires_at>=NOW() FOR UPDATE');$q->execute([$row['id']]);$locked=$q->fetch();if(!$locked)throw new RuntimeException('expired');$pdo->prepare('UPDATE users SET password=?,must_change_password=0 WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$locked['user_id']]);$pdo->prepare('UPDATE password_reset_tokens SET used_at=? WHERE id=?')->execute([$now,$locked['id']]);$pdo->prepare('UPDATE password_reset_tokens SET used_at=? WHERE user_id=? AND id<>? AND used_at IS NULL')->execute([$now,$locked['user_id'],$locked['id']]);$pdo->commit();$done=true;}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$error='This password reset link is invalid or has expired.';}}
    }
    public_site_header('Reset password');echo '<main class="auth-recovery-page" id="main-content" tabindex="-1"><section class="auth-recovery-card"><img class="brand-logo-full" src="assets/brand/clinivexa-logo-full.png" alt="Clinivexa"><span class="marketing-eyebrow">SECURE PASSWORD RESET</span><h1>Choose a new password</h1>';
    if($done)echo '<div class="alert success"><strong>Password updated.</strong> You can now sign in with your new password.</div><a class="btn primary full" href="'.url('login').'">Log in</a>';
    elseif(!$row)echo '<div class="alert error">This password reset link is invalid or has expired.</div><a class="btn full" href="'.url('forgot_password').'">Request a new link</a>';
    else{if($error)echo '<div class="alert error">'.e($error).'</div>';echo '<p>Use at least 10 characters. This reset link can only be used once.</p><form method="post"><input type="hidden" name="csrf" value="'.csrf_token().'"><label>New password<input type="password" name="password" minlength="10" required autocomplete="new-password"></label><label>Confirm new password<input type="password" name="password_confirm" minlength="10" required autocomplete="new-password"></label><button class="btn primary full">Update password</button></form>';}
    echo '</section></main>';public_site_footer();
}

function page_mfa_challenge(PDO $pdo): void {
    $pending=$_SESSION['mfa_pending']??null;
    if(!is_array($pending)||(int)($pending['started_at']??0)<time()-600){unset($_SESSION['mfa_pending']);redirect('login');}
    $uid=(int)($pending['user_id']??0);$error=''; $row=mfa_user_row($pdo,$uid);
    if(!$row||empty($row['enabled_at'])){unset($_SESSION['mfa_pending']);redirect('login');}
    if(!empty($row['locked_until'])&&strtotime((string)$row['locked_until'])>time())$error='Too many verification attempts. Please try again later.';
    elseif($_SERVER['REQUEST_METHOD']==='POST'){
        verify_csrf();$code=is_string($_POST['code']??null)?trim($_POST['code']):'';$ok=false;
        try{$secret=mfa_decrypt($row['secret_ciphertext']);if($secret&&mfa_verify_totp($secret,$code))$ok=true;elseif(mfa_complete_recovery($pdo,$uid,$code))$ok=true;}
        catch(Throwable $e){error_log('Clinivexa MFA challenge verification failed: '.$e->getMessage());}
        if($ok){$pdo->prepare('UPDATE user_mfa SET failed_attempts=0,locked_until=NULL,updated_at=? WHERE user_id=?')->execute([date('Y-m-d H:i:s'),$uid]);$q=$pdo->prepare('SELECT u.*,c.name clinic_name,c.status clinic_status,c.subscription_status,c.trial_ends_at,c.current_period_end FROM users u LEFT JOIN clinics c ON c.id=u.clinic_id WHERE u.id=? AND u.active=1');$q->execute([$uid]);$user=$q->fetch();
            if(!$user||(($user['role']??'')!=='super_admin'&&(($user['clinic_status']??'')!=='active'||!in_array(($user['subscription_status']??''),['trial','active','past_due'],true)))){unset($_SESSION['mfa_pending']);render_login('This account is suspended or inactive.');exit;}
            session_regenerate_id(true);unset($_SESSION['mfa_pending']);$chosenLang=(string)($_SESSION['language']??'');if(!empty($_SESSION['language_explicit'])&&array_key_exists($chosenLang,supported_languages())&&$chosenLang!==(string)($user['language']??'')){$pdo->prepare('UPDATE users SET language=? WHERE id=?')->execute([$chosenLang,$uid]);$user['language']=$chosenLang;}elseif(array_key_exists((string)($user['language']??''),supported_languages()))$_SESSION['language']=(string)$user['language'];$pdo->prepare('UPDATE users SET last_login_at=? WHERE id=?')->execute([date('Y-m-d H:i:s'),$uid]);unset($user['password']);$_SESSION['user']=$user;audit('login');audit('mfa_verified','user',$uid);if(!empty($user['must_change_password']))redirect('my_account');redirect(($user['role']??'')==='super_admin'?'saas_dashboard':'dashboard');
        }
        $pdo->prepare('UPDATE user_mfa SET locked_until=IF(failed_attempts+1>=5,DATE_ADD(NOW(),INTERVAL 15 MINUTE),locked_until),failed_attempts=failed_attempts+1,updated_at=? WHERE user_id=?')->execute([date('Y-m-d H:i:s'),$uid]);$error=((int)$row['failed_attempts']+1)>=5?'Too many verification attempts. Please try again in 15 minutes.':'The code is incorrect. Try again or use a recovery code.';
    }
    global $config;
    ?><!doctype html><html lang="<?=e(current_language())?>" dir="<?=e(language_dir())?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Verify your sign-in · <?=e($config['app_name'])?></title><link rel="stylesheet" href="assets/style.css"><link rel="stylesheet" href="assets/brand.css"><link rel="stylesheet" href="assets/premium.css"><link rel="stylesheet" href="assets/experience.css"></head><body class="login-body"><main class="login-page-shell"><section class="login-form-side"><form method="post" class="login-card"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><h1>Verify your sign-in</h1><p>Enter the 6-digit code from your authenticator app, or use one recovery code.</p><?php if($error):?><div class="alert error"><?=e($error)?></div><?php endif;?><label>Authenticator or recovery code<input name="code" inputmode="numeric" autocomplete="one-time-code" required autofocus></label><button class="btn primary full" type="submit">Verify and continue</button><a href="<?=e(url('login'))?>">Cancel and return to sign in</a></form></section></main></body></html><?php
}
function render_login(string $error): void { global $config; ?>
<!doctype html>
<html lang="<?=e(current_language())?>" dir="<?=e(language_dir())?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="theme-color" content="#0f1530">
<title>Log in · <?=e($config['app_name'])?></title><link rel="stylesheet" href="assets/login-page-professional.css?v=20261203-loginpro1"><link rel="stylesheet" href="assets/login-main-navigation.css?v=20261203-loginnav2">
<link rel="stylesheet" href="assets/style.css?v=20260901-public-large-type"><link rel="stylesheet" href="assets/brand.css"><link rel="stylesheet" href="assets/premium.css?v=20260901-register-purple-57"><link rel="icon" type="image/png" href="assets/brand/clinivexa-logo-icon.png">
<link rel="stylesheet" href="assets/professional.css?v=20261105-staff-schedule-fix"><script defer src="assets/professional.js?v=20261105-sidebar-scroll-restore"></script><link rel="stylesheet" href="assets/experience.css?v=20261201-mfa-account-clean"><noscript><style>@media(max-width:960px){body.app-body .sidebar{position:relative;width:100%;height:auto;transform:none!important}body.app-body .sidebar nav{max-height:45vh}body.app-body .mobile-menu,body.app-body .workspace-search,body.app-body .topbar-search,body.app-body .sidebar-close{display:none!important}}@media(max-width:1280px){body.marketing-body .marketing-nav{flex-wrap:wrap}body.marketing-body .marketing-links{display:flex;position:static;flex:0 0 100%;order:5;max-height:none;box-shadow:none}body.marketing-body .marketing-menu-btn{display:none}}</style></noscript><script defer src="assets/experience.js?v=20260910-80"></script></head>
<body class="login-body login-page-v11">
<div class="login-page-shell">
<header class="login-main-nav">
    <a class="login-nav-brand" href="<?=url('home')?>" aria-label="Clinivexa home"><img src="assets/brand/clinivexa-logo-full.png" alt="Clinivexa"></a>
    <button class="login-nav-toggle" type="button" aria-expanded="false" aria-controls="login-primary-menu"><span>Menu</span><i aria-hidden="true"><b></b><b></b></i></button>
    <nav class="login-primary-menu" id="login-primary-menu" aria-label="Main navigation">
        <a href="<?=url('home')?>#features">Features</a><a href="<?=url('home')?>#workflow">How it works</a><a href="<?=url('home')?>#pricing">Pricing</a><a href="<?=url('home')?>#international">International</a><a href="<?=url('contact')?>">Contact</a><a class="login-nav-demo" href="<?=url('consultation')?>">Book a Demo</a><a class="login-nav-current" href="<?=url('login')?>" aria-current="page">Log in</a><a class="login-nav-register" href="<?=url('register')?>">Create account</a>
    </nav>
    <div class="login-nav-language"><?php render_language_picker('public-language-picker'); ?></div>
</header>
<script>document.addEventListener('DOMContentLoaded',function(){const header=document.querySelector('.login-main-nav');const toggle=header&&header.querySelector('.login-nav-toggle');if(!header||!toggle)return;const closeMenu=function(){header.removeAttribute('data-menu-open');toggle.setAttribute('aria-expanded','false')};toggle.addEventListener('click',function(){const open=header.getAttribute('data-menu-open')!=='true';if(open){header.setAttribute('data-menu-open','true');toggle.setAttribute('aria-expanded','true')}else closeMenu()});document.addEventListener('click',function(event){if(!header.contains(event.target))closeMenu()});document.addEventListener('keydown',function(event){if(event.key==='Escape')closeMenu()})});</script>
    <section class="login-showcase">
        <a class="marketing-brand login-home-brand brand-image-link" href="<?=url('home')?>" aria-label="Clinivexa home"><img class="brand-logo-full login-brand-logo" src="assets/brand/clinivexa-logo-full.png" alt="Clinivexa — Smarter Clinics. Better Care."></a>
        <div class="login-showcase-copy">
            <span class="marketing-eyebrow light">SECURE WORKSPACE</span>
            <h1>A more connected clinic.<br>A calmer working day.</h1>
            <p>Your schedule, patients and team are ready when you are. Sign in to pick up where you left off.</p>
            <div class="login-benefits"><span>✓ Team permissions</span><span>✓ Private clinic workspace</span><span>✓ International currencies</span><span>✓ 7 interface languages</span></div>
        </div>
        <div class="login-showcase-footer"><span>Desktop</span><i></i><span>Tablet</span><i></i><span>Mobile web</span></div>
    </section>
    <section class="login-form-side">
        
        <form method="post" class="login-card login-card-v11">
            <input type="hidden" name="csrf" value="<?=csrf_token()?>">
            <div class="login-card-heading"><img class="login-mini-brand-icon" src="assets/brand/clinivexa-logo-icon.png" alt=""><div><h2>Welcome back</h2><p>Sign in with your personal Clinivexa account.</p></div></div>
            <?php if($error):?><div class="alert error"><?=e($error)?></div><?php endif;?>
            <label>Username or email<input type="text" name="login" autocomplete="username" required value="<?=e((string)($_POST['login']??''))?>" placeholder="you@clinic.com"></label>
            <label>Password<input type="password" name="password" autocomplete="current-password" required placeholder="Enter your password"></label><div class="login-forgot"><a href="<?=url('forgot_password')?>">Forgot password?</a></div>
            <button class="btn primary full login-submit">Log in securely</button>
            <p class="login-help">Clinic owners completing a new subscription must finish payment setup before their first login.</p><p class="login-register-note">New to Clinivexa? <a href="<?=url('register')?>">Create your clinic and start a 30-day trial</a>.</p>
        </form>
    </section>
</div>
<script defer src="assets/app.js?v=20260910-81"></script>
</body></html><?php }
function icon_svg(string $name, string $class = 'ui-icon'): string {
    $icons = [
        'dashboard'=>'<rect x="3" y="3" width="7" height="7" rx="2"/><rect x="14" y="3" width="7" height="5" rx="2"/><rect x="14" y="12" width="7" height="9" rx="2"/><rect x="3" y="14" width="7" height="7" rx="2"/>',
        'calendar'=>'<rect x="3" y="5" width="18" height="16" rx="3"/><path d="M16 3v4M8 3v4M3 10h18"/>',
        'globe'=>'<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 0 1 0 18M12 3a15 15 0 0 0 0 18"/>',
        'link'=>'<path d="M10 13a5 5 0 0 0 7.5.5l2-2a5 5 0 0 0-7-7l-1.2 1.2"/><path d="M14 11a5 5 0 0 0-7.5-.5l-2 2a5 5 0 0 0 7 7l1.2-1.2"/>',
        'document'=>'<path d="M6 2h8l4 4v16H6z"/><path d="M14 2v5h5M9 13h6M9 17h6"/>',
        'patients'=>'<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'professional'=>'<circle cx="12" cy="8" r="4"/><path d="M4 22v-2a8 8 0 0 1 16 0v2M12 14v8"/>',
        'services'=>'<path d="m12 2 3 7 7 3-7 3-3 7-3-7-7-3 7-3z"/>',
        'clinical'=>'<path d="M12 2v20M2 12h20"/><circle cx="12" cy="12" r="9"/>',
        'sales'=>'<path d="M4 3h16v18H4z"/><path d="M8 7h8M8 11h8M8 15h4"/>',
        'checkout'=>'<path d="M6 6h15l-2 8H8L6 3H3"/><circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/>',
        'packages'=>'<path d="M21 16V8l-9-5-9 5v8l9 5z"/><path d="m3.3 7 8.7 5 8.7-5M12 22V12"/>',
        'financial'=>'<path d="M4 19V9M10 19V5M16 19v-7M22 19V2"/><path d="M2 22h22"/>',
        'location'=>'<path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0z"/><circle cx="12" cy="10" r="3"/>',
        'phone'=>'<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.79 19.79 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.12.9.33 1.78.62 2.63a2 2 0 0 1-.45 2.11L8 9.73a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.85.29 1.73.5 2.63.62A2 2 0 0 1 22 16.92z"/>',
        'mail'=>'<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
        'room'=>'<path d="M3 21V3h14v18M7 21v-5h6v5M17 9h4v12"/>',
        'schedule'=>'<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'bell'=>'<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>',
        'clinic'=>'<path d="M4 21V5h16v16M9 5V2h6v3M9 9h2M13 9h2M9 13h2M13 13h2M10 21v-4h4v4"/>',
        'subscription'=>'<path d="M20 7h-9M14 3l-4 4 4 4M4 17h9M10 13l4 4-4 4"/>',
        'users'=>'<circle cx="9" cy="7" r="4"/><path d="M2 21v-2a7 7 0 0 1 14 0v2M17 11h5M19.5 8.5v5"/>',
        'shield'=>'<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>',
        'audit'=>'<path d="M4 4h16v16H4z"/><path d="M8 9h8M8 13h8M8 17h5"/>',
        'settings'=>'<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .34 1.88l.06.06-2.83 2.83-.06-.06A1.7 1.7 0 0 0 15 19.4a1.7 1.7 0 0 0-1 .6 1.7 1.7 0 0 0-.4 1.1V21h-4v-.1A1.7 1.7 0 0 0 8.6 19.4a1.7 1.7 0 0 0-1.88.34l-.06.06-2.83-2.83.06-.06A1.7 1.7 0 0 0 4.6 15a1.7 1.7 0 0 0-.6-1 1.7 1.7 0 0 0-1.1-.4H3v-4h.1A1.7 1.7 0 0 0 4.6 8.6a1.7 1.7 0 0 0-.34-1.88l-.06-.06 2.83-2.83.06.06A1.7 1.7 0 0 0 9 4.6a1.7 1.7 0 0 0 1-.6 1.7 1.7 0 0 0 .4-1.1V3h4v.1A1.7 1.7 0 0 0 15.4 4.6a1.7 1.7 0 0 0 1.88-.34l.06-.06 2.83 2.83-.06.06A1.7 1.7 0 0 0 19.4 9c.4.3.75.65 1 1 .25.34.4.75.4 1.1V11h.2v2h-.2v.1c0 .35-.15.76-.4 1.1-.25.35-.6.7-1 1z"/>',
        'card'=>'<rect x="2" y="5" width="20" height="14" rx="3"/><path d="M2 10h20M6 15h4"/>',
        'building'=>'<path d="M3 21h18M5 21V7l7-4 7 4v14M9 10h2M13 10h2M9 14h2M13 14h2"/>',
        'trend'=>'<path d="m3 17 6-6 4 4 8-9"/><path d="M15 6h6v6"/>',
        'alert'=>'<path d="M12 3 2 21h20L12 3z"/><path d="M12 9v5M12 18h.01"/>',
        'check'=>'<path d="m5 12 4 4L19 6"/>',
        'money'=>'<circle cx="12" cy="12" r="9"/><path d="M16 8h-5a2 2 0 0 0 0 4h2a2 2 0 0 1 0 4H8M12 6v12"/>',
        'arrow'=>'<path d="M5 12h14M13 6l6 6-6 6"/>',
        'search'=>'<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>',
    ];
    $body = $icons[$name] ?? $icons['dashboard'];
    return '<svg class="'.e($class).'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$body.'</svg>';
}
function render_header(string $page): void {
    $u=auth_user(); $flash=take_flash(); $groups=workspace_navigation();
    $parent=workspace_parent_page($page); $currentPageLabel=workspace_page_label($page); $currentGroup='Workspace';
    foreach($groups as $group=>$links) foreach($links as $link) {
        if($parent===$link[0]) { $currentGroup=$group; }
    }
    $scope=is_super_admin()?'platform':'clinic';
    ?>
<!doctype html>
<html lang="<?=e(current_language())?>" dir="<?=e(language_dir())?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
    <meta name="theme-color" content="#211a38">
    <title><?=e($currentPageLabel)?> · Clinivexa</title>
    <link rel="stylesheet" href="assets/style.css?v=20260901-public-large-type">
    <link rel="stylesheet" href="assets/brand.css?v=20260831-4">
    <link rel="stylesheet" href="assets/premium.css?v=20260902-public-premium-63">
    <link rel="stylesheet" href="assets/dashboard-2026.css?v=20260831-4">
    <link rel="stylesheet" href="assets/professional.css?v=20261105-staff-schedule-fix">
    <link rel="icon" type="image/png" href="assets/brand/clinivexa-logo-icon.png">
    <script defer src="assets/professional.js?v=20261105-sidebar-scroll-restore"></script>
<link rel="stylesheet" href="assets/experience.css?v=20261201-mfa-account-clean"><noscript><style>@media(max-width:960px){body.app-body .sidebar{position:relative;width:100%;height:auto;transform:none!important}body.app-body .sidebar nav{max-height:45vh}body.app-body .mobile-menu,body.app-body .workspace-search,body.app-body .topbar-search,body.app-body .sidebar-close{display:none!important}}@media(max-width:1280px){body.marketing-body .marketing-nav{flex-wrap:wrap}body.marketing-body .marketing-links{display:flex;position:static;flex:0 0 100%;order:5;max-height:none;box-shadow:none}body.marketing-body .marketing-menu-btn{display:none}}</style></noscript><script defer src="assets/experience.js?v=20260910-80"></script>    <link rel="stylesheet" href="assets/patient-record-layout-fix.css?v=20261203-2">
</head>
<body class="app-body page-<?=e($page)?>" data-page="<?=e($page)?>" data-nav-scope="<?=e($scope)?>">
<a class="skip-link" href="#main-content">Skip to content</a>
<div class="sidebar-backdrop" data-close-navigation></div>
<div class="app-shell">
    <aside class="sidebar" id="workspace-navigation" aria-label="Workspace navigation">
        <a class="brand dashboard-brand" href="<?=url(is_super_admin()?'saas_dashboard':'dashboard')?>" aria-label="Clinivexa dashboard">
            <span class="dashboard-brand-mark"><img class="brand-logo-icon dashboard-brand-icon" src="assets/brand/clinivexa-logo-icon.png" alt=""></span>
            <span class="brand-copy"><b>Clinivexa</b><small><?=is_super_admin()?'Platform administration':'Clinic operations'?></small></span>
        </a>
        <button class="sidebar-close icon-btn" type="button" data-close-navigation aria-label="Close navigation">×</button>
        <button type="button" class="workspace-search" data-open-command aria-haspopup="dialog" aria-controls="workspace-command">
            <?=icon_svg('search')?><span>Find a page</span><kbd data-command-shortcut>Ctrl K</kbd>
        </button>
        <nav aria-label="Main navigation">
            <?php foreach($groups as $group=>$links): $isActive=in_array($parent,array_column($links,0),true); ?>
                <?php if($group==='Overview'): ?>
                    <div class="nav-primary"><?php foreach($links as $link) workspace_nav_link($link,$parent); ?></div>
                <?php else: ?>
                    <details class="nav-section" data-nav-group="<?=e($group)?>" open <?=$isActive?'data-active-group':''?>>
                        <summary><span><?=e($group)?></span><svg viewBox="0 0 20 20" aria-hidden="true"><path d="m7 4 6 6-6 6"/></svg></summary>
                        <div class="nav-section-links"><?php foreach($links as $link) workspace_nav_link($link,$parent); ?></div>
                    </details>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-foot">
            <?php render_language_picker('sidebar-language'); ?>
            <a class="sidebar-user" href="<?=url('my_account')?>" <?=$page==='my_account'?'aria-current="page"':''?> aria-label="My Account">
                <span class="topbar-avatar" data-i18n-skip><?=e(initials($u['name']))?></span>
                <span><b data-i18n-skip><?=e($u['name'])?></b><small><?=e(ucwords(str_replace('_',' ',$u['role'])))?></small></span>
                <?=icon_svg('settings')?>
            </a>
            <form method="post" action="<?=e(url('logout'))?>" class="sidebar-signout-form">
                <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
                <button class="sidebar-signout" type="submit">Sign Out</button>
            </form>
        </div>
    </aside>
    <main>
        <header class="topbar">
            <button class="mobile-menu" type="button" data-toggle-navigation aria-label="Open navigation" aria-controls="workspace-navigation" aria-expanded="false"><span></span><span></span><span></span></button>
            <div class="topbar-context"><strong data-i18n-skip><?=e($u['clinic_name'] ?? 'Clinivexa')?></strong><span><?=e($currentGroup)?> / <?=e($currentPageLabel)?></span></div>
            <div class="topbar-actions">
                <?php $quickActions=workspace_quick_actions(); if($quickActions): ?>
                <details class="quick-create"><summary class="btn primary"><span aria-hidden="true">+</span><span>Create</span></summary><div class="quick-create-menu"><?php foreach($quickActions as $item): ?><a href="<?=e(url($item[0]))?>"><?=icon_svg($item[2])?><span><?=e($item[1])?></span></a><?php endforeach; ?></div></details>
                <?php endif; ?>
                <span class="workspace-date" data-local-date="<?=date('Y-m-d')?>"><?=date('M j, Y')?></span>
                <button type="button" class="icon-btn topbar-search" data-open-command aria-label="Find a page" aria-haspopup="dialog" aria-controls="workspace-command"><?=icon_svg('search')?></button>
                <?php render_language_picker('workspace-language'); ?>
                <?php if(!is_super_admin() && has_permission('notifications.view')): ?><a class="icon-btn" href="<?=url('notifications')?>" aria-label="Notifications"><?=icon_svg('bell')?></a><?php endif; ?>
                <a class="topbar-user" href="<?=url('my_account')?>" aria-label="My Account"><span class="topbar-avatar" data-i18n-skip><?=e(initials($u['name']))?></span></a>
            </div>
        </header>
        <section class="content" id="main-content" tabindex="-1">
            <?php workspace_breadcrumbs($page); ?>
            <?php if($flash): ?><div class="alert <?=e($flash['type'])?>" role="<?=$flash['type']==='error'?'alert':'status'?>"><?=e($flash['message'])?></div><?php endif; ?>
<?php }
function render_footer(): void { ?>
        </section>
        <footer class="workspace-footer"><span>Clinivexa <span class="footer-separator">/</span> <?=e(workspace_page_label((string)($_GET['page']??'dashboard')))?></span><div><a href="<?=url('home')?>">Website</a><a href="<?=url('my_account')?>">My Account</a></div></footer>
    </main>
</div>
<dialog class="command-dialog" id="workspace-command" aria-labelledby="command-title">
    <div class="command-heading"><div><h2 id="command-title">Find a page</h2><p>Search your workspace navigation.</p></div><button type="button" class="icon-btn" data-close-command aria-label="Close">×</button></div>
    <label class="command-input-label"><span class="sr-only">Search pages</span><?=icon_svg('search')?><input type="search" data-command-query placeholder="Appointments, patients, settings…" autocomplete="off" spellcheck="false"></label>
    <nav class="command-results" aria-label="Search results" data-command-results></nav>
    <p class="command-empty" data-command-empty hidden>No matching pages. Try another word.</p>
    <div class="command-footer"><span>↑ ↓ <span>Navigate</span></span><span><kbd>Enter</kbd> <span>Open</span></span><span><kbd>Esc</kbd> <span>Close</span></span></div>
</dialog>
<script defer src="assets/app.js?v=20260910-81"></script>
</body></html><?php }
function field(string $label, string $name, ?string $value = '', string $type = 'text', bool $required = false, string $step = ''): void {
    echo '<label><span>'.e($label).($required?'<span class="field-required" aria-hidden="true"> *</span>':'').'</span><input type="'.e($type).'" name="'.e($name).'" value="'.e($value).'" '.($required?'required':'').' '.($step!==''?'step="'.e($step).'"':'').'></label>';
}
function textarea_field(string $label, string $name, ?string $value = '', string $class = ''): void {
    echo '<label class="'.e($class).'">'.e($label).'<textarea name="'.e($name).'">'.e($value).'</textarea></label>';
}
function select_field(string $label, string $name, ?string $value, array $options, bool $required = false): void {
    echo '<label><span>'.e($label).($required?'<span class="field-required" aria-hidden="true"> *</span>':'').'</span><select name="'.e($name).'" '.($required?'required':'').'>';
    foreach ($options as $key => $text) {
        echo '<option value="'.e((string)$key).'" '.((string)$key === (string)$value ? 'selected' : '').'>'.e((string)$text).'</option>';
    }
    echo '</select></label>';
}
function select_rows(string $label, string $name, mixed $value, array $rows, bool $required = false, bool $showDuration = false): void {
    echo '<label><span>'.e($label).($required?'<span class="field-required" aria-hidden="true"> *</span>':'').'</span><select name="'.e($name).'" '.($required?'required':'').'><option value="">Select</option>';
    foreach ($rows as $row) {
        $text = (string)($row['name'] ?? '');
        if ($showDuration && isset($row['duration_minutes'])) $text .= ' ('.(int)$row['duration_minutes'].' min)';
        echo '<option value="'.e((string)($row['id'] ?? '')).'" '.((string)($row['id'] ?? '') === (string)$value ? 'selected' : '').'>'.e($text).'</option>';
    }
    echo '</select></label>';
}
function initials(string $name): string {
    $parts = preg_split('/\\s+/', trim($name)) ?: [];
    $first = $parts[0] ?? '';
    $last = $parts ? (string)end($parts) : '';
    return strtoupper(substr($first, 0, 1).substr($last, 0, 1));
}
function get_patient(PDO $pdo, int $id): array {
    $stmt = $pdo->prepare('SELECT * FROM patients WHERE id=? AND clinic_id=?');
    $stmt->execute([$id, clinic_id()]);
    $patient = $stmt->fetch();
    if (!$patient) {
        echo '<div class="card empty">Patient not found.</div>';
        render_footer();
        exit;
    }
    return $patient;
}
function page_dashboard(PDO $pdo): void {
    $cid=clinic_id();$today=date('Y-m-d');$currency=clinic_currency();$financialAllowed=has_permission('financial.view');$appointmentAllowed=has_permission('appointments.view');$patientAllowed=has_permission('patients.view');$professionalAllowed=has_permission('professionals.view');
    $total=0;$confirmed=0;if($appointmentAllowed){$stmt=$pdo->prepare('SELECT COUNT(*) FROM appointments WHERE clinic_id=? AND date(starts_at)=?');$stmt->execute([$cid,$today]);$total=(int)$stmt->fetchColumn();
    $stmt=$pdo->prepare("SELECT COUNT(*) FROM appointments WHERE clinic_id=? AND date(starts_at)=? AND status='confirmed'");$stmt->execute([$cid,$today]);$confirmed=(int)$stmt->fetchColumn();}
    $patients=$patientAllowed?(int)$pdo->query('SELECT COUNT(*) FROM patients WHERE clinic_id='.$cid)->fetchColumn():0;$pros=$professionalAllowed?(int)$pdo->query('SELECT COUNT(*) FROM professionals WHERE clinic_id='.$cid.' AND active=1')->fetchColumn():0;$servicesCount=(int)$pdo->query('SELECT COUNT(*) FROM services WHERE clinic_id='.$cid.' AND active=1')->fetchColumn();$locationsCount=0;try{$locationsCount=(int)$pdo->query('SELECT COUNT(*) FROM locations WHERE clinic_id='.$cid.' AND active=1')->fetchColumn();}catch(Throwable $e){}
    $apps=[];if($appointmentAllowed){$stmt=$pdo->prepare("SELECT a.*,CONCAT(p.first_name,' ',p.last_name) patient,pr.name professional,s.name service,s.price FROM appointments a JOIN patients p ON p.id=a.patient_id AND p.clinic_id=a.clinic_id JOIN professionals pr ON pr.id=a.professional_id AND pr.clinic_id=a.clinic_id JOIN services s ON s.id=a.service_id AND s.clinic_id=a.clinic_id WHERE a.clinic_id=? AND date(a.starts_at)=? ORDER BY a.starts_at");$stmt->execute([$cid,$today]);$apps=$stmt->fetchAll();}
    $pendingToday=count(array_filter($apps,fn($a)=>($a['status']??'')==='pending'));$arrivedToday=count(array_filter($apps,fn($a)=>in_array(($a['status']??''),['arrived','in_consultation'],true)));$noShowToday=count(array_filter($apps,fn($a)=>($a['status']??'')==='no_show'));
    $appointmentDetailAllowed=has_permission('appointments.manage');$paymentsToday=0.0;$outstanding=0.0;if($financialAllowed){try{$q=$pdo->prepare("SELECT COALESCE(SUM(p.amount),0) FROM payments p JOIN sales s ON s.id=p.sale_id AND s.clinic_id=p.clinic_id WHERE p.clinic_id=? AND p.status='completed' AND s.currency=? AND DATE(p.created_at)=?");$q->execute([$cid,$currency,$today]);$paymentsToday=(float)$q->fetchColumn();$q=$pdo->prepare("SELECT COALESCE(SUM(GREATEST(s.total-COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.sale_id=s.id AND p.clinic_id=s.clinic_id AND p.status='completed'),0)+COALESCE((SELECT SUM(r.amount) FROM refunds r JOIN payments rp ON rp.id=r.payment_id AND rp.clinic_id=r.clinic_id AND rp.clinic_id=s.clinic_id WHERE rp.sale_id=s.id AND r.clinic_id=s.clinic_id),0),0)),0) FROM sales s WHERE s.clinic_id=? AND s.currency=? AND s.status NOT IN ('void','cancelled')");$q->execute([$cid,$currency]);$outstanding=(float)$q->fetchColumn();}catch(Throwable $e){}}
    $actions='';if(has_permission('patients.manage'))$actions.='<a class="btn" href="'.url('patient_form').'">+ New patient</a>';if(has_permission('appointments.manage'))$actions.='<a class="btn primary" href="'.url('appointment_form').'">+ New appointment</a>';
    echo '<div class="page-title dashboard-heading"><div><span class="eyebrow">TODAY\'S OPERATIONS</span><h1>Clinic overview</h1><p>'.e(date('l, F j')).' · Everything that needs your attention in one place.</p></div>'.($actions?'<div class="page-actions">'.$actions.'</div>':'').'</div>';
    $setupHtml='';
    if(is_owner()){
        ob_start();
        $clinic=current_clinic()?:[];
        $activeUsers=0;$assignedPros=0;$scheduledPros=0;$roomsCount=0;$bookingConfigured=false;$testBookingCount=0;
        try{$activeUsers=(int)$pdo->query('SELECT COUNT(*) FROM users WHERE clinic_id='.$cid.' AND active=1')->fetchColumn();}catch(Throwable $e){}
        try{$q=$pdo->prepare("SELECT COUNT(*) FROM professionals p WHERE p.clinic_id=? AND p.active=1 AND EXISTS(SELECT 1 FROM professional_services ps WHERE ps.clinic_id=p.clinic_id AND ps.professional_id=p.id) AND EXISTS(SELECT 1 FROM professional_locations pl WHERE pl.clinic_id=p.clinic_id AND pl.professional_id=p.id)");$q->execute([$cid]);$assignedPros=(int)$q->fetchColumn();}catch(Throwable $e){}
        try{$q=$pdo->prepare("SELECT COUNT(*) FROM professionals p WHERE p.clinic_id=? AND p.active=1 AND EXISTS(SELECT 1 FROM staff_schedules ss WHERE ss.clinic_id=p.clinic_id AND ss.professional_id=p.id)");$q->execute([$cid]);$scheduledPros=(int)$q->fetchColumn();}catch(Throwable $e){}
        try{$roomsCount=(int)$pdo->query('SELECT COUNT(*) FROM rooms WHERE clinic_id='.$cid.' AND active=1')->fetchColumn();}catch(Throwable $e){}
        try{$q=$pdo->prepare('SELECT COUNT(*) FROM saas_settings WHERE setting_key=?');$q->execute(['clinic_'.$cid.'_online_booking_interval']);$bookingConfigured=(int)$q->fetchColumn()>0;}catch(Throwable $e){}
        try{$q=$pdo->prepare("SELECT COUNT(*) FROM appointments WHERE clinic_id=? AND notes LIKE 'Online booking request%'");$q->execute([$cid]);$testBookingCount=(int)$q->fetchColumn();}catch(Throwable $e){}
        $clinicConfigured=trim((string)($clinic['name']??''))!==''&&trim((string)($clinic['email']??''))!==''&&trim((string)($clinic['country_code']??''))!==''&&trim((string)($clinic['currency']??''))!==''&&trim((string)($clinic['timezone']??''))!=='';
        $setupSteps=[
            [1,'Clinic Settings','Complete clinic identity & localization',url('clinic_settings'),$clinicConfigured,'clinic','required'],
            [2,'Locations','Add your first branch',url('locations'),$locationsCount>0,'location','required'],
            [3,'Services','Create bookable services',url('services'),$servicesCount>0,'services','required'],
            [4,'User Accounts','Create staff logins',url('users'),$activeUsers>0,'users','required'],
            [5,'Professionals','Add provider profiles',url('professionals'),$pros>0,'professional','required'],
            [6,'Professional Assignments','Assign services & locations',url('professionals'),$pros>0&&$assignedPros===$pros,'services','required'],
            [7,'Staff Schedule','Set working hours & breaks',url('staff_schedule'),$pros>0&&$scheduledPros===$pros,'schedule','required'],
            [8,'Rooms & Equipment','Optional resources',url('rooms'),$roomsCount>0,'room','optional'],
            [9,'Online Booking','Configure booking rules',url('online_booking'),$bookingConfigured,'globe','required'],
            [10,'Patients & Test Booking','Create/import a patient and test the workflow',url('online_booking'),$testBookingCount>0,'calendar','required'],
        ];
        $requiredTotal=0;$requiredDone=0;foreach($setupSteps as $st){if($st[6]==='required'){$requiredTotal++;if($st[4])$requiredDone++;}}
        if($requiredDone<$requiredTotal){
            echo '<details class="setup-disclosure"><summary>'.icon_svg('clinic').'<span class="setup-summary-copy"><strong>Clinic setup</strong><small>Complete the essentials for your first booking.</small></span><span class="setup-summary-count"><progress max="'.$requiredTotal.'" value="'.$requiredDone.'" aria-label="Setup progress"></progress><span>'.$requiredDone.' / '.$requiredTotal.'</span></span><span class="setup-chevron" aria-hidden="true">›</span></summary><div class="setup-progress-steps setup-guide-steps">';
            foreach($setupSteps as $step){$done=(bool)$step[4];$optional=$step[6]==='optional';$state=$optional?($done?'Complete':'Optional'):($done?'Complete':'Open setup');$class=$done?'is-complete':($optional?'is-optional':'');echo '<a class="'.$class.'" href="'.e($step[3]).'"><b class="setup-step-number">'.$step[0].'</b>'.icon_svg($step[5]).'<span><strong>'.e($step[1]).'</strong><small>'.e($step[2]).'</small></span><em>'.e($state).'</em></a>';}
            echo '</div></details>';
        }else{
            echo '<section class="setup-complete-bar"><span>'.icon_svg('check').'</span><div><strong>Core clinic setup complete</strong><small>Booking essentials are ready. Review your availability before sharing your link.</small></div><a class="btn small" href="'.url('online_booking').'">Review Online Booking</a></section>';
        }
        $setupHtml=(string)ob_get_clean();
    }
    $cards=[];
    if($appointmentAllowed){$cards[]=['Appointments today',$total,'calendar','Scheduled for today'];$cards[]=['Confirmed',$confirmed,'check',$pendingToday.' still pending'];}
    if($patientAllowed)$cards[]=['Patients',$patients,'patients','Total patient records'];
    if($professionalAllowed)$cards[]=['Professionals',$pros,'professional','Active care team'];
    if($financialAllowed){$cards[]=['Payments today',money($paymentsToday,$currency),'money','Recorded in '.$currency];$cards[]=['Outstanding',money($outstanding,$currency),'alert','Open patient balances'];}
    elseif($appointmentAllowed){$cards[]=['Arrived / in care',$arrivedToday,'clinical','Current patient flow'];$cards[]=['No-shows',$noShowToday,'alert','Recorded today'];}
    echo '<div class="dashboard-kpi-grid">';foreach($cards as $c)echo '<article class="dashboard-kpi kpi-'.e($c[2]).'"><span class="kpi-icon">'.icon_svg($c[2]).'</span><div><small>'.e($c[0]).'</small><strong>'.$c[1].'</strong><em>'.e($c[3]).'</em></div></article>';echo '</div>';
    echo $setupHtml;
    if(!$appointmentAllowed){
        echo '<section class="card"><div class="card-head"><div><span class="card-kicker">WORKSPACE</span><h2>Your tools</h2><p>Open the part of the clinic you need to work on.</p></div></div><div class="workspace-module-grid">';
        foreach(workspace_navigation() as $links)foreach($links as $item){if($item[0]==='dashboard')continue;echo '<a href="'.e(url($item[0])).'">'.icon_svg($item[2]).'<strong>'.e($item[1]).'</strong>'.icon_svg('arrow').'</a>';}
        echo '</div></section>';return;
    }

    echo '<div class="dashboard-main-grid"><section class="card schedule-card"><div class="card-head"><div><span class="card-kicker">TODAY’S SCHEDULE</span><h2>Today’s appointments</h2><p>'.count($apps).' appointment'.(count($apps)===1?'':'s').' · '.$arrivedToday.' currently arrived/in consultation</p></div><a class="text-link" href="'.url('appointments').'">Open schedule '.icon_svg('arrow','inline-icon').'</a></div>';
    if(!$apps)echo '<div class="empty-state premium-empty"><span>'.icon_svg('calendar','empty-icon').'</span><strong>Your schedule is clear</strong><p>No appointments are booked for today.</p>'.(has_permission('appointments.manage')?'<a class="btn primary" href="'.url('appointment_form').'">Create appointment</a>':'').'</div>';else foreach(array_slice($apps,0,8) as $a)echo '<a class="timeline-item premium-timeline" href="'.($appointmentDetailAllowed?url('appointment_form',['id'=>$a['id']]):url('appointments',['date'=>date('Y-m-d',strtotime($a['starts_at']))])).'"><time>'.format_time_local($a['starts_at']).'<small>'.format_time_local($a['ends_at']).'</small></time><span class="timeline-avatar">'.e(initials($a['patient'])).'</span><div><strong>'.e($a['patient']).'</strong><span>'.e($a['service']).' · '.e($a['professional']).'</span></div>'.status_badge($a['status']).'</a>';
    $attention='<a href="'.url('appointments').'"><span class="attention-icon warn">'.icon_svg('alert').'</span><div><strong>'.$pendingToday.' pending confirmation'.($pendingToday===1?'':'s').'</strong><small>'.($pendingToday?'Confirm or reschedule before arrival.':'All appointments are handled.').'</small></div></a>';
    if($financialAllowed)$attention.='<a href="'.url('financial').'"><span class="attention-icon info">'.icon_svg('money').'</span><div><strong>'.money($outstanding,$currency).' outstanding</strong><small>Review open balances and recent payments.</small></div></a>';
    $attention.='<a href="'.url('appointments').'"><span class="attention-icon '.($noShowToday?'danger':'success').'">'.icon_svg($noShowToday?'alert':'check').'</span><div><strong>'.$noShowToday.' no-show'.($noShowToday===1?'':'s').' today</strong><small>'.($noShowToday?'Follow up or update patient notes.':'No no-shows recorded today.').'</small></div></a>';
    $quick='';if(has_permission('appointments.manage'))$quick.='<a href="'.url('appointment_form').'">'.icon_svg('calendar').'<span><strong>Appointment</strong><small>Book a visit</small></span></a>';if(has_permission('patients.manage'))$quick.='<a href="'.url('patient_form').'">'.icon_svg('patients').'<span><strong>Patient</strong><small>Add a record</small></span></a>';if(has_permission('sales.manage'))$quick.='<a href="'.url('checkout').'">'.icon_svg('checkout').'<span><strong>Checkout</strong><small>Create a sale</small></span></a>';if(has_permission('booking_links.view'))$quick.='<a href="'.url('online_booking').'">'.icon_svg('globe').'<span><strong>Online Booking</strong><small>Share your booking page</small></span></a>';
    echo '</section><aside class="dashboard-side"><section class="card attention-card"><div class="card-head"><div><span class="card-kicker">ATTENTION</span><h2>Needs action</h2><p>Operational items worth checking.</p></div></div><div class="attention-list">'.$attention.'</div></section>'.($quick?'<section class="card quick-card"><div class="card-head"><div><span class="card-kicker">QUICK ACTIONS</span><h2>Quick actions</h2></div></div><div class="quick-action-grid">'.$quick.'</div></section>':'').'</aside></div>';
}
function page_patients(PDO $pdo): void {
    $q=trim((string)($_GET['q']??''));
    $canClinical=has_permission('clinical.view'); $canEditPatient=has_permission('patients.manage');
    $where=' WHERE clinic_id=?'; $params=[clinic_id()];
    if($q!=='') { $where.=' AND (first_name LIKE ? OR last_name LIKE ? OR email LIKE ? OR phone LIKE ?)'; $like='%'.$q.'%'; $params=array_merge($params,[$like,$like,$like,$like]); }
    $count=$pdo->prepare('SELECT COUNT(*) FROM patients'.$where); $count->execute($params); $total=(int)$count->fetchColumn();
    $pageSize=25; $pages=max(1,(int)ceil($total/$pageSize));
    $current=max(1,min($pages,(int)($_GET['p']??1))); $offset=($current-1)*$pageSize;
    $stmt=$pdo->prepare('SELECT * FROM patients'.$where.' ORDER BY last_name,first_name,id LIMIT '.$pageSize.' OFFSET '.$offset);
    $stmt->execute($params); $rows=$stmt->fetchAll();
    echo '<div class="page-title"><div><span class="eyebrow">PATIENT DIRECTORY</span><h1>Patients</h1><p>Search contact details, clinical alerts and patient records.</p></div>'.($canEditPatient?'<a class="btn primary" href="'.url('patient_form').'">+ New patient</a>':'').'</div>';
    echo '<div class="directory-summary"><span><strong>'.$total.'</strong> <span>Results</span></span><span>Clinical alerts stay visible at a glance</span></div>';
    echo '<div class="card patient-directory-card"><form class="toolbar patient-search" method="get" role="search"><input type="hidden" name="page" value="patients"><div class="search-field">'.icon_svg('search').'<input type="search" name="q" aria-label="Search name, email or phone" placeholder="Search name, email or phone" value="'.e($q).'"></div><button class="btn" type="submit">Search</button>'.($q!==''?'<a class="btn" href="'.url('patients').'">Clear</a>':'').'</form>';
    echo '<div class="table-wrap"><table class="patient-table" role="table"><caption class="sr-only">Patient directory</caption><thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader">Patient</th><th scope="col" role="columnheader">Contact</th><th scope="col" role="columnheader">Date of birth</th><th scope="col" role="columnheader">Clinical alert</th><th scope="col" role="columnheader"><span class="sr-only">Actions</span></th></tr></thead><tbody role="rowgroup">';
    foreach($rows as $r) {
        $full=trim($r['first_name'].' '.$r['last_name']);
        echo '<tr role="row"><td role="cell"><div class="patient-cell"><span class="patient-avatar" aria-hidden="true" data-i18n-skip>'.e(initials($full)).'</span><div><strong data-i18n-skip>'.e($full).'</strong><small>'.e($r['gender']?:'Patient record').'</small></div></div></td>';
        echo '<td role="cell" data-label="'.e(translate_plain_text('Contact',current_language())).'"><span data-i18n-skip>'.e($r['phone']?:'—').'</span><small data-i18n-skip>'.e($r['email']?:'—').'</small></td>';
        echo '<td role="cell" data-label="'.e(translate_plain_text('Date of birth',current_language())).'">'.e($r['date_of_birth']?:'—').'</td>';
        echo '<td role="cell" data-label="'.e(translate_plain_text('Clinical alert',current_language())).'">'.($r['medical_alerts']?'<span class="medical-alert-chip">'.icon_svg('alert','inline-icon').'<span data-i18n-skip>'.e($r['medical_alerts']).'</span></span>':'<span class="all-clear-chip">'.icon_svg('check','inline-icon').'No alert</span>').'</td>';
        echo '<td role="cell">'.($canClinical?'<a class="btn small patient-open" href="'.url('patient_clinical',['id'=>$r['id']]).'">Open record '.icon_svg('arrow','inline-icon').'</a>':($canEditPatient?'<a class="btn small patient-open" href="'.url('patient_form',['id'=>$r['id']]).'">Edit '.icon_svg('arrow','inline-icon').'</a>':'—')).'</td></tr>';
    }
    if(!$rows) echo '<tr role="row"><td role="cell" colspan="5"><div class="empty-state premium-empty"><span>'.icon_svg('patients','empty-icon').'</span><strong>No patients found</strong><p>'.($q!==''?'Try a different name, email or phone number.':'Add your first patient to get started.').'</p>'.($q!==''?'<a class="btn" href="'.url('patients').'">Clear search</a>':($canEditPatient?'<a class="btn primary" href="'.url('patient_form').'">+ New patient</a>':'')).'</div></td></tr>';
    echo '</tbody></table></div>';
    if($total) {
        echo '<nav class="pagination" aria-label="Patient pages"><span><span>Results</span> <strong>'.($offset+1).'–'.min($offset+$pageSize,$total).' / '.$total.'</strong></span><div>';
        if($current>1) echo '<a class="btn small" rel="prev" href="'.e(url('patients',['q'=>$q,'p'=>$current-1])).'">Previous</a>';
        echo '<span class="current-page"><span>Page</span> '.$current.' / '.$pages.'</span>';
        if($current<$pages) echo '<a class="btn small" rel="next" href="'.e(url('patients',['q'=>$q,'p'=>$current+1])).'">Next</a>';
        echo '</div></nav>';
    }
    echo '</div>';
}
function page_patient_form(PDO $pdo): void {
    $id=(int)($_GET['id']??0);
    $r=['id'=>0,'first_name'=>'','last_name'=>'','email'=>'','phone'=>'','address'=>'','city'=>'','state_region'=>'','postal_code'=>'','country'=>'','preferred_language'=>current_language(),'identity_document_country'=>'','identity_document_type'=>'','identity_document_number'=>'','date_of_birth'=>'','gender'=>'','allergies'=>'','medical_alerts'=>'','notes'=>''];
    if($id){$st=$pdo->prepare('SELECT * FROM patients WHERE id=? AND clinic_id=?');$st->execute([$id,clinic_id()]);$r=$st->fetch()?:$r;}
    $clinicCountry=valid_country_code((string)(current_clinic()['country_code']??'OTHER'));
    $identityOptions=patient_identity_document_options($clinicCountry);
    if(!isset($identityOptions[(string)($r['identity_document_type']??'')]))$r['identity_document_type']='';
    echo '<div class="page-title"><div><span class="eyebrow">PATIENT DIRECTORY</span><h1>'.($id?'Edit patient':'New patient').'</h1><p>Identity, contact details, language and key clinical alerts.</p></div><a class="btn" href="'.url('patients').'">Back to patients</a></div>';
    echo '<form class="card form-card patient-edit-form" method="post"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="save_patient"><input type="hidden" name="id" value="'.$id.'">';
    echo '<fieldset class="field-section"><legend>Personal details</legend><p>Start with the patient’s legal identity and contact information. ID is required for every new patient.</p><div class="form-grid">';
    field('First name','first_name',$r['first_name'],'text',true); field('Last name','last_name',$r['last_name'],'text',true);
    field('Email','email',$r['email'],'email'); field('Phone','phone',$r['phone'],'tel');
    field('Street address','address',$r['address']??'','text');field('City / population','city',$r['city']??'','text');field('State / region','state_region',$r['state_region']??'','text');field('Postal code','postal_code',$r['postal_code']??'','text');field('Country','country',$r['country']??'','text');
    select_field('Preferred language','preferred_language',$r['preferred_language']??current_language(),locale_options());
    select_field('ID document type','identity_document_type',$r['identity_document_type']??'',[''=>'Select ID document']+$identityOptions,true);
    field('ID number','identity_document_number',$r['identity_document_number']??'','text',true);
    echo '<div class="field-hint wide"><strong>Clinic country:</strong> '.e(country_options()[$clinicCountry]??$clinicCountry).' · Available ID documents are based on this country and always include Passport.</div>';
    field('Date of birth','date_of_birth',$r['date_of_birth'],'date');
    select_field('Gender','gender',$r['gender'],[''=>'Select','Female'=>'Female','Male'=>'Male','Other'=>'Other','Prefer not to say'=>'Prefer not to say']);
    echo '</div></fieldset><fieldset class="field-section"><legend>Care information</legend><p>Keep allergies and important alerts visible to your care team.</p><div class="form-grid">';
    textarea_field('Allergies','allergies',$r['allergies']); textarea_field('Medical alerts','medical_alerts',$r['medical_alerts']); textarea_field('Internal notes','notes',$r['notes'],'wide');
    echo '</div></fieldset><div class="form-actions"><a class="btn" href="'.url('patients').'">Cancel</a><button class="btn primary" type="submit">Save patient</button></div></form>';
    if($id&&is_admin()) echo '<form method="post" class="danger-zone" onsubmit="return confirm(&quot;Delete this patient?&quot;)"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="delete_patient"><input type="hidden" name="id" value="'.$id.'"><button class="btn danger">Delete patient</button></form>';
}
function page_professionals(PDO $pdo): void {
    $q=$pdo->prepare("SELECT p.*,
        (SELECT COUNT(*) FROM professional_services ps
         JOIN services s ON s.id=ps.service_id AND s.clinic_id=ps.clinic_id AND s.active=1
         WHERE ps.professional_id=p.id AND ps.clinic_id=p.clinic_id) service_count,
        (SELECT COUNT(*) FROM professional_locations pl
         JOIN locations l ON l.id=pl.location_id AND l.clinic_id=pl.clinic_id AND l.active=1
         WHERE pl.professional_id=p.id AND pl.clinic_id=p.clinic_id) location_count
        FROM professionals p WHERE p.clinic_id=? ORDER BY p.active DESC,p.name");
    $q->execute([clinic_id()]);
    $rows=$q->fetchAll();
    echo '<div class="page-title"><div><h1>Professionals</h1><p>Doctors, nurses and treatment providers.</p></div><a class="btn primary" href="'.url('professional_form').'">+ Add professional</a></div><div class="cards-grid">';
    if(!$rows){
        echo '<div class="card empty-state"><strong>No professionals yet</strong><p>Add a professional, then choose the services and locations where patients can book them.</p><a class="btn primary" href="'.url('professional_form').'">Add first professional</a></div>';
    }
    foreach($rows as $r){
        $active=(int)($r['active']??1)===1;
        echo '<article class="card professional-directory-card"><a class="person-card" href="'.url('professional_form',['id'=>$r['id']]).'"><div class="avatar">'.e(initials((string)$r['name'])).'</div><div><strong>'.e((string)$r['name']).'</strong>'.(!empty($r['title'])?'<span>'.e((string)$r['title']).'</span>':'').(!empty($r['specialty'])?'<small>'.e((string)$r['specialty']).'</small>':'').'</div></a><div class="professional-directory-meta"><span class="badge '.($active?'badge-confirmed':'badge-cancelled').'">'.($active?'Active':'Inactive').'</span><span><small>Assigned services</small><strong>'.(int)$r['service_count'].'</strong></span><span><small>Assigned locations</small><strong>'.(int)$r['location_count'].'</strong></span><a class="btn small" href="'.url('professional_form',['id'=>$r['id']]).'">Edit profile</a></div></article>';
    }
    echo '</div>';
}
function page_professional_form(PDO $pdo): void {
    $id=(int)($_GET['id']??0);$r=['user_id'=>'','name'=>'','title'=>'','email'=>'','phone'=>'','specialty'=>'','bio'=>''];
    if($id){$st=$pdo->prepare('SELECT * FROM professionals WHERE id=? AND clinic_id=?');$st->execute([$id,clinic_id()]);$r=$st->fetch()?:$r;}
    $users=$pdo->query('SELECT id,name,email,role FROM users WHERE clinic_id='.clinic_id().' AND active=1 ORDER BY name')->fetchAll();
    $services=$pdo->query('SELECT id,name,duration_minutes FROM services WHERE clinic_id='.clinic_id().' AND active=1 ORDER BY name')->fetchAll();
    $locations=$pdo->query('SELECT id,name FROM locations WHERE clinic_id='.clinic_id().' AND active=1 ORDER BY name')->fetchAll();
    $selectedServices=[];$selectedLocations=[];
    if($id){$q=$pdo->prepare('SELECT service_id FROM professional_services WHERE professional_id=? AND clinic_id=?');$q->execute([$id,clinic_id()]);$selectedServices=array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));$q=$pdo->prepare('SELECT location_id FROM professional_locations WHERE professional_id=? AND clinic_id=?');$q->execute([$id,clinic_id()]);$selectedLocations=array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));}
    else{$selectedServices=[];$selectedLocations=[];}
    echo '<div class="page-title"><div><h1>'.($id?'Edit professional':'New professional').'</h1><p>Link the provider account and choose exactly which services and locations patients can book.</p></div><a class="btn" href="'.url('professionals').'">Back</a></div><form class="card form-card professional-config-form" method="post"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="save_professional"><input type="hidden" name="id" value="'.$id.'"><div class="form-grid">';
    field('Full name','name',$r['name'],'text',true);field('Title','title',$r['title']);field('Email','email',$r['email'],'email');field('Phone','phone',$r['phone']);field('Specialty','specialty',$r['specialty']);textarea_field('Public bio','bio',$r['bio']??'','wide');
    echo '<label>Linked user account<select name="user_id"><option value="0">Not linked</option>';foreach($users as $u)echo '<option value="'.$u['id'].'" '.((int)($r['user_id']??0)===(int)$u['id']?'selected':'').'>'.e($u['name']).' · '.e($u['email']).'</option>';echo '</select><small>Required for staff schedule availability. Link this professional to the employee who signs in to Clinivexa.</small></label></div>';
    echo '<div class="professional-assignment-grid"><section><div class="card-head"><div><h2>Bookable services</h2><p>Only checked services can be booked with this professional online.</p></div></div><div class="assignment-checks">';if(!$services)echo '<p class="empty">Add services first.</p>';foreach($services as $sv)echo '<label><input type="checkbox" name="service_ids[]" value="'.$sv['id'].'" '.(in_array((int)$sv['id'],$selectedServices,true)?'checked':'').'><span><strong>'.e($sv['name']).'</strong><small>'.(int)$sv['duration_minutes'].' min</small></span></label>';echo '</div></section>';
    echo '<section><div class="card-head"><div><h2>Bookable locations</h2><p>Choose the branches where this professional accepts appointments.</p></div></div><div class="assignment-checks">';if(!$locations)echo '<p class="empty">Add locations first.</p>';foreach($locations as $loc)echo '<label><input type="checkbox" name="location_ids[]" value="'.$loc['id'].'" '.(in_array((int)$loc['id'],$selectedLocations,true)?'checked':'').'><span><strong>'.e($loc['name']).'</strong></span></label>';echo '</div></section></div>';
    echo '<div class="form-actions"><button class="btn primary">Save professional</button></div></form>';
}
function page_services(PDO $pdo): void {
    $q=$pdo->prepare("SELECT s.*,
        (SELECT COUNT(DISTINCT ps.professional_id)
         FROM professional_services ps
         JOIN professionals p ON p.id=ps.professional_id
            AND p.clinic_id=ps.clinic_id AND p.active=1
         WHERE ps.service_id=s.id AND ps.clinic_id=s.clinic_id) professional_count,
        (SELECT COUNT(*) FROM form_templates ft
         WHERE ft.service_id=s.id AND ft.clinic_id=s.clinic_id AND ft.active=1) form_count
        FROM services s WHERE s.clinic_id=? ORDER BY s.active DESC,s.name");
    $q->execute([clinic_id()]);
    $rows=$q->fetchAll();

    echo '<div class="page-title"><div><span class="eyebrow">SERVICE CATALOG</span><h1>Services</h1><p>Define treatment duration, pricing, public descriptions and the team that can deliver each service.</p></div>'
        .(has_permission('services.manage')?'<a class="btn primary" href="'.url('service_form').'">+ Add service</a>':'')
        .'</div><div class="service-catalog-grid">';

    if(!$rows){
        echo '<div class="card empty-state"><span>'.icon_svg('services').'</span>'
            .'<strong>No services yet</strong><p>Add the treatments and consultations patients can book.</p>'
            .(has_permission('services.manage')?'<a class="btn primary" href="'.url('service_form').'">Add your first service</a>':'')
            .'</div>';
    }

    foreach($rows as $r){
        echo '<article class="card service-catalog-card"><div class="service-catalog-head">'
            .'<span class="service-symbol">'.icon_svg('services').'</span><div>'
            .'<span class="badge '.((int)$r['active']?'badge-confirmed':'badge-cancelled').'">'.((int)$r['active']?'Active':'Inactive').'</span>'
            .'<h2>'.e($r['name']).'</h2><p>'.e($r['category']?:'Clinic service').'</p></div>'
            .'<strong>'.money((float)$r['price']).'</strong></div>'
            .'<p class="service-description">'.e($r['description']?:'Add a public description so patients know what to expect before booking.').'</p>'
            .'<div class="service-meta-grid"><span><small>Duration</small><b>'.(int)$r['duration_minutes'].' min</b></span>'
            .'<span><small>Tax</small><b>'.number_format((float)$r['tax_rate'],2).'%</b></span>'
            .'<span><small>Active professionals</small><b>'.(int)$r['professional_count'].'</b></span>'
            .'<span><small>Smart forms</small><b>'.(int)$r['form_count'].'</b></span></div>'
            .(has_permission('services.manage')?'<a class="btn full" href="'.url('service_form',['id'=>$r['id']]).'">Edit service</a>':'')
            .'</article>';
    }
    echo '</div>';
}
function page_service_form(PDO $pdo): void {
    $id=(int)($_GET['id']??0);$r=['name'=>'','category'=>'','description'=>'','duration_minutes'=>30,'price'=>0,'tax_rate'=>0,'active'=>1];if($id){$q=$pdo->prepare('SELECT * FROM services WHERE id=? AND clinic_id=?');$q->execute([$id,clinic_id()]);$found=$q->fetch();if(!$found){flash('error','Service not found in this clinic.');redirect('services');}$r=$found;}
    echo '<div class="page-title"><div><span class="eyebrow">SERVICE SETUP</span><h1>'.($id?'Edit service':'New service').'</h1><p>Public booking information, appointment timing and pricing in one place.</p></div><a class="btn" href="'.url('services').'">Back</a></div><form class="card form-card" method="post"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="save_service"><input type="hidden" name="id" value="'.$id.'"><div class="form-grid">';
    field('Service name','name',(string)$r['name'],'text',true);field('Category','category',(string)$r['category']);field('Duration minutes','duration_minutes',(string)$r['duration_minutes'],'number',true);field('Price','price',(string)$r['price'],'number',true,'0.01');field('Tax rate %','tax_rate',(string)$r['tax_rate'],'number',false,'0.001');textarea_field('Public service description','description',(string)($r['description']??''),'wide');echo '<label class="check-row wide"><input type="checkbox" name="active" '.((int)($r['active']??1)?'checked':'').'><span><strong>Active service</strong><small>Active services can be assigned to professionals, forms and Online Booking.</small></span></label></div><div class="form-actions"><button class="btn primary">Save service</button></div></form>';
}

function page_forms(PDO $pdo): void {
    $cid=clinic_id();
    $stats=['templates'=>0,'pending'=>0,'completed'=>0,'consents'=>0];
    $loadError='';
    try{
        $q=$pdo->prepare('SELECT COUNT(*) FROM form_templates WHERE clinic_id=? AND active=1');$q->execute([$cid]);$stats['templates']=(int)$q->fetchColumn();
        $q=$pdo->prepare("SELECT COUNT(*) FROM form_requests WHERE clinic_id=? AND status IN ('pending','opened')");$q->execute([$cid]);$stats['pending']=(int)$q->fetchColumn();
        $q=$pdo->prepare("SELECT COUNT(*) FROM form_requests WHERE clinic_id=? AND status='completed'");$q->execute([$cid]);$stats['completed']=(int)$q->fetchColumn();
        $q=$pdo->prepare('SELECT COUNT(*) FROM contract_links WHERE clinic_id=?');$q->execute([$cid]);$stats['consents']=(int)$q->fetchColumn();
        $q=$pdo->prepare("SELECT ft.*,s.name service_name FROM form_templates ft LEFT JOIN services s ON s.id=ft.service_id AND s.clinic_id=ft.clinic_id WHERE ft.clinic_id=? ORDER BY ft.active DESC,ft.name");$q->execute([$cid]);$templates=$q->fetchAll();
        $q=$pdo->prepare("SELECT fr.*,ft.name template_name,CONCAT(p.first_name,' ',p.last_name) patient_name,a.starts_at FROM form_requests fr JOIN form_templates ft ON ft.id=fr.template_id AND ft.clinic_id=fr.clinic_id JOIN patients p ON p.id=fr.patient_id AND p.clinic_id=fr.clinic_id LEFT JOIN appointments a ON a.id=fr.appointment_id AND a.clinic_id=fr.clinic_id WHERE fr.clinic_id=? ORDER BY fr.id DESC LIMIT 40");$q->execute([$cid]);$requests=$q->fetchAll();
        $q=$pdo->prepare("SELECT cl.id,cl.title,cl.recipient_name,cl.created_at,cl.active,(SELECT COUNT(*) FROM contract_signatures cs WHERE cs.contract_link_id=cl.id) signed_count FROM contract_links cl WHERE cl.clinic_id=? ORDER BY cl.id DESC LIMIT 6");$q->execute([$cid]);$consentDocs=$q->fetchAll();
    }catch(Throwable $e){error_log('Clinivexa Forms page load failed: '.$e->getMessage());$templates=[];$requests=[];$consentDocs=[];$loadError='Could not load Forms & Consents right now. Please refresh the page or contact support.';}
    ?>
    <div class="page-title"><div><span class="eyebrow">PATIENT EXPERIENCE</span><h1>Forms & Consents</h1><p>Two simple workflows: build digital questionnaires, or upload clinic consent PDFs with exact merge-field and signature placement.</p></div><div class="page-title-actions"><a class="btn" href="<?=url('contracts')?>">Consent documents</a><?php if(has_permission('forms.assign')):?><a class="btn" href="<?=url('form_request')?>">Send form</a><?php endif;?><?php if(has_permission('forms.manage')):?><a class="btn primary" href="<?=url('form_template_form')?>">+ New form template</a><?php endif;?></div></div>
    <?php if($loadError!==''):?><div class="alert error"><?=e($loadError)?></div><?php endif;?>
    <div class="stats-grid patient-experience-stats"><div class="stat"><span>Digital form templates</span><strong><?=$stats['templates']?></strong><small>Reusable questionnaires</small></div><div class="stat"><span>Waiting on patients</span><strong><?=$stats['pending']?></strong><small>Pending or opened</small></div><div class="stat"><span>Completed forms</span><strong><?=$stats['completed']?></strong><small>Saved to patient records</small></div><div class="stat"><span>Consent documents</span><strong><?=$stats['consents']?></strong><small>PDF documents and signatures</small></div></div>
    <section class="card clinical-section"><div class="card-head"><div><span class="card-kicker">SMART FORMS</span><h2>Form templates</h2><p>Attach a form to a service and Clinivexa can send it automatically when that service is booked.</p></div></div>
    <div class="form-template-grid">
    <?php if(!$templates):?><div class="empty-state wide"><strong>No forms yet</strong><p>Create your first medical intake, consent questionnaire, or follow-up form.</p><?php if(has_permission('forms.manage')):?><a class="btn primary" href="<?=url('form_template_form')?>">Create first form</a><?php endif;?></div><?php endif;?>
    <?php foreach($templates as $t): $fields=form_template_fields($t); ?>
      <article class="form-template-card <?=empty($t['active'])?'is-inactive':''?>"><div class="form-template-icon"><?=icon_svg('document')?></div><div class="form-template-main"><div class="form-template-title"><div><strong><?=e($t['name'])?></strong><span><?=e(ucwords(str_replace('_',' ',$t['form_type'])))?></span></div><?=empty($t['active'])?'<span class="badge badge-cancelled">Inactive</span>':'<span class="badge badge-completed">Active</span>'?></div><p><?=e($t['description']?:'Reusable secure patient form.')?></p><div class="form-template-meta"><span><?=count($fields)?> fields</span><span><?=e($t['service_name']?:'Any service')?></span><?php if(!empty($t['auto_send_on_booking'])):?><span>Auto-send on booking</span><?php endif;?><?php if(!empty($t['require_signature'])):?><span>Signature required</span><?php endif;?></div></div><div class="form-template-actions"><?php if(has_permission('forms.assign')):?><a class="btn small" href="<?=url('form_request',['template_id'=>$t['id']])?>">Send</a><?php endif;?><?php if(has_permission('forms.manage')):?><a class="btn small" href="<?=url('form_template_form',['id'=>$t['id']])?>">Edit</a><form method="post" onsubmit="return confirm('Delete this form template? Existing completed submissions will remain in the patient record.');"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="action" value="delete_form_template"><input type="hidden" name="id" value="<?=$t['id']?>"><button class="btn small danger" type="submit">Delete</button></form><?php endif;?></div></article>
    <?php endforeach;?></div></section>
    <section class="card clinical-section"><div class="card-head"><div><span class="card-kicker">CONSENT PDFS</span><h2>Consent documents</h2><p>Use the clinic’s own PDF. Drag #Name, #IDNumber and #Signature to the exact places the patient should see and sign.</p></div><a class="btn primary small" href="<?=url('contract_form')?>">+ New consent document</a></div><div class="form-template-grid"><?php if(!$consentDocs):?><div class="empty-state wide"><strong>No consent documents yet</strong><p>Upload your first clinic PDF and place the patient fields directly on it.</p></div><?php endif;?><?php foreach($consentDocs as $doc):?><article class="form-template-card"><div class="form-template-icon"><?=icon_svg('document')?></div><div class="form-template-main"><div class="form-template-title"><div><strong><?=e($doc['title'])?></strong><span><?=e($doc['recipient_name']?:'Reusable / open recipient')?></span></div><?=((int)$doc['signed_count']>0?'<span class="badge badge-completed">Signed</span>':((int)$doc['active']?'<span class="badge badge-confirmed">Ready</span>':'<span class="badge badge-cancelled">Inactive</span>'))?></div><p>PDF consent with exact-position merge fields and e-signature.</p></div><div class="form-template-actions"><a class="btn small" href="<?=url('contract_view',['id'=>$doc['id']])?>">Open</a><a class="btn small" href="<?=url('contract_form',['id'=>$doc['id']])?>">Design</a></div></article><?php endforeach;?></div></section>
    <section class="card clinical-section"><div class="card-head"><div><span class="card-kicker">PATIENT RESPONSES</span><h2>Recent form requests</h2><p>Track what was sent, opened and completed.</p></div></div><div class="table-wrap"><table><thead><tr><th>Patient</th><th>Form</th><th>Appointment</th><th>Status</th><th>Sent</th><th></th></tr></thead><tbody>
    <?php if(!$requests):?><tr><td colspan="6" class="empty">No forms have been sent yet.</td></tr><?php endif;?>
    <?php foreach($requests as $r):?><tr><td><strong><?=e($r['patient_name'])?></strong></td><td><?=e($r['template_name'])?></td><td><?=e($r['starts_at']?format_date_local($r['starts_at'],true):'—')?></td><td><?=status_badge((string)$r['status'])?></td><td><?=e($r['sent_at']?format_date_local($r['sent_at'],true):'Not sent')?></td><td><div class="table-actions"><?php if($r['status']==='completed'):?><a class="btn small" href="<?=url('form_submission',['request_id'=>$r['id']])?>">View response</a><?php elseif(has_permission('forms.assign')):?><a class="btn small" target="_blank" rel="noopener" href="<?=e(patient_form_request_url($r['token']))?>">Open form</a><form method="post"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="action" value="resend_form_request"><input type="hidden" name="id" value="<?=$r['id']?>"><button class="btn small" type="submit">Resend</button></form><?php endif;?></div></td></tr><?php endforeach;?>
    </tbody></table></div></section>
    <?php
}

function page_form_template_form(PDO $pdo): void {
    $cid=clinic_id();$id=(int)($_GET['id']??0);
    $r=['name'=>'','form_type'=>'intake','description'=>'','service_id'=>'','fields_json'=>'[]','auto_send_on_booking'=>0,'require_signature'=>0,'completion_message'=>'Thank you. Your form was securely submitted to the clinic.','active'=>1];
    if($id){$q=$pdo->prepare('SELECT * FROM form_templates WHERE id=? AND clinic_id=?');$q->execute([$id,$cid]);$r=$q->fetch()?:$r;}
    $services=$pdo->prepare('SELECT id,name FROM services WHERE clinic_id=? AND active=1 ORDER BY name');$services->execute([$cid]);$services=$services->fetchAll();
    $fields=form_template_fields($r);if(!$fields)$fields=[['key'=>'field_1','label'=>'','type'=>'text','required'=>false,'options'=>[],'help'=>'']];
    ?>
    <div class="page-title"><div><span class="eyebrow">SMART FORM BUILDER</span><h1><?=$id?'Edit form template':'New form template'?></h1><p>Build the exact intake or questionnaire your clinic needs. No code required.</p></div><a class="btn" href="<?=url('forms')?>">Back to forms</a></div>
    <form method="post" class="form-builder-layout" id="smart-form-builder"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="action" value="save_form_template"><input type="hidden" name="id" value="<?=$id?>">
      <section class="card form-card"><div class="card-head"><div><span class="card-kicker">FORM DETAILS</span><h2>Template settings</h2></div></div><div class="form-grid"><label>Form name<input name="name" value="<?=e($r['name'])?>" required placeholder="New patient medical intake"></label><label>Form type<select name="form_type"><?php foreach(['intake'=>'Intake','medical_history'=>'Medical history','consent'=>'Consent questionnaire','follow_up'=>'Follow-up','questionnaire'=>'Questionnaire'] as $k=>$v):?><option value="<?=$k?>" <?=($r['form_type']===$k?'selected':'')?>><?=$v?></option><?php endforeach;?></select></label><label>Related service<select name="service_id"><option value="">Any service</option><?php foreach($services as $s):?><option value="<?=$s['id']?>" <?=((string)$r['service_id']===(string)$s['id']?'selected':'')?>><?=e($s['name'])?></option><?php endforeach;?></select><small>Optional. Use this to auto-send a service-specific intake form.</small></label><label class="wide">Description<textarea name="description" placeholder="Explain what this form is for."><?=e($r['description'])?></textarea></label><label class="wide">Completion message<input name="completion_message" value="<?=e($r['completion_message'])?>"></label></div><div class="settings-checks"><label><input type="checkbox" name="auto_send_on_booking" value="1" <?=!empty($r['auto_send_on_booking'])?'checked':''?>><span><strong>Automatically send after booking</strong><small>Patients receive this form automatically when the matching service is booked.</small></span></label><label><input type="checkbox" name="require_signature" value="1" <?=!empty($r['require_signature'])?'checked':''?>><span><strong>Require typed signature</strong><small>Collect the patient’s legal name with submission time and IP address.</small></span></label><label><input type="checkbox" name="active" value="1" <?=!empty($r['active'])?'checked':''?>><span><strong>Active</strong><small>Inactive templates cannot be sent to patients.</small></span></label></div></section>
      <section class="card form-card"><div class="card-head"><div><span class="card-kicker">QUESTIONS</span><h2>Form fields</h2><p>Drag-free, simple field builder. Add as many questions as your clinic needs.</p></div><button class="btn small" type="button" id="add-form-field">+ Add field</button></div><div id="form-fields" class="form-builder-fields">
      <?php foreach($fields as $i=>$f):?><div class="form-builder-field" data-index="<?=$i?>"><div class="field-drag">⋮⋮</div><div class="field-content"><div class="form-grid"><label>Question / label<input name="field_label[<?=$i?>]" value="<?=e($f['label'])?>" required placeholder="Do you have any allergies?"></label><label>Answer type<select name="field_type[<?=$i?>]"><?php foreach(['text'=>'Short text','textarea'=>'Long text','yes_no'=>'Yes / No','select'=>'Dropdown','checkbox'=>'Checkboxes','date'=>'Date','number'=>'Number','email'=>'Email','phone'=>'Phone'] as $k=>$v):?><option value="<?=$k?>" <?=($f['type']===$k?'selected':'')?>><?=$v?></option><?php endforeach;?></select></label><label>Options <input name="field_options[<?=$i?>]" value="<?=e(implode(', ',(array)$f['options']))?>" placeholder="Option 1, Option 2"><small>Used for dropdowns and checkboxes.</small></label><label>Help text<input name="field_help[<?=$i?>]" value="<?=e($f['help'])?>" placeholder="Optional instructions"></label></div><div class="field-builder-footer"><label class="mini-check"><input type="hidden" name="field_required[<?=$i?>]" value="0"><input type="checkbox" name="field_required[<?=$i?>]" value="1" <?=!empty($f['required'])?'checked':''?>> Required</label><button class="btn small danger remove-form-field" type="button">Remove</button></div></div></div><?php endforeach;?>
      </div><div class="form-actions"><button class="btn primary" type="submit">Save form template</button></div></section>
    </form>
    <template id="form-field-template"><div class="form-builder-field" data-index="__INDEX__"><div class="field-drag">⋮⋮</div><div class="field-content"><div class="form-grid"><label>Question / label<input name="field_label[__INDEX__]" required placeholder="Question"></label><label>Answer type<select name="field_type[__INDEX__]"><option value="text">Short text</option><option value="textarea">Long text</option><option value="yes_no">Yes / No</option><option value="select">Dropdown</option><option value="checkbox">Checkboxes</option><option value="date">Date</option><option value="number">Number</option><option value="email">Email</option><option value="phone">Phone</option></select></label><label>Options<input name="field_options[__INDEX__]" placeholder="Option 1, Option 2"><small>Used for dropdowns and checkboxes.</small></label><label>Help text<input name="field_help[__INDEX__]" placeholder="Optional instructions"></label></div><div class="field-builder-footer"><label class="mini-check"><input type="hidden" name="field_required[__INDEX__]" value="0"><input type="checkbox" name="field_required[__INDEX__]" value="1"> Required</label><button class="btn small danger remove-form-field" type="button">Remove</button></div></div></div></template>
    <script>(function(){const list=document.getElementById('form-fields'),tpl=document.getElementById('form-field-template'),add=document.getElementById('add-form-field');if(!list||!tpl||!add)return;let idx=Math.max(0,...[...list.children].map(x=>parseInt(x.dataset.index||'0',10)))+1;function bind(root=document){root.querySelectorAll('.remove-form-field').forEach(b=>{b.onclick=()=>{if(list.children.length>1)b.closest('.form-builder-field').remove();else alert('A form needs at least one field.');};});}add.onclick=()=>{list.insertAdjacentHTML('beforeend',tpl.innerHTML.replaceAll('__INDEX__',String(idx++)));bind(list.lastElementChild);};bind();})();</script>
    <?php
}

function page_form_request(PDO $pdo): void {
    $cid=clinic_id();$templateId=(int)($_GET['template_id']??0);$patientId=(int)($_GET['patient_id']??0);
    $templates=$pdo->prepare('SELECT id,name FROM form_templates WHERE clinic_id=? AND active=1 ORDER BY name');$templates->execute([$cid]);$templates=$templates->fetchAll();
    $patients=$pdo->prepare("SELECT id,CONCAT(first_name,' ',last_name) name FROM patients WHERE clinic_id=? ORDER BY last_name,first_name");$patients->execute([$cid]);$patients=$patients->fetchAll();
    $appointmentSql="SELECT a.id,CONCAT(p.first_name,' ',p.last_name,' · ',s.name,' · ',DATE_FORMAT(a.starts_at,'%Y-%m-%d %H:%i')) name FROM appointments a JOIN patients p ON p.id=a.patient_id AND p.clinic_id=a.clinic_id JOIN services s ON s.id=a.service_id AND s.clinic_id=a.clinic_id WHERE a.clinic_id=? AND a.starts_at>=DATE_SUB(NOW(),INTERVAL 7 DAY)";
    $appointmentArgs=[$cid];
    if($patientId>0){$appointmentSql.=' AND a.patient_id=?';$appointmentArgs[]=$patientId;}
    $appointmentSql.=' ORDER BY a.starts_at DESC LIMIT 100';
    $appointments=$pdo->prepare($appointmentSql);$appointments->execute($appointmentArgs);$appointments=$appointments->fetchAll();
    ?>
    <div class="page-title"><div><span class="eyebrow">PATIENT FORMS</span><h1>Send a secure form</h1><p>The patient receives a private link by email and the completed response is attached to their record.</p></div><a class="btn" href="<?=url('forms')?>">Back</a></div><form method="post" class="card form-card"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="action" value="create_form_request"><div class="form-grid"><?php select_rows('Form template','template_id',$templateId,$templates,true);select_rows('Patient','patient_id',$patientId,$patients,true);select_rows('Related appointment','appointment_id','',$appointments);?></div><div class="form-actions"><button class="btn primary" type="submit">Send secure form</button></div></form>
    <?php
}

function page_form_submission(PDO $pdo): void {
    $rid=(int)($_GET['request_id']??0);$cid=clinic_id();
    $q=$pdo->prepare("SELECT fr.id request_id,fr.completed_at,fr.status,ft.name template_name,ft.form_type,ft.fields_json,CONCAT(p.first_name,' ',p.last_name) patient_name,p.id patient_id,fs.responses_json,fs.signer_name,fs.ip_address,fs.user_agent,fs.submitted_at FROM form_requests fr JOIN form_templates ft ON ft.id=fr.template_id AND ft.clinic_id=fr.clinic_id JOIN patients p ON p.id=fr.patient_id AND p.clinic_id=fr.clinic_id LEFT JOIN form_submissions fs ON fs.request_id=fr.id AND fs.clinic_id=fr.clinic_id WHERE fr.id=? AND fr.clinic_id=? LIMIT 1");$q->execute([$rid,$cid]);$r=$q->fetch();
    if(!$r){echo '<div class="card"><h2>Form response not found</h2></div>';return;}
    $fields=form_template_fields($r);$answers=json_decode((string)($r['responses_json']??'{}'),true);if(!is_array($answers))$answers=[];
    ?>
    <div class="page-title"><div><span class="eyebrow">COMPLETED PATIENT FORM</span><h1><?=e($r['template_name'])?></h1><p><?=e($r['patient_name'])?> · <?=e($r['submitted_at']?format_date_local($r['submitted_at'],true):'Not completed')?></p></div><div class="page-title-actions"><a class="btn" href="<?=url('patient_clinical',['id'=>$r['patient_id']])?>">Patient record</a><a class="btn" href="<?=url('forms')?>">Back to forms</a></div></div>
    <section class="card submission-sheet"><div class="submission-meta"><div><small>Status</small><strong><?=e(ucfirst($r['status']))?></strong></div><div><small>Form type</small><strong><?=e(ucwords(str_replace('_',' ',$r['form_type'])))?></strong></div><div><small>Submitted</small><strong><?=e($r['submitted_at']?format_date_local($r['submitted_at'],true):'—')?></strong></div><?php if($r['signer_name']):?><div><small>Signed by</small><strong><?=e($r['signer_name'])?></strong></div><?php endif;?></div><div class="submission-answers">
    <?php foreach($fields as $f): $v=$answers[$f['key']]??''; if(is_array($v))$v=implode(', ',$v);?><article><span><?=e($f['label'])?></span><strong><?=e(trim((string)$v)!==''?(string)$v:'—')?></strong></article><?php endforeach;?></div>
    <?php if($r['signer_name']):?><div class="submission-signature"><span>Electronic acknowledgment</span><strong><?=e($r['signer_name'])?></strong><small>Recorded <?=e(format_date_local($r['submitted_at'],true))?> · IP <?=e($r['ip_address']?:'Unavailable')?></small></div><?php endif;?></section>
    <?php
}

function page_waitlist(PDO $pdo): void {
    $cid=clinic_id();
    $patients=$pdo->prepare("SELECT id,CONCAT(first_name,' ',last_name) name FROM patients WHERE clinic_id=? ORDER BY last_name,first_name");$patients->execute([$cid]);$patients=$patients->fetchAll();
    $services=$pdo->prepare('SELECT id,name FROM services WHERE clinic_id=? AND active=1 ORDER BY name');$services->execute([$cid]);$services=$services->fetchAll();
    $locations=$pdo->prepare('SELECT id,name FROM locations WHERE clinic_id=? AND active=1 ORDER BY name');$locations->execute([$cid]);$locations=$locations->fetchAll();
    $pros=$pdo->prepare('SELECT id,name FROM professionals WHERE clinic_id=? AND active=1 ORDER BY name');$pros->execute([$cid]);$pros=$pros->fetchAll();
    $q=$pdo->prepare("SELECT w.*,s.name service_name,l.name location_name,pr.name professional_name,CONCAT(p.first_name,' ',p.last_name) linked_patient FROM waitlist_entries w JOIN services s ON s.id=w.service_id AND s.clinic_id=w.clinic_id LEFT JOIN locations l ON l.id=w.location_id AND l.clinic_id=w.clinic_id LEFT JOIN professionals pr ON pr.id=w.professional_id AND pr.clinic_id=w.clinic_id LEFT JOIN patients p ON p.id=w.patient_id AND p.clinic_id=w.clinic_id WHERE w.clinic_id=? ORDER BY FIELD(w.status,'waiting','notified','booked','removed'),w.created_at DESC");$q->execute([$cid]);$rows=$q->fetchAll();
    $waiting=count(array_filter($rows,fn($x)=>$x['status']==='waiting'));$notified=count(array_filter($rows,fn($x)=>$x['status']==='notified'||!empty($x['notified_at'])));
    ?>
    <div class="page-title"><div><span class="eyebrow">CAPACITY RECOVERY</span><h1>Smart Waitlist</h1><p>Turn cancellations into filled appointments. Match patients to openings by service, location, professional and preferred dates.</p></div></div>
    <div class="stats-grid"><div class="stat"><span>Waiting</span><strong><?=$waiting?></strong><small>Patients looking for an opening</small></div><div class="stat"><span>Recently notified</span><strong><?=$notified?></strong><small>Opening alerts sent</small></div><div class="stat"><span>Total entries</span><strong><?=count($rows)?></strong><small>Current waitlist history</small></div></div>
    <?php if(has_permission('waitlist.manage')):?><form method="post" class="card form-card"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="action" value="save_waitlist_entry"><div class="card-head"><div><h2>Add patient to waitlist</h2><p>Choose as much detail as you know. Leave professional or location blank when the patient is flexible.</p></div></div><div class="form-grid"><?php select_rows('Patient','patient_id','',$patients,true);select_rows('Service','service_id','',$services,true);select_rows('Location preference','location_id','',$locations);select_rows('Professional preference','professional_id','',$pros);field('From date','date_from',date('Y-m-d'),'date',true);field('To date','date_to',date('Y-m-d',strtotime('+30 days')),'date',true);select_field('Time preference','time_preference','any',['any'=>'Any time','morning'=>'Morning','afternoon'=>'Afternoon','evening'=>'Evening']);textarea_field('Notes','notes','','wide');?></div><div class="form-actions"><button class="btn primary" type="submit">Add to smart waitlist</button></div></form><?php endif;?>
    <section class="card clinical-section"><div class="card-head"><div><h2>Waitlist patients</h2><p>Notify a patient when an opening appears. Availability remains first-come, first-served until the booking is confirmed.</p></div></div><div class="table-wrap"><table><thead><tr><th>Patient</th><th>Request</th><th>Date range</th><th>Contact</th><th>Status</th><th></th></tr></thead><tbody><?php if(!$rows):?><tr><td colspan="6" class="empty">No one is waiting right now.</td></tr><?php endif;?><?php foreach($rows as $r):?><tr><td><strong><?=e($r['linked_patient']?:$r['patient_name'])?></strong><small><?=e(ucfirst($r['time_preference']))?></small></td><td><strong><?=e($r['service_name'])?></strong><small><?=e(($r['professional_name']?:'Any professional').' · '.($r['location_name']?:'Any location'))?></small></td><td><?=e(format_date_local($r['date_from']))?><small>through <?=e(format_date_local($r['date_to']))?></small></td><td><?=e($r['email']?:$r['phone']?:'—')?></td><td><span class="badge badge-<?=($r['status']==='waiting'?'pending':($r['status']==='booked'?'completed':'confirmed'))?>"><?=e(ucfirst($r['status']))?></span><?php if($r['notified_at']):?><small>Alerted <?=e(format_date_local($r['notified_at'],true))?></small><?php endif;?></td><td><div class="table-actions"><?php if(has_permission('waitlist.manage')&&$r['status']==='waiting'&&filter_var($r['email'],FILTER_VALIDATE_EMAIL)):?><form method="post"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="action" value="notify_waitlist_entry"><input type="hidden" name="id" value="<?=$r['id']?>"><button class="btn small primary" type="submit">Send opening alert</button></form><?php endif;?><?php if(has_permission('waitlist.manage')&&$r['status']!=='removed'):?><form method="post"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="action" value="delete_waitlist_entry"><input type="hidden" name="id" value="<?=$r['id']?>"><button class="btn small" type="submit">Remove</button></form><?php endif;?></div></td></tr><?php endforeach;?></tbody></table></div></section>
    <?php
}

function public_patient_shell_start(string $title,string $clinicName='Clinivexa'): void {
    header('Cache-Control: private, no-store, max-age=0');
    header('Pragma: no-cache');
    header('Referrer-Policy: no-referrer');
    ?>
<!doctype html><html lang="<?=e(current_language())?>" dir="<?=e(language_dir())?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#0f1530"><title><?=e($title)?> · <?=e($clinicName)?></title><link rel="stylesheet" href="assets/style.css?v=20260901-public-large-type"><link rel="stylesheet" href="assets/brand.css"><link rel="stylesheet" href="assets/premium.css?v=20260902-public-premium-63"><link rel="icon" type="image/png" href="assets/brand/clinivexa-logo-icon.png"><link rel="stylesheet" href="assets/professional.css?v=20261105-staff-schedule-fix"><script defer src="assets/professional.js?v=20261105-sidebar-scroll-restore"></script><link rel="stylesheet" href="assets/experience.css?v=20261201-mfa-account-clean"><noscript><style>@media(max-width:960px){body.app-body .sidebar{position:relative;width:100%;height:auto;transform:none!important}body.app-body .sidebar nav{max-height:45vh}body.app-body .mobile-menu,body.app-body .workspace-search,body.app-body .topbar-search,body.app-body .sidebar-close{display:none!important}}@media(max-width:1280px){body.marketing-body .marketing-nav{flex-wrap:wrap}body.marketing-body .marketing-links{display:flex;position:static;flex:0 0 100%;order:5;max-height:none;box-shadow:none}body.marketing-body .marketing-menu-btn{display:none}}</style></noscript><script defer src="assets/experience.js?v=20260910-80"></script></head><body class="patient-experience-public"><main class="patient-experience-shell"><?php }
function public_patient_shell_end(): void { ?></main></body></html><?php }

function page_public_form_fill(PDO $pdo,string $token): void {
    $r=patient_form_request_lookup($pdo,$token);$error='';$done=false;
    if($r&&!empty($r['clinic_timezone']))date_default_timezone_set(valid_timezone((string)$r['clinic_timezone']));
    if($r&&$r['status']==='completed')$done=true;
    if($r&&!$done&&$r['status']==='pending'){try{$pdo->prepare("UPDATE form_requests SET status='opened',opened_at=COALESCE(opened_at,?) WHERE id=?")->execute([date('Y-m-d H:i:s'),$r['id']]);$r['status']='opened';}catch(Throwable $e){}}
    $expired=$r&&!empty($r['expires_at'])&&strtotime((string)$r['expires_at'])<time();
    if($r&&!$done&&!$expired&&$_SERVER['REQUEST_METHOD']==='POST'){
        verify_csrf();$fields=form_template_fields($r);$answers=[];$missing=[];
        foreach($fields as $f){$raw=$_POST['answer'][$f['key']]??'';$value=is_array($raw)?array_values(array_filter(array_map('trim',$raw),fn($x)=>$x!=='')):trim((string)$raw);if($f['required']&&($value===''||$value===[]))$missing[]=$f['label'];$answers[$f['key']]=$value;}
        $validated=validate_patient_form_answers($fields,is_array($_POST['answer']??null)?$_POST['answer']:[]);$answers=$validated['answers'];$missing=$validated['missing'];$invalidAnswers=$validated['invalid'];$signer=trim((string)($_POST['signer_name']??''));if(strlen($signer)>200)$invalidAnswers=true;if(!empty($r['require_signature'])&&$signer==='')$missing[]='Signature';
        if($invalidAnswers)$error='Please review your answers and use only the options shown.';elseif($missing)$error='Please complete all required fields.';else{
            try{$now=date('Y-m-d H:i:s');$pdo->beginTransaction();$claim=$pdo->prepare("UPDATE form_requests SET status='completed',completed_at=? WHERE id=? AND clinic_id=? AND status IN ('pending','opened') AND (expires_at IS NULL OR expires_at>=?)");$claim->execute([$now,$r['id'],$r['clinic_id'],$now]);if($claim->rowCount()!==1)throw new RuntimeException('form_already_completed');$st=$pdo->prepare("INSERT INTO form_submissions(request_id,clinic_id,patient_id,responses_json,signer_name,ip_address,user_agent,submitted_at) VALUES(?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE responses_json=VALUES(responses_json),signer_name=VALUES(signer_name),ip_address=VALUES(ip_address),user_agent=VALUES(user_agent),submitted_at=VALUES(submitted_at)");$st->execute([$r['id'],$r['clinic_id'],$r['patient_id'],json_encode($answers,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),$signer?:null,substr((string)($_SERVER['REMOTE_ADDR']??''),0,45),substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,500),$now]);$submissionId=(int)$pdo->lastInsertId();if($submissionId<1){$q=$pdo->prepare('SELECT id FROM form_submissions WHERE request_id=?');$q->execute([$r['id']]);$submissionId=(int)$q->fetchColumn();}$pdo->prepare('INSERT INTO notifications(clinic_id,user_id,type,title,message,created_at) VALUES(?,?,?,?,?,?)')->execute([$r['clinic_id'],null,'success','Patient form completed',$r['first_name'].' '.$r['last_name'].' completed '.$r['template_name'].'.',$now]);$pdo->commit();$done=true;}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();if($e->getMessage()==='form_already_completed')$done=true;else $error='We could not save your form. Please try again.';}
        }
    }
    public_patient_shell_start($r['template_name']??'Secure patient form',$r['clinic_name']??'Clinivexa'); ?>
    <section class="patient-public-card"><?php if(!$r||$expired||empty($r['template_active'])):?><div class="booking-result"><span>!</span><h1>Form unavailable</h1><p>This secure form link is invalid, expired, or no longer active. Please contact the clinic.</p></div><?php elseif($done): $portal=patient_portal_url($pdo,(int)$r['patient_id'],(string)($r['preferred_language']??'en'));?><div class="public-brand patient-public-brand"><img class="brand-logo-icon public-brand-icon" src="assets/brand/clinivexa-logo-icon.png" alt=""><div><strong><?=e($r['clinic_name'])?></strong><small>Secure patient forms</small></div></div><div class="booking-result success"><span>✓</span><h1>Form completed</h1><p><?=e($r['completion_message']?:'Thank you. Your information was securely sent to the clinic.')?></p><?php if($portal):?><a class="btn primary" href="<?=e($portal)?>">Open my patient portal</a><?php endif;?></div><?php else:?><div class="public-brand patient-public-brand"><img class="brand-logo-icon public-brand-icon" src="assets/brand/clinivexa-logo-icon.png" alt=""><div><strong><?=e($r['clinic_name'])?></strong><small>Secure patient form</small></div><?php render_language_picker('public-language-picker');?></div><div class="patient-form-intro"><span class="eyebrow">PRIVATE PATIENT FORM</span><h1><?=e($r['template_name'])?></h1><p><?=e($r['template_description']?:'Please complete this form before your appointment. Your answers are sent securely to the clinic.')?></p><div class="patient-form-context"><span><?=e($r['first_name'].' '.$r['last_name'])?></span><?php if($r['service_name']):?><span><?=e($r['service_name'])?></span><?php endif;?><?php if($r['appointment_starts_at']):?><span><?=e(format_date_local($r['appointment_starts_at'],true))?></span><?php endif;?></div></div><?php if($error):?><div class="alert error"><?=e($error)?></div><?php endif;?><form method="post" class="patient-smart-form"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><?php foreach(form_template_fields($r) as $f):?><label class="smart-question"><span><?=e($f['label'])?><?=$f['required']?'<b>*</b>':''?></span><?php if($f['help']):?><small><?=e($f['help'])?></small><?php endif;?><?php $name='answer['.$f['key'].']'; if($f['type']==='textarea'):?><textarea name="<?=e($name)?>" <?=$f['required']?'required':''?>><?=e($_POST['answer'][$f['key']]??'')?></textarea><?php elseif($f['type']==='yes_no'):?><select name="<?=e($name)?>" <?=$f['required']?'required':''?>><option value="">Select</option><option value="Yes">Yes</option><option value="No">No</option></select><?php elseif($f['type']==='select'):?><select name="<?=e($name)?>" <?=$f['required']?'required':''?>><option value="">Select</option><?php foreach($f['options'] as $o):?><option value="<?=e($o)?>"><?=e($o)?></option><?php endforeach;?></select><?php elseif($f['type']==='checkbox'):?><div class="smart-options"><?php foreach($f['options'] as $o):?><label><input type="checkbox" name="<?=e($name)?>[]" value="<?=e($o)?>"><span><?=e($o)?></span></label><?php endforeach;?></div><?php else:$type=in_array($f['type'],['date','number','email'],true)?$f['type']:($f['type']==='phone'?'tel':'text');?><input type="<?=$type?>" name="<?=e($name)?>" value="<?=e($_POST['answer'][$f['key']]??'')?>" <?=$f['required']?'required':''?>><?php endif;?></label><?php endforeach;?><?php if(!empty($r['require_signature'])):?><div class="smart-signature"><label>Full legal name as electronic signature<input name="signer_name" required value="<?=e($_POST['signer_name']??($r['first_name'].' '.$r['last_name']))?>"></label><p>By submitting, I confirm that the information above is accurate to the best of my knowledge. Submission time and IP address are recorded.</p></div><?php endif;?><button class="btn primary full" type="submit">Submit securely</button><p class="public-security">Private and encrypted in transit · Only <?=e($r['clinic_name'])?> can access your response.</p></form><?php endif;?></section>
    <?php public_patient_shell_end();
}

function page_patient_portal(PDO $pdo,string $token): void {
    $p=patient_portal_lookup($pdo,$token);if($p&&!empty($p['clinic_timezone']))date_default_timezone_set(valid_timezone((string)$p['clinic_timezone']));
    public_patient_shell_start('My patient portal',$p['clinic_name']??'Clinivexa');
    if(!$p):?><section class="patient-public-card"><div class="booking-result"><span>!</span><h1>Portal unavailable</h1><p>This private portal link is invalid. Please contact your clinic for a new link.</p></div></section><?php public_patient_shell_end();return;endif;
    $pid=(int)$p['id'];$cid=(int)$p['clinic_id'];
    $q=$pdo->prepare("SELECT a.*,s.name service_name,pr.name professional_name,l.name location_name,l.address location_address FROM appointments a JOIN services s ON s.id=a.service_id AND s.clinic_id=a.clinic_id JOIN professionals pr ON pr.id=a.professional_id AND pr.clinic_id=a.clinic_id LEFT JOIN locations l ON l.id=a.location_id AND l.clinic_id=a.clinic_id WHERE a.patient_id=? AND a.clinic_id=? ORDER BY a.starts_at DESC LIMIT 100");$q->execute([$pid,$cid]);$appointments=$q->fetchAll();
    $upcoming=array_values(array_filter($appointments,fn($a)=>strtotime($a['starts_at'])>=time()&&!in_array($a['status'],['cancelled','no_show'],true)));$past=array_values(array_filter($appointments,fn($a)=>strtotime($a['starts_at'])<time()||in_array($a['status'],['cancelled','no_show'],true)));
    $q=$pdo->prepare("SELECT fr.*,ft.name template_name FROM form_requests fr JOIN form_templates ft ON ft.id=fr.template_id AND ft.clinic_id=fr.clinic_id WHERE fr.patient_id=? AND fr.clinic_id=? ORDER BY fr.id DESC");$q->execute([$pid,$cid]);$forms=$q->fetchAll();
    $q=$pdo->prepare("SELECT s.id,s.invoice_number,s.currency,s.total,s.status,s.created_at,COALESCE((SELECT SUM(amount) FROM payments py WHERE py.sale_id=s.id AND py.status='completed'),0)-COALESCE((SELECT SUM(r.amount) FROM refunds r JOIN payments py2 ON py2.id=r.payment_id WHERE py2.sale_id=s.id),0) paid FROM sales s WHERE s.patient_id=? AND s.clinic_id=? ORDER BY s.id DESC LIMIT 50");$q->execute([$pid,$cid]);$invoices=$q->fetchAll();
    $packages=[];try{$q=$pdo->prepare("SELECT pp.*,pk.name package_name FROM patient_packages pp JOIN packages pk ON pk.id=pp.package_id AND pk.clinic_id=pp.clinic_id WHERE pp.patient_id=? AND pp.clinic_id=? ORDER BY pp.id DESC");$q->execute([$pid,$cid]);$packages=$q->fetchAll();}catch(Throwable $e){}
    $documents=[];try{$q=$pdo->prepare("SELECT cl.id,cl.title,cl.original_name,MAX(cs.signed_at) signed_at FROM contract_links cl JOIN contract_signatures cs ON cs.contract_link_id=cl.id AND cs.clinic_id=cl.clinic_id WHERE cl.patient_id=? AND cl.clinic_id=? GROUP BY cl.id,cl.title,cl.original_name ORDER BY signed_at DESC LIMIT 20");$q->execute([$pid,$cid]);$documents=$q->fetchAll();}catch(Throwable $e){}
    $pendingForms=count(array_filter($forms,fn($f)=>$f['status']!=='completed'));
    $phoneHref=preg_replace('/[^0-9+]/','',(string)($p['clinic_phone']??''));$wa=preg_replace('/\D/','',(string)($p['clinic_whatsapp']??''));
    ?>
    <section class="patient-portal-hero"><div class="patient-portal-brand"><img class="brand-logo-icon" src="assets/brand/clinivexa-logo-icon.png" alt=""><div><span>MY CLINIVEXA</span><strong><?=e($p['clinic_name'])?></strong></div></div><?php render_language_picker('public-language-picker');?><div class="portal-welcome"><div><span class="eyebrow">PRIVATE PATIENT PORTAL</span><h1>Hello, <?=e($p['first_name'])?></h1><p>Appointments, forms, packages and billing in one secure place.</p></div><div class="portal-quick-actions"><?php if(!empty($p['clinic_slug'])):?><a class="btn primary" href="<?=e(app_base_url().'/index.php?page=book_clinic&clinic='.rawurlencode($p['clinic_slug']).'&lang='.rawurlencode(current_language()))?>">Book appointment</a><?php endif;?><?php if($phoneHref):?><a class="btn" href="tel:<?=e($phoneHref)?>">Call clinic</a><?php endif;?><?php if($wa):?><a class="btn" target="_blank" rel="noopener" href="https://wa.me/<?=e($wa)?>">WhatsApp</a><?php endif;?></div></div><div class="portal-summary"><div><strong><?=count($upcoming)?></strong><span>Upcoming</span></div><div><strong><?=$pendingForms?></strong><span>Forms to complete</span></div><div><strong><?=count(array_filter($packages,fn($x)=>$x['status']==='active'))?></strong><span>Active packages</span></div></div></section>
    <div class="patient-portal-grid"><section class="patient-public-card portal-section portal-wide"><div class="card-head"><div><span class="card-kicker">YOUR SCHEDULE</span><h2>Upcoming appointments</h2></div></div><?php if(!$upcoming):?><div class="empty-state"><strong>No upcoming appointments</strong><p>Use Online Booking to request your next visit.</p></div><?php endif;?><div class="portal-appointment-list"><?php foreach(array_reverse($upcoming) as $a):$manage=appointment_manage_url($pdo,(int)$a['id'],current_language());$cal='';?><article><div class="portal-date"><strong><?=e(date('d',strtotime($a['starts_at'])))?></strong><span><?=e(date('M',strtotime($a['starts_at'])))?></span></div><div class="portal-appointment-main"><strong><?=e($a['service_name'])?></strong><span><?=e(format_date_local($a['starts_at'],true))?> · <?=e($a['professional_name'])?></span><small><?=e($a['location_name']?:'Clinic')?><?=!empty($a['location_address'])?' · '.e($a['location_address']):''?></small></div><div class="portal-appointment-actions"><?=status_badge($a['status'])?><?php if($manage):?><a class="btn small primary" href="<?=e($manage)?>">Manage</a><?php endif;?><?php if($cal):?><a class="btn small" href="<?=e($cal)?>">Calendar</a><?php endif;?></div></article><?php endforeach;?></div></section>
    <section class="patient-public-card portal-section"><div class="card-head"><div><span class="card-kicker">BEFORE YOUR VISIT</span><h2>Forms</h2></div></div><div class="portal-list"><?php if(!$forms):?><p class="empty">No forms assigned.</p><?php endif;?><?php foreach(array_slice($forms,0,8) as $f):?><div><span><strong><?=e($f['template_name'])?></strong><small><?=e(ucfirst($f['status']))?></small></span><?php if($f['status']==='completed'):?><span class="badge badge-completed">Completed</span><?php else:?><a class="btn small primary" href="<?=e(patient_form_request_url($f['token'],current_language()))?>">Complete</a><?php endif;?></div><?php endforeach;?></div></section>
    <section class="patient-public-card portal-section"><div class="card-head"><div><span class="card-kicker">VALUE & VISITS</span><h2>Packages</h2></div></div><div class="portal-list"><?php if(!$packages):?><p class="empty">No packages on your account.</p><?php endif;?><?php foreach(array_slice($packages,0,8) as $pk):$remaining=max(0,(int)$pk['sessions_total']-(int)$pk['sessions_used']);?><div><span><strong><?=e($pk['package_name'])?></strong><small><?=e($pk['status']==='active'?$remaining.' sessions remaining':ucfirst($pk['status']))?></small></span><strong><?=$remaining?> / <?=(int)$pk['sessions_total']?></strong></div><?php endforeach;?></div></section>
    <section class="patient-public-card portal-section"><div class="card-head"><div><span class="card-kicker">VISIT HISTORY</span><h2>Recent visits</h2></div></div><div class="portal-list"><?php if(!$past):?><p class="empty">No past appointments yet.</p><?php endif;?><?php foreach(array_slice($past,0,8) as $a):?><div><span><strong><?=e($a['service_name'])?></strong><small><?=e(format_date_local($a['starts_at'],true))?> · <?=e($a['professional_name'])?></small></span><?=status_badge($a['status'])?></div><?php endforeach;?></div></section>
    <section class="patient-public-card portal-section"><div class="card-head"><div><span class="card-kicker">SIGNED DOCUMENTS</span><h2>Documents</h2></div></div><div class="portal-list"><?php if(!$documents):?><p class="empty">No signed documents yet.</p><?php endif;?><?php foreach($documents as $d):?><div><span><strong><?=e($d['title'])?></strong><small><?=e($d['signed_at']?format_date_local($d['signed_at'],true):$d['original_name'])?></small></span><a class="btn small" target="_blank" rel="noopener" href="<?=e(app_base_url().'/index.php?page=patient_document&token='.rawurlencode($token).'&id='.(int)$d['id'])?>">View PDF</a></div><?php endforeach;?></div></section>
    <section class="patient-public-card portal-section portal-wide"><div class="card-head"><div><span class="card-kicker">BILLING</span><h2>Invoices & balances</h2><p>Clinivexa shows your clinic billing history. Payment is completed directly with the clinic.</p></div></div><div class="table-wrap"><table><thead><tr><th>Invoice</th><th>Date</th><th>Total</th><th>Paid</th><th>Balance</th></tr></thead><tbody><?php if(!$invoices):?><tr><td colspan="5" class="empty">No invoices yet.</td></tr><?php endif;?><?php foreach($invoices as $s):$bal=max(0,(float)$s['total']-(float)$s['paid']);?><tr><td><strong><?=e($s['invoice_number'])?></strong></td><td><?=e(date('M j, Y',strtotime($s['created_at'])))?></td><td><?=money((float)$s['total'],$s['currency'])?></td><td><?=money((float)$s['paid'],$s['currency'])?></td><td><strong><?=money($bal,$s['currency'])?></strong></td></tr><?php endforeach;?></tbody></table></div></section></div>
    <section class="portal-clinic-card"><div><strong><?=e($p['clinic_name'])?></strong><?php if($p['clinic_description']):?><p><?=e($p['clinic_description'])?></p><?php endif;?></div><div class="portal-clinic-links"><?php if($p['clinic_email']):?><a href="mailto:<?=e($p['clinic_email'])?>"><?=e($p['clinic_email'])?></a><?php endif;?><?php if($p['clinic_phone']):?><a href="tel:<?=e($phoneHref)?>"><?=e($p['clinic_phone'])?></a><?php endif;?><?php if($p['clinic_website']):?><a target="_blank" rel="noopener" href="<?=e($p['clinic_website'])?>">Website</a><?php endif;?></div></section>
    <?php public_patient_shell_end();
}

function page_public_waitlist(PDO $pdo,string $slug): void {
    $q=$pdo->prepare("SELECT * FROM clinics WHERE slug=? AND status='active' AND subscription_status IN ('trial','active','past_due') LIMIT 1");$q->execute([$slug]);$clinic=$q->fetch();$success=false;$error='';
    if($clinic&&!empty($clinic['timezone']))date_default_timezone_set(valid_timezone((string)$clinic['timezone']));
    $serviceId=(int)($_POST['service_id']??$_GET['service_id']??0);$locationId=(int)($_POST['location_id']??$_GET['location_id']??0);$professionalId=(int)($_POST['professional_id']??$_GET['professional_id']??0);
    if($clinic&&$_SERVER['REQUEST_METHOD']==='POST'){
      verify_csrf();$name=trim((string)($_POST['patient_name']??''));$email=trim((string)($_POST['email']??''));$phone=trim((string)($_POST['phone']??''));$from=(string)($_POST['date_from']??date('Y-m-d'));$to=(string)($_POST['date_to']??date('Y-m-d',strtotime('+30 days')));$pref=(string)($_POST['time_preference']??'any');
      if($name===''||$serviceId<1||($email===''&&$phone==='')||!in_array($pref,['any','morning','afternoon','evening'],true)||!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/D',$from)||!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/D',$to)||!($fromDate=DateTime::createFromFormat('!Y-m-d',$from))||$fromDate->format('Y-m-d')!==$from||!($toDate=DateTime::createFromFormat('!Y-m-d',$to))||$toDate->format('Y-m-d')!==$to||$from<date('Y-m-d')||$to<$from||$to>date('Y-m-d',strtotime('+365 days'))||empty($_POST['consent']))$error='Please complete all required fields.';
      elseif($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))$error='Enter a valid email address.';
      else{
        $q=$pdo->prepare('SELECT COUNT(*) FROM services WHERE id=? AND clinic_id=? AND active=1');$q->execute([$serviceId,$clinic['id']]);
        $serviceValid=(int)$q->fetchColumn()>0;$locationValid=true;$professionalValid=true;
        if($locationId){$vl=$pdo->prepare('SELECT COUNT(*) FROM locations WHERE id=? AND clinic_id=? AND active=1');$vl->execute([$locationId,$clinic['id']]);$locationValid=(int)$vl->fetchColumn()>0;}
        if($professionalId){$vp=$pdo->prepare('SELECT COUNT(*) FROM professionals WHERE id=? AND clinic_id=? AND active=1');$vp->execute([$professionalId,$clinic['id']]);$professionalValid=(int)$vp->fetchColumn()>0;}
        if(!$serviceValid)$error='This service is unavailable.';
        elseif(!$locationValid)$error='This location is unavailable.';
        elseif(!$professionalValid)$error='This professional is unavailable.';
        elseif($professionalId&&!waitlist_professional_matches($pdo,(int)$clinic['id'],$professionalId,$serviceId,$locationId))$error='This professional is not available for the selected service and location.';
        else{
          $pid=null;if($email!==''){$q=$pdo->prepare('SELECT id FROM patients WHERE clinic_id=? AND email=? LIMIT 1');$q->execute([$clinic['id'],$email]);$pid=(int)($q->fetchColumn()?:0)?:null;}
          $token=bin2hex(random_bytes(32));$now=date('Y-m-d H:i:s');$pdo->prepare('INSERT INTO waitlist_entries(clinic_id,patient_id,service_id,location_id,professional_id,patient_name,email,phone,preferred_language,date_from,date_to,time_preference,notes,status,token,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$clinic['id'],$pid,$serviceId,$locationId?:null,$professionalId?:null,$name,$email?:null,$phone?:null,current_language(),$from,$to,$pref,trim((string)($_POST['notes']??'')),'waiting',$token,$now,$now]);$pdo->prepare('INSERT INTO notifications(clinic_id,user_id,type,title,message,created_at) VALUES(?,?,?,?,?,?)')->execute([$clinic['id'],null,'info','New waitlist request',$name.' joined the waitlist.',date('Y-m-d H:i:s')]);$success=true;
        }
      }
    }
    $services=[];$locations=[];$pros=[];if($clinic){$q=$pdo->prepare('SELECT id,name FROM services WHERE clinic_id=? AND active=1 ORDER BY name');$q->execute([$clinic['id']]);$services=$q->fetchAll();$q=$pdo->prepare('SELECT id,name FROM locations WHERE clinic_id=? AND active=1 ORDER BY name');$q->execute([$clinic['id']]);$locations=$q->fetchAll();$q=$pdo->prepare('SELECT id,name FROM professionals WHERE clinic_id=? AND active=1 ORDER BY name');$q->execute([$clinic['id']]);$pros=$q->fetchAll();}
    public_patient_shell_start('Join waitlist',$clinic['name']??'Clinivexa'); ?>
    <section class="patient-public-card"><?php if(!$clinic):?><div class="booking-result"><span>!</span><h1>Waitlist unavailable</h1><p>Please contact the clinic directly.</p></div><?php elseif($success):?><div class="public-brand patient-public-brand"><img class="brand-logo-icon public-brand-icon" src="assets/brand/clinivexa-logo-icon.png" alt=""><div><strong><?=e($clinic['name'])?></strong><small>Smart waitlist</small></div></div><div class="booking-result success"><span>✓</span><h1>You’re on the waitlist</h1><p>If a matching appointment opens, the clinic can notify you so you can book it while it is still available.</p><a class="btn primary" href="<?=e(online_booking_public_url($clinic))?>">Check current availability</a></div><?php else:?><div class="public-brand patient-public-brand"><img class="brand-logo-icon public-brand-icon" src="assets/brand/clinivexa-logo-icon.png" alt=""><div><strong><?=e($clinic['name'])?></strong><small>Smart waitlist</small></div><?php render_language_picker('public-language-picker');?></div><div class="patient-form-intro"><span class="eyebrow">NO TIME THAT WORKS?</span><h1>Join the smart waitlist</h1><p>Tell the clinic what you are looking for. If a matching opening appears, you can receive an availability alert.</p></div><?php if($error):?><div class="alert error"><?=e($error)?></div><?php endif;?><form method="post" class="patient-smart-form"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><div class="form-grid"><?php select_rows('Service','service_id',$serviceId,$services,true);select_rows('Location preference','location_id',$locationId,$locations);select_rows('Professional preference','professional_id',$professionalId,$pros);field('Full name','patient_name',$_POST['patient_name']??'','text',true);field('Email','email',$_POST['email']??'','email');field('Phone','phone',$_POST['phone']??'');field('From date','date_from',$_POST['date_from']??($_GET['date']??date('Y-m-d')),'date',true);field('To date','date_to',$_POST['date_to']??date('Y-m-d',strtotime('+30 days')),'date',true);select_field('Time preference','time_preference',$_POST['time_preference']??'any',['any'=>'Any time','morning'=>'Morning','afternoon'=>'Afternoon','evening'=>'Evening']);textarea_field('Notes','notes',$_POST['notes']??'','wide');?></div><label class="privacy-check"><input type="checkbox" name="consent" value="1" required><span>I agree to be contacted by <?=e($clinic['name'])?> if an appointment opening becomes available.</span></label><button class="btn primary full" type="submit">Join smart waitlist</button></form><?php endif;?></section>
    <?php public_patient_shell_end();
}


function page_appointments(PDO $pdo): void {
    $canManage=has_permission('appointments.manage');
    $canStatus=has_permission('appointments.status')||$canManage;
    $filters=appointment_filter_params($_GET);extract($filters,EXTR_SKIP);
    $start=$view==='week'?date('Y-m-d',strtotime('monday this week',strtotime($date))):$date;
    $end=$view==='week'?date('Y-m-d',strtotime($start.' +6 days')):$date;
    $label=$view==='week'?format_date_local($start).' – '.format_date_local($end):format_date_local($date);
    $prev=date('Y-m-d',strtotime($start.($view==='week'?' -7 days':' -1 day')));
    $next=date('Y-m-d',strtotime($start.($view==='week'?' +7 days':' +1 day')));
    $rows=appointment_filtered_rows($pdo,$filters);
    $statusOptions=['pending'=>'Pending','confirmed'=>'Confirmed','arrived'=>'Arrived','in_consultation'=>'In consultation','completed'=>'Completed','cancelled'=>'Cancelled','no_show'=>'No-show'];
    $counts=array_fill_keys(array_keys($statusOptions),0);
    foreach($rows as $row) if(isset($counts[$row['status']])) $counts[$row['status']]++;
    $inCare=$counts['arrived']+$counts['in_consultation'];
    $providers=$pdo->prepare('SELECT id,name FROM professionals WHERE clinic_id=? ORDER BY name');$providers->execute([clinic_id()]);
    $branches=$pdo->prepare('SELECT id,name FROM locations WHERE clinic_id=? ORDER BY name');$branches->execute([clinic_id()]);
    $patients=$pdo->prepare("SELECT id,CONCAT(first_name,' ',last_name) name FROM patients WHERE clinic_id=? ORDER BY first_name,last_name");$patients->execute([clinic_id()]);$patientOptions=$patients->fetchAll();
    $serviceQ=$pdo->prepare('SELECT id,name,duration_minutes FROM services WHERE clinic_id=? AND active=1 ORDER BY name');$serviceQ->execute([clinic_id()]);$serviceOptions=$serviceQ->fetchAll();
    $roomQ=$pdo->prepare('SELECT id,CONCAT(name," · ",room_type) name FROM rooms WHERE clinic_id=? AND active=1 ORDER BY name');$roomQ->execute([clinic_id()]);$roomOptions=$roomQ->fetchAll();
    $providerOptions=$pdo->prepare('SELECT id,name FROM professionals WHERE clinic_id=? AND active=1 ORDER BY name');$providerOptions->execute([clinic_id()]);$providerOptions=$providerOptions->fetchAll();
    $locationOptions=$pdo->prepare('SELECT id,name FROM locations WHERE clinic_id=? AND active=1 ORDER BY name');$locationOptions->execute([clinic_id()]);$locationOptions=$locationOptions->fetchAll();
    $hasFilters=$professional||$location||$status_filter!==''||$q!=='';
    ?>
    <section class="appointments-v38">
      <div class="page-title appointments-heading"><div><span class="eyebrow">SCHEDULING</span><h1>Appointments</h1><p>Manage the day quickly without opening every appointment.</p></div><?php if($canManage):?><a class="btn primary appointment-create-btn" href="<?=e(url('appointment_form'))?>">+ New appointment</a><?php endif;?></div>
      <div class="appointment-overview-strip appointment-metric-grid appointment-metric-grid-v38">
          <?php foreach([['Total',count($rows),'calendar','total'],['Pending',$counts['pending'],'schedule','pending'],['Confirmed',$counts['confirmed'],'check','confirmed'],['In care',$inCare,'clinical','care'],['Completed',$counts['completed'],'check','completed']] as [$name,$value,$icon,$kind]):?>
          <article class="appointment-metric metric-<?=e($kind)?>"><span class="appointment-metric-icon"><?=icon_svg($icon)?></span><div><small><?=e($name)?></small><strong><?=$value?></strong></div></article>
          <?php endforeach;?>
      </div>
      <div class="appointment-toolbar card">
        <div class="schedule-control appointment-date-bar">
            <nav class="view-tabs" aria-label="Calendar view"><?php foreach(['day'=>'Day','week'=>'Week'] as $key=>$text):?><a class="<?=$view===$key?'active':''?>" <?=$view===$key?'aria-current="page"':''?> href="<?=e(url('appointments',array_replace($filters,['view'=>$key])))?>"><?=e($text)?></a><?php endforeach;?></nav>
            <div class="date-navigation"><a class="icon-btn" href="<?=e(url('appointments',array_replace($filters,['date'=>$prev])))?>" aria-label="Previous">‹</a><strong><?=e($label)?></strong><a class="icon-btn" href="<?=e(url('appointments',array_replace($filters,['date'=>$next])))?>" aria-label="Next">›</a><a class="btn small" href="<?=e(url('appointments',array_replace($filters,['date'=>date('Y-m-d')])))?>">Today</a></div>
            <form class="schedule-date-picker" method="get"><input type="hidden" name="page" value="appointments"><?php foreach($filters as $key=>$value):if($key==='date')continue;?><input type="hidden" name="<?=e($key)?>" value="<?=e((string)$value)?>"><?php endforeach;?><input type="date" name="date" aria-label="Appointment date" value="<?=e($date)?>"><button class="btn small" type="submit">Go</button></form>
        </div>
        <form method="get" class="schedule-filter appointment-filter-v38" role="search" aria-label="Filter appointments">
            <input type="hidden" name="page" value="appointments"><input type="hidden" name="date" value="<?=e($date)?>"><input type="hidden" name="view" value="<?=e($view)?>">
            <label>Search appointments<input type="search" name="q" placeholder="Patient, service or professional" value="<?=e($q)?>" maxlength="120"></label>
            <label>Professional<select name="professional"><option value="0">All professionals</option><?php foreach($providers as $provider):?><option value="<?=(int)$provider['id']?>" <?=$professional===(int)$provider['id']?'selected':''?>><?=e($provider['name'])?></option><?php endforeach;?></select></label>
            <label>Location<select name="location"><option value="0">All locations</option><?php foreach($branches as $branch):?><option value="<?=(int)$branch['id']?>" <?=$location===(int)$branch['id']?'selected':''?>><?=e($branch['name'])?></option><?php endforeach;?></select></label>
            <label>Status<select name="status_filter"><option value="">All statuses</option><?php foreach($statusOptions as $key=>$text):?><option value="<?=e($key)?>" <?=$status_filter===$key?'selected':''?>><?=e($text)?></option><?php endforeach;?></select></label>
            <div class="filter-actions"><button class="btn primary" type="submit">Apply filters</button><?php if($hasFilters):?><a class="btn small" href="<?=e(url('appointments',['date'=>$date,'view'=>$view]))?>">Clear</a><?php endif;?></div>
        </form>
      </div>
      <?php if($hasFilters):?><p class="schedule-results"><strong><?=count($rows)?></strong> matching appointments. Summary counts reflect these filters.</p><?php endif;?>
      <div class="appointment-list-v38">
      <?php if(!$rows):?><div class="card empty-state premium-empty"><span><?=icon_svg('calendar','empty-icon')?></span><strong><?=$hasFilters?'No appointments match your filters':'Your schedule is clear'?></strong><p><?=$hasFilters?'Try another professional, location or status.':'No appointments are booked for this date range.'?></p><?php if($hasFilters):?><a class="btn" href="<?=e(url('appointments',['date'=>$date,'view'=>$view]))?>">Clear filters</a><?php elseif($canManage):?><a class="btn primary" href="<?=e(url('appointment_form'))?>">Create appointment</a><?php endif;?></div><?php endif;?>
      <?php $lastDay='';foreach($rows as $r):$day=date('Y-m-d',strtotime($r['starts_at']));if($view==='week'&&$day!==$lastDay):?><div class="schedule-day-divider appointment-day-divider-v38"><strong><?=e(format_date_local($day))?></strong></div><?php $lastDay=$day;endif;?>
        <article class="appointment-card-v38 status-<?=e($r['status'])?>">
          <div class="appointment-time-v38"><strong><?=e(format_time_local($r['starts_at']))?></strong><span><?=e(format_time_local($r['ends_at']))?></span></div>
          <div class="appointment-person-v38">
            <span class="timeline-avatar" data-i18n-skip><?=e(initials($r['patient']))?></span>
            <div class="appointment-patient-copy" data-i18n-skip><strong><?=e($r['patient'])?></strong><span><?=e($r['service'])?></span></div>
          </div>
          <div class="appointment-meta-v38">
            <span><b>Professional</b><?=e($r['professional'])?></span>
            <?php if(!empty($r['location_name'])):?><span><b>Location</b><?=e($r['location_name'])?></span><?php endif;?>
            <?php if(!empty($r['room'])):?><span><b>Room</b><?=e($r['room'])?></span><?php endif;?>
          </div>
          <div class="appointment-current-status-v38"><?=status_badge($r['status'])?></div>
          <div class="appointment-actions-v38">
            <?php if($canStatus):?>
            <form method="post" class="status-form appointment-status-form-v38" data-current-status="<?=e($r['status'])?>">
              <input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="action" value="update_status"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><?php foreach($filters as $key=>$value):?><input type="hidden" name="return_<?=e($key)?>" value="<?=e((string)$value)?>"><?php endforeach;?>
              <label for="appointment-status-<?=(int)$r['id']?>"><span>Quick status</span><select id="appointment-status-<?=(int)$r['id']?>" name="status"><?php foreach($statusOptions as $key=>$text):?><option value="<?=e($key)?>" <?=$key===$r['status']?'selected':''?>><?=e($text)?></option><?php endforeach;?></select></label>
              <button class="btn primary appointment-status-save" type="submit"><span>Save status</span></button>
            </form>
            <?php endif;?>
            <?php if($canManage):?>
            <details class="appointment-inline-editor appointment-inline-editor-v38"><summary class="btn appointment-details-trigger">Edit details</summary><form method="post" class="appointment-inline-form"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="action" value="save_appointment"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><label>Patient<select name="patient_id" required><?php foreach($patientOptions as $opt):?><option value="<?=(int)$opt['id']?>" <?=(int)$opt['id']===(int)$r['patient_id']?'selected':''?>><?=e($opt['name'])?></option><?php endforeach;?></select></label><label>Professional<select name="professional_id" required><?php foreach($providerOptions as $opt):?><option value="<?=(int)$opt['id']?>" <?=(int)$opt['id']===(int)$r['professional_id']?'selected':''?>><?=e($opt['name'])?></option><?php endforeach;?></select></label><label>Service<select name="service_id" required><?php foreach($serviceOptions as $opt):?><option value="<?=(int)$opt['id']?>" <?=(int)$opt['id']===(int)$r['service_id']?'selected':''?>><?=e($opt['name'])?> · <?=(int)$opt['duration_minutes']?> min</option><?php endforeach;?></select></label><label>Location<select name="location_id"><option value="">Select</option><?php foreach($locationOptions as $opt):?><option value="<?=(int)$opt['id']?>" <?=(int)$opt['id']===(int)$r['location_id']?'selected':''?>><?=e($opt['name'])?></option><?php endforeach;?></select></label><label>Room<select name="room_id"><option value="">Select</option><?php foreach($roomOptions as $opt):?><option value="<?=(int)$opt['id']?>" <?=(int)$opt['id']===(int)$r['room_id']?'selected':''?>><?=e($opt['name'])?></option><?php endforeach;?></select></label><label>Start date and time<input type="datetime-local" name="starts_at" required value="<?=e(date('Y-m-d\TH:i',strtotime($r['starts_at'])))?>"></label><label>Status<select name="status"><?php foreach($statusOptions as $key=>$text):?><option value="<?=e($key)?>" <?=$key===$r['status']?'selected':''?>><?=e($text)?></option><?php endforeach;?></select></label><label>Other room / equipment<input name="room" value="<?=e((string)$r['room'])?>"></label><label class="wide">Notes<textarea name="notes"><?=e((string)$r['notes'])?></textarea></label><div class="appointment-inline-actions"><button class="btn primary small" type="submit">Save changes</button><a class="btn small" href="<?=e(url('appointment_form',['id'=>$r['id']]))?>">Open full page</a></div></form></details>
            <form method="post" class="appointment-calendar-revoke" onsubmit="return confirm('Revoke calendar links for this appointment?')"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="action" value="revoke_appointment_calendar_links"><input type="hidden" name="appointment_id" value="<?=(int)$r['id']?>"><button class="btn small danger" type="submit">Revoke calendar links</button></form>
            <?php endif;?>
          </div>
        </article>
      <?php endforeach;?>
      </div>
    </section>
    <script>
    (()=>{
      document.querySelectorAll('.appointment-status-form-v38').forEach((form)=>{
        const select=form.querySelector('select[name="status"]');
        const button=form.querySelector('.appointment-status-save');
        if(!select||!button)return;
        const current=form.dataset.currentStatus||'';
        const sync=()=>{
          button.classList.toggle('is-changed',select.value!==current);
          button.querySelector('span').textContent=select.value!==current?'Update status':'Save status';
        };
        select.addEventListener('change',sync);
        sync();
      });
    })();
    </script>
    <?php
}

function page_appointment_form(PDO $pdo): void {$id=(int)($_GET['id']??0);$r=['patient_id'=>'','professional_id'=>'','service_id'=>'','location_id'=>'','room_id'=>'','starts_at'=>date('Y-m-d\TH:i',strtotime('+1 hour')),'status'=>'pending','room'=>'','notes'=>''];if($id){$q=$pdo->prepare('SELECT * FROM appointments WHERE id=? AND clinic_id=?');$q->execute([$id,clinic_id()]);$r=$q->fetch()?:$r;$r['starts_at']=date('Y-m-d\TH:i',strtotime($r['starts_at']));}$patients=$pdo->query("SELECT id,CONCAT(first_name,' ',last_name) name FROM patients WHERE clinic_id=".clinic_id().' ORDER BY last_name')->fetchAll();$pros=$pdo->query('SELECT id,name FROM professionals WHERE clinic_id='.clinic_id().' AND active=1 ORDER BY name')->fetchAll();$services=$pdo->query('SELECT id,name,duration_minutes FROM services WHERE clinic_id='.clinic_id().' AND active=1 ORDER BY name')->fetchAll();$locations=$pdo->query('SELECT id,name FROM locations WHERE clinic_id='.clinic_id().' AND active=1 ORDER BY name')->fetchAll();$rooms=$pdo->query('SELECT id,CONCAT(name," · ",room_type) name FROM rooms WHERE clinic_id='.clinic_id().' AND active=1 ORDER BY name')->fetchAll();echo '<div class="page-title"><div><span class="eyebrow">CALENDAR</span><h1>'.($id?'Edit appointment':'New appointment').'</h1><p>Reserve a professional, location and room. Conflicts are checked automatically.</p></div><a class="btn" href="'.url('appointments').'">Back</a></div><form class="card form-card" method="post"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="save_appointment"><input type="hidden" name="id" value="'.$id.'"><div class="form-grid">';select_rows('Patient','patient_id',$r['patient_id'],$patients,true);select_rows('Professional','professional_id',$r['professional_id'],$pros,true);select_rows('Service','service_id',$r['service_id'],$services,true,true);select_rows('Location','location_id',$r['location_id'],$locations,true);select_rows('Room','room_id',$r['room_id'],$rooms);field('Start date and time','starts_at',$r['starts_at'],'datetime-local',true);select_field('Status','status',$r['status'],array_combine(['pending','confirmed','arrived','in_consultation','completed','cancelled','no_show'],['Pending','Confirmed','Arrived','In consultation','Completed','Cancelled','No-show']));field('Other room / equipment','room',$r['room']);textarea_field('Notes','notes',$r['notes'],'wide');echo '</div><div class="form-actions"><button class="btn primary">Save appointment</button></div></form>';}
function page_consent_fill(PDO $pdo): void {
    $pid=(int)($_GET['patient_id']??0);$tid=(int)($_GET['template_id']??0);$cid=clinic_id();
    $pq=$pdo->prepare('SELECT * FROM patients WHERE id=? AND clinic_id=? LIMIT 1');$pq->execute([$pid,$cid]);$p=$pq->fetch();
    $tq=$pdo->prepare('SELECT * FROM contract_links WHERE id=? AND clinic_id=? AND patient_id IS NULL AND active=1 LIMIT 1');$tq->execute([$tid,$cid]);$tpl=$tq->fetch();
    if(!$p||!$tpl){echo '<div class="card"><h2>Choose a patient and active consent PDF.</h2><a class="btn" href="'.url('patients').'">Back to patients</a></div>';return;}
    $full=trim((string)$p['first_name'].' '.(string)$p['last_name']);$idType=(string)($p['identity_document_type']??'');$idNumber=(string)($p['identity_document_number']??'');
    $merge=['name'=>$full,'first_name'=>(string)$p['first_name'],'last_name'=>(string)$p['last_name'],'email'=>(string)$p['email'],'phone'=>(string)$p['phone'],'address'=>(string)($p['address']??''),'city'=>(string)($p['city']??''),'state_region'=>(string)($p['state_region']??''),'postal_code'=>(string)($p['postal_code']??''),'country'=>(string)($p['country']??''),'date_of_birth'=>(string)($p['date_of_birth']??''),'gender'=>(string)($p['gender']??''),'id_type'=>$idType,'id_country'=>(string)($p['identity_document_country']??''),'id_number'=>$idNumber,'id_document'=>trim($idType.' '.$idNumber),'date'=>date('Y-m-d')];
    $sourceFile='index.php?page=contract_file&token='.rawurlencode((string)$tpl['token']);
    echo '<div class="page-title"><div><span class="eyebrow">PATIENT RECORD · CONSENT</span><h1>Create filled PDF</h1><p>'.e($tpl['title']).' · '.e($full).'</p></div><a class="btn" href="'.url('patient_clinical',['id'=>$pid]).'">Back to patient</a></div>';
    echo '<section class="card form-card"><div class="card-head"><div><span class="card-kicker">PATIENT INFORMATION</span><h2>Review this PDF before saving</h2><p>Clinivexa detects common patient labels in the PDF and fills them from this record. The uploaded template is never changed.</p></div></div><div class="contract-details">';
    foreach([['Patient',$full],['Date of birth',$merge['date_of_birth']],['ID document',$merge['id_document']],['Address',implode(', ',array_filter([$merge['address'],$merge['city'],$merge['state_region'],$merge['postal_code'],$merge['country']]))],['Phone',$merge['phone']]] as [$label,$value])echo '<span><b>'.e($label).'</b>'.e($value?:'—').'</span>';
    echo '</div><div id="consent-fill-preview" class="consent-fill-preview"><p>Reading the PDF and locating patient fields…</p></div><form method="post" enctype="multipart/form-data" id="filled-consent-form"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="save_filled_consent"><input type="hidden" name="patient_id" value="'.$pid.'"><input type="hidden" name="template_id" value="'.$tid.'"><input type="hidden" name="field_map_json" id="detected-signature-map"><input type="file" name="generated_pdf" id="generated-consent-pdf" accept="application/pdf" hidden><div class="form-actions"><button type="button" class="btn" id="download-filled-consent" disabled>Download preview</button><button type="submit" class="btn primary" id="save-filled-consent" disabled>Save new PDF to patient</button></div><p id="consent-fill-error" class="alert error" hidden></p><p id="consent-fill-summary" class="alert" hidden></p></form></section>';
    echo '<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script><script src="https://unpkg.com/pdf-lib@1.17.1/dist/pdf-lib.min.js"></script><script>(async()=>{const values='.json_encode($merge,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).',source='.json_encode($sourceFile,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).',preview=document.getElementById("consent-fill-preview"),err=document.getElementById("consent-fill-error"),summary=document.getElementById("consent-fill-summary"),save=document.getElementById("save-filled-consent"),download=document.getElementById("download-filled-consent"),mapInput=document.getElementById("detected-signature-map"),fileInput=document.getElementById("generated-consent-pdf"),form=document.getElementById("filled-consent-form");let blob=null;const norm=s=>String(s||"").normalize("NFD").replace(/[\\u0300-\\u036f]/g,"").toLowerCase().replace(/[^a-z0-9/ ]/g," ").replace(/\\s+/g," ").trim();const rules=[{type:"date_of_birth",rx:/fecha de nacimiento|date of birth|\\bdob\\b/},{type:"id_document",rx:/dni\\s*\\/?\\s*nie|pasaporte|passport|documento de identidad|identification document|id document|numero de identificacion/},{type:"address",rx:/domicilio|direccion|address/},{type:"city",rx:/poblacion|localidad|municipio|city|town/},{type:"phone",rx:/telefono|phone|movil/},{type:"email",rx:/correo electronico|email/},{type:"gender",rx:/sexo|genero|gender/},{type:"name",rx:/nombre del paciente|nombre completo|nombre y apellidos|patient name|full name/},{type:"date",rx:/^(fecha|date) ?$/}];function findType(text){const n=norm(text);if(/firma del (paciente|usuario)|patient signature|signature of the patient/.test(n))return"signature";if(/firma del (medico|doctor|profesional)|doctor signature|physician signature/.test(n))return"doctor_signature";for(const r of rules)if(r.rx.test(n))return r.type;return""}function safeName(s){return String(s).normalize("NFD").replace(/[\\u0300-\\u036f]/g,"").replace(/[^A-Za-z0-9._ -]+/g,"-").trim().slice(0,150)}try{if(!window.PDFLib||!window.pdfjsLib)throw new Error("The PDF tools could not load. Check the internet connection and reload.");const response=await fetch(source,{credentials:"same-origin"});if(!response.ok)throw new Error("Could not load the blank consent PDF.");const bytes=new Uint8Array(await response.arrayBuffer()),pdfjs=await pdfjsLib.getDocument({data:bytes}).promise,{PDFDocument,StandardFonts,rgb}=PDFLib,doc=await PDFDocument.load(bytes),font=await doc.embedFont(StandardFonts.Helvetica),pages=doc.getPages(),detected=[],signatureMap=[],seen=new Set();for(let pn=1;pn<=pdfjs.numPages;pn++){const page=await pdfjs.getPage(pn),vp=page.getViewport({scale:1}),content=await page.getTextContent();for(const item of content.items){if(!item.str||!item.str.trim())continue;const type=findType(item.str);if(!type||seen.has(type))continue;const tx=pdfjsLib.Util.transform(vp.transform,item.transform),x=tx[4],baseline=tx[5],fontH=Math.max(8,Math.hypot(tx[2],tx[3]));if(type==="signature"||type==="doctor_signature"){const field={type,page:pn,x:Math.max(0,x/vp.width),y:Math.min(.92,(baseline+fontH*.65)/vp.height),w:.36,h:.095};signatureMap.push(field);seen.add(type);continue}const value=String(values[type]||"").trim();if(!value)continue;let startX=x+Math.max(item.width||0,fontH*2)+4;if(type==="date")startX=x+Math.max(32,fontH*4)+4;const w=Math.max(.12,Math.min(.88,1-startX/vp.width-.025)),h=Math.max(.018,Math.min(.07,fontH*1.45/vp.height)),size=pages[pn-1].getSize(),fontSize=Math.max(7,Math.min(11,fontH*.78));pages[pn-1].drawText(value,{x:startX,y:size.height-baseline-fontSize*.35,font,size:fontSize,color:rgb(.08,.08,.08),maxWidth:w*size.width,lineHeight:fontSize*1.1});detected.push(type);seen.add(type)}}const formFields=doc.getForm().getFields();if(formFields.length){for(const field of formFields){const type=findType(field.getName());if(!type||type==="signature"||type==="doctor_signature"||seen.has(type))continue;try{const f=doc.getForm().getTextField(field.getName());f.setText(String(values[type]||""));seen.add(type);detected.push(type)}catch(e){}}}if(!detected.length)throw new Error("No recognizable patient labels were found in this PDF. Use labels such as Nombre del paciente, Fecha de nacimiento, DNI/NIE/Pasaporte, Domicilio, Población, Teléfono, or their English equivalents.");mapInput.value=JSON.stringify(signatureMap);const out=await doc.save();blob=new Blob([out],{type:"application/pdf"});const frame=document.createElement("iframe");frame.title="Patient-specific filled PDF";frame.src=URL.createObjectURL(blob);frame.style.cssText="width:100%;height:70vh;border:1px solid #d8d3df;border-radius:12px;background:#fff";preview.replaceChildren(frame);summary.hidden=false;summary.textContent="Automatically filled: "+[...new Set(detected)].join(", ")+(signatureMap.length?" · Signature boxes detected":" · No signature labels detected");save.disabled=false;download.disabled=false;}catch(e){err.hidden=false;err.textContent=e.message||"Could not fill this PDF.";preview.textContent="Preview unavailable."}download.addEventListener("click",()=>{if(!blob)return;const a=document.createElement("a");a.href=URL.createObjectURL(blob);a.download='.json_encode($tpl['title'].' - '.$full.'.pdf',JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).';a.click();URL.revokeObjectURL(a.href)});form.addEventListener("submit",e=>{if(!blob){e.preventDefault();return}const file=new File([blob],'.json_encode(preg_replace('/[^A-Za-z0-9._ -]+/','-',(string)$tpl['title'].' - '.$full.'.pdf'),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).',{type:"application/pdf"}),dt=new DataTransfer();dt.items.add(file);fileInput.files=dt.files})})();</script>';
}
function page_patient_clinical(PDO $pdo): void {
 $id=(int)($_GET['id']??0);$p=get_patient($pdo,$id);$m=$pdo->prepare('SELECT * FROM medical_profiles WHERE patient_id=?');$m->execute([$id]);$m=$m->fetch()?:['blood_type'=>'','conditions'=>'','medications'=>'','surgeries'=>'','family_history'=>'','emergency_name'=>'','emergency_phone'=>''];
 $c=$pdo->prepare('SELECT c.*,pr.name professional FROM consultations c JOIN professionals pr ON pr.id=c.professional_id AND pr.clinic_id=c.clinic_id WHERE c.patient_id=? AND c.clinic_id=? ORDER BY c.id DESC');$c->execute([$id,clinic_id()]);$consults=$c->fetchAll();
 $co=$pdo->prepare('SELECT * FROM consent_forms WHERE patient_id=? AND clinic_id=? ORDER BY id DESC');$co->execute([$id,clinic_id()]);$consents=$co->fetchAll();
 $cl=$pdo->prepare('SELECT cl.id,cl.title,cl.original_name,cl.token,cl.active,cl.created_at,cl.doctor_signed_at,cl.doctor_signed_by,(SELECT COUNT(*) FROM contract_signatures cs WHERE cs.contract_link_id=cl.id) patient_signed_count,(SELECT MAX(cs.signed_at) FROM contract_signatures cs WHERE cs.contract_link_id=cl.id) patient_signed_at FROM contract_links cl WHERE cl.patient_id=? AND cl.clinic_id=? ORDER BY cl.id DESC');$cl->execute([$id,clinic_id()]);$consentDocs=$cl->fetchAll();$consentTemplatesQuery=$pdo->prepare('SELECT id,title FROM contract_links WHERE clinic_id=? AND patient_id IS NULL AND active=1 ORDER BY title');$consentTemplatesQuery->execute([clinic_id()]);$consentTemplates=$consentTemplatesQuery->fetchAll();
 $ph=$pdo->prepare('SELECT * FROM patient_photos WHERE patient_id=? AND clinic_id=? ORDER BY id DESC');$ph->execute([$id,clinic_id()]);$photos=$ph->fetchAll();
 $fr=$pdo->prepare("SELECT fr.*,ft.name template_name FROM form_requests fr JOIN form_templates ft ON ft.id=fr.template_id AND ft.clinic_id=fr.clinic_id WHERE fr.patient_id=? AND fr.clinic_id=? ORDER BY fr.id DESC");$fr->execute([$id,clinic_id()]);$patientForms=$fr->fetchAll();$portalQuery=$pdo->prepare('SELECT token FROM patient_portal_links WHERE patient_id=? AND clinic_id=? LIMIT 1');$portalQuery->execute([$id,clinic_id()]);$portalToken=(string)($portalQuery->fetchColumn()?:'');$portalUrl=$portalToken!==''?app_base_url().'/index.php?page=patient_portal&token='.rawurlencode($portalToken).'&lang='.rawurlencode(valid_locale((string)($p['preferred_language']??'en'))):'';
 $full=trim($p['first_name'].' '.$p['last_name']);$age='';if(!empty($p['date_of_birth'])){try{$age=(new DateTime($p['date_of_birth']))->diff(new DateTime('today'))->y.' years';}catch(Throwable $e){}}
 echo '<section class="patient-record-hero"><div class="patient-record-main"><span class="patient-avatar xl">'.e(initials($full)).'</span><div><span class="eyebrow">PATIENT RECORD</span><h1>'.e($full).'</h1><p>'.e($p['email']?:'No email').' · '.e($p['phone']?:'No phone').'</p></div></div><div class="patient-record-facts"><span><small>Date of birth</small><strong>'.e($p['date_of_birth']?:'—').'</strong></span><span><small>Age</small><strong>'.e($age?:'—').'</strong></span><span><small>Blood type</small><strong>'.e($m['blood_type']?:'—').'</strong></span><span><small>Consultations</small><strong>'.count($consults).'</strong></span></div><div class="patient-record-actions"><a class="btn" href="'.url('patient_form',['id'=>$id]).'">Edit patient</a>'.(has_permission('patients.manage')?($portalUrl?'<a class="btn" target="_blank" rel="noopener" href="'.e($portalUrl).'">Patient portal</a><form method="post"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="revoke_patient_portal"><input type="hidden" name="patient_id" value="'.$id.'"><button class="btn danger" type="submit">Revoke portal access</button></form>':'<form method="post"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="send_patient_portal"><input type="hidden" name="patient_id" value="'.$id.'"><button class="btn" type="submit">Send portal link</button></form>'):'').'<a class="btn primary" href="'.url('consultation_form',['patient_id'=>$id]).'">+ Consultation</a></div></section>';
 if($p['allergies']||$p['medical_alerts'])echo '<div class="clinical-alert-banner">'.icon_svg('alert').'<div><strong>Clinical alert</strong><p>'.e(trim(($p['allergies']?'Allergies: '.$p['allergies'].'. ':'').($p['medical_alerts']?'Alerts: '.$p['medical_alerts']:''))).'</p></div></div>';
 echo '<section class="card clinical-section patient-consent-send-card"><div class="card-head"><div><span class="card-kicker">CONSENT LIBRARY</span><h2>Send a consent to '.e($full).'</h2><p>Choose a reusable clinic document. Patient details fill from this record automatically.</p></div></div><form method="get" action="'.url('consent_fill').'" class="consent-send-template"><input type="hidden" name="patient_id" value="'.$id.'"><label>Consent document<select name="template_id" required><option value="">Choose a consent document</option>';foreach($consentTemplates as $template)echo '<option value="'.(int)$template['id'].'">'.e($template['title']).'</option>';echo '</select></label><button class="btn primary" type="submit" '.(!$consentTemplates?'disabled':'').'>Create filled PDF</button></form>'.(!$consentTemplates?'<p class="empty">Add reusable PDFs in Consent Documents first.</p>':'').'</section>';
echo '<nav class="patient-record-nav"><a href="#medical-profile">Medical profile</a><a href="#patient-forms">Forms</a><a href="#consultations">Consultations</a><a href="#consents">Consents</a><a href="#photos">Photos</a><a href="'.url('patients').'">← Patient directory</a></nav>';
 echo '<div class="grid-2" id="medical-profile"><form class="card form-card premium-form-card" method="post"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="save_medical_profile"><input type="hidden" name="patient_id" value="'.$id.'"><div class="card-head"><div><span class="card-kicker">CORE HISTORY</span><h2>Medical profile</h2><p>History, medications and emergency contact.</p></div></div><div class="form-grid">';field('Blood type','blood_type',$m['blood_type']);textarea_field('Conditions','conditions',$m['conditions']);textarea_field('Current medications','medications',$m['medications']);textarea_field('Past surgeries','surgeries',$m['surgeries']);textarea_field('Family history','family_history',$m['family_history'],'wide');field('Emergency contact','emergency_name',$m['emergency_name']);field('Emergency phone','emergency_phone',$m['emergency_phone']);echo '</div><div class="form-actions"><button class="btn primary">Save medical profile</button></div></form>';
 echo '<div class="card clinical-actions-card"><div class="card-head"><div><span class="card-kicker">DOCUMENTS & MEDIA</span><h2>Clinical actions</h2><p>Capture consent and treatment images.</p></div></div><div class="action-stack"><a class="clinical-action-link" href="'.url('consent_form',['patient_id'=>$id]).'">'.icon_svg('document').'<span><strong>New consent form</strong><small>Create and sign a patient consent.</small></span>'.icon_svg('arrow','inline-icon').'</a><form method="post" enctype="multipart/form-data" class="mini-form clinical-upload"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="upload_photo"><input type="hidden" name="patient_id" value="'.$id.'"><input type="hidden" name="consultation_id" value=""><label>Clinical photo<input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required></label><div class="form-grid compact"><label>Category<select name="category"><option value="before">Before</option><option value="after">After</option><option value="clinical">Clinical</option></select></label><label>Body area<input name="body_area"></label></div><label>Notes<textarea name="notes"></textarea></label><button class="btn">Upload photo</button></form></div></div></div>';
 echo '<div class="card clinical-section" id="patient-forms"><div class="card-head"><div><span class="card-kicker">DIGITAL INTAKE</span><h2>Patient forms</h2><p>Secure intake and questionnaires saved to this record.</p></div><div class="page-title-actions">'.(has_permission('forms.assign')?'<a class="btn small" href="'.url('form_request',['patient_id'=>$id]).'">Send form</a>':'').($portalUrl&&has_permission('patients.manage')&&filter_var((string)$p['email'],FILTER_VALIDATE_EMAIL)?'<form method="post" class="inline-form"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="send_patient_portal"><input type="hidden" name="patient_id" value="'.$id.'"><button class="btn small" type="submit">Email patient portal</button></form>':'').'</div></div><div class="table-wrap"><table><thead><tr><th>Form</th><th>Status</th><th>Sent</th><th>Completed</th><th></th></tr></thead><tbody>';if(!$patientForms)echo '<tr><td colspan="5" class="empty">No digital forms assigned yet.</td></tr>';foreach($patientForms as $pf){echo '<tr><td><strong>'.e($pf['template_name']).'</strong></td><td>'.status_badge((string)$pf['status']).'</td><td>'.e($pf['sent_at']?format_date_local($pf['sent_at'],true):'—').'</td><td>'.e($pf['completed_at']?format_date_local($pf['completed_at'],true):'—').'</td><td>'.($pf['status']==='completed'?'<a class="btn small" href="'.url('form_submission',['request_id'=>$pf['id']]).'">View response</a>':'<a class="btn small" target="_blank" rel="noopener" href="'.e(patient_form_request_url($pf['token'])).'">Open form</a>').'</td></tr>';}echo '</tbody></table></div></div>';
 echo '<div class="card clinical-section" id="consultations"><div class="card-head"><div><span class="card-kicker">TIMELINE</span><h2>Consultations</h2><p>Signed records are locked.</p></div></div><div class="table-wrap"><table><thead><tr><th>Date</th><th>Professional</th><th>Reason</th><th>Status</th><th></th></tr></thead><tbody>';if(!$consults)echo '<tr><td colspan="5" class="empty">No consultations yet.</td></tr>';foreach($consults as $r)echo '<tr><td>'.e(format_date_local($r['created_at'],true)).'</td><td>'.e($r['professional']).'</td><td>'.e($r['reason']).'</td><td><span class="badge badge-'.e($r['status']==='signed'?'completed':'pending').'">'.e(ucfirst($r['status'])).'</span></td><td><a class="btn small" href="'.url('consultation_form',['id'=>$r['id']]).'">Open</a></td></tr>';echo '</tbody></table></div></div>';
 echo '<section class="card clinical-section" id="consents"><div class="card-head"><div><span class="card-kicker">PATIENT DOCUMENTS</span><h2>Consents</h2><p>Pending requests and completed consent records for this patient.</p></div><a class="btn primary small" href="'.url('contracts').'">Choose a consent template</a></div><div class="table-wrap"><table><thead><tr><th>Document</th><th>Patient signature</th><th>Doctor signature</th><th>File / link</th><th></th></tr></thead><tbody>';if(!$consentDocs)echo '<tr><td colspan="5" class="empty">No consent documents have been sent to this patient.</td></tr>';foreach($consentDocs as $d){$ps=(int)$d['patient_signed_count']>0;$ds=!empty($d['doctor_signed_at']);$share=contract_public_url((string)$d['token']);echo '<tr><td><strong>'.e($d['title']).'</strong><small>'.e($d['original_name']).'</small></td><td>'.($ps?e(format_date_local($d['patient_signed_at'],true)):'Awaiting patient').'</td><td>'.($ds?e($d['doctor_signed_by']).' · '.e(format_date_local($d['doctor_signed_at'],true)):'Awaiting doctor').'</td><td><a class="btn small" href="'.url('contract_view',['id'=>$d['id']]).'">Open PDF</a>'.(!$ps?'<input readonly value="'.e($share).'" aria-label="Secure signing link" onclick="this.select()">':'').'</td><td><div class="table-actions"><a class="btn small" href="'.url('contract_view',['id'=>$d['id']]).'">Details</a>'.(!$ps?'<a class="btn small" href="'.url('contract_form',['id'=>$d['id']]).'">Edit file</a>':'').'</div></td></tr>';}echo '</tbody></table></div></section><div class="grid-2 clinical-section"><div class="card"><div class="card-head"><div><span class="card-kicker">LEGACY CONSENTS</span><h2>Older consent entries</h2></div></div>';if(!$consents)echo '<div class="empty">No older consent entries.</div>';foreach($consents as $r)echo '<div class="timeline-item"><time>'.date('M j',strtotime($r['signed_at'])).'</time><div><strong>'.e($r['title']).'</strong><span>Signed by '.e($r['signer_name']).'</span></div></div>';echo '</div><div class="card" id="photos"><div class="card-head"><div><span class="card-kicker">CLINICAL MEDIA</span><h2>Photos</h2></div></div><div class="photo-grid">';if(!$photos)echo '<div class="empty">No clinical photos.</div>';foreach($photos as $r)echo '<figure><img src="'.url('patient_photo',['id'=>$r['id']]).'" alt="Clinical photo"><figcaption>'.e(ucfirst($r['category']).' · '.$r['body_area']).'</figcaption></figure>';echo '</div></div></div>';
}

function page_audit(PDO $pdo): void {
    $platform=is_super_admin();
    $limit=$platform?300:200;
    if($platform){
        $rows=$pdo->query("SELECT a.*,u.name user,c.name clinic_name FROM audit_logs a LEFT JOIN users u ON u.id=a.user_id AND (u.clinic_id=a.clinic_id OR (u.clinic_id IS NULL AND a.clinic_id IS NULL)) LEFT JOIN clinics c ON c.id=a.clinic_id ORDER BY a.id DESC LIMIT 300")->fetchAll();
    }else{
        $q=$pdo->prepare("SELECT a.*,u.name user,NULL clinic_name FROM audit_logs a LEFT JOIN users u ON u.id=a.user_id AND u.clinic_id=a.clinic_id WHERE a.clinic_id=? ORDER BY a.id DESC LIMIT 200");
        $q->execute([clinic_id()]);$rows=$q->fetchAll();
    }
    $lang=current_language();
    $label=static fn(string $text): string=>e(translate_plain_text($text,$lang));
    $actionLabels=[
        'access_denied'=>'Access denied','login'=>'Signed in','logout'=>'Signed out','created'=>'Created','updated'=>'Updated','saved'=>'Saved','deleted'=>'Deleted','archived'=>'Archived','toggled'=>'Status changed','emailed'=>'Email sent','signed'=>'Signed','uploaded'=>'Uploaded','status_changed'=>'Status changed','removed'=>'Removed','language_changed'=>'Language changed','password_changed'=>'Password changed','payment_added'=>'Payment recorded','refunded'=>'Refund recorded','prepared'=>'Prepared','sent'=>'Sent','tested'=>'Tested','revoked'=>'Revoked','assigned'=>'Assigned','redeemed'=>'Redeemed','saas_stripe_checkout_created'=>'Subscription checkout created','online_payment_link_created'=>'Payment link created',
    ];
    $entityLabels=[
        'appointment'=>'Appointment','patient'=>'Patient','professional'=>'Professional','service'=>'Service','sale'=>'Sale','payment'=>'Payment','refund'=>'Refund','consultation'=>'Consultation','user'=>'User account','permission'=>'Permission','clinic'=>'Clinic','clinic_settings'=>'Clinic settings','online_booking_settings'=>'Online booking settings','booking_blackout'=>'Booking blackout','medical_profile'=>'Medical profile','staff_schedule'=>'Staff schedule','plan'=>'Plan','subscription'=>'Subscription','saas_transaction'=>'SaaS transaction','clinic_owner'=>'Clinic owner','platform_currency'=>'Platform currency','saas_settings'=>'SaaS settings','clinic_fiscal_connection'=>'Clinic fiscal connection','fiscal_invoicing'=>'Fiscal invoicing','accounting_settings'=>'Accounting settings','accounting_package'=>'Accounting package','country_fiscal_readiness'=>'Country fiscal readiness','waitlist_entry'=>'Waitlist entry','form_template'=>'Form template','form_request'=>'Form request','form_submission'=>'Form submission','contract_link'=>'Contract','location'=>'Location','room'=>'Room','package'=>'Package','booking_link'=>'Booking link','consent'=>'Consent','consent_document'=>'Consent document','patient_photo'=>'Patient photo','patient_portal'=>'Patient portal','accounting_expense'=>'Accounting expense',
    ];
    $detailLabels=['interval'=>'Interval','buffer'=>'Buffer','window'=>'Window','notice'=>'Notice','change_deadline'=>'Change deadline','reminders'=>'Reminders'];
    $summary=translate_plain_text('Recent activity',$lang);
    echo '<section class="audit-page"><div class="page-title"><div><span class="eyebrow">'.e(translate_plain_text('SECURITY & ACTIVITY',$lang)).'</span><h1>'.e(translate_plain_text('Audit Log',$lang)).'</h1><p>'.e(translate_plain_text($platform?'Recent security and data changes across the platform.':'Recent security and data changes for this clinic.',$lang)).'</p></div></div>';
    echo '<div class="audit-summary"><div><span class="audit-summary-icon">'.icon_svg('audit').'</span><div><strong>'.e($summary).'</strong><span>'.count($rows).' '.e(translate_plain_text('events shown',$lang)).'</span></div></div><small>'.e(sprintf(translate_plain_text('Up to %d recent events are retained in this view.',$lang),$limit)).'</small></div>';
    echo '<div class="card audit-log-card"><div class="table-wrap"><table class="audit-log-table"><thead><tr><th>'. $label('Date').'</th>'.($platform?'<th>'.$label('Clinic').'</th>':'').'<th>'.$label('User').'</th><th>'.$label('Action').'</th><th>'.$label('Record').'</th><th>'.$label('Details').'</th></tr></thead><tbody>';
    if(!$rows){echo '<tr><td colspan="'.($platform?6:5).'" class="empty"><div class="audit-empty"><span class="audit-empty-icon">'.icon_svg('audit').'</span><strong>'.e(translate_plain_text('No audit events yet.',$lang)).'</strong><span>'.e(translate_plain_text('Security and data changes recorded here will appear in this list.',$lang)).'</span></div></td></tr>';}
    foreach($rows as $r){
        $actionKey=(string)($r['action']??'');$action=$actionLabels[$actionKey]??ucwords(str_replace('_',' ',$actionKey));
        $entityKey=(string)($r['entity_type']??'');$entity=$entityLabels[$entityKey]??ucwords(str_replace('_',' ',$entityKey));
        $record=$entity!==''?translate_plain_text($entity,$lang):'';$entityId=(int)($r['entity_id']??0);if($entityId>0)$record.=' · #'.$entityId;
        $details=(string)($r['details']??'');$detailsHtml='';
        if($details!==''){
            if(preg_match('/^[a-z][a-z0-9_]*\s*=/i',$details)){
                $parts=preg_split('/\s*;\s*/',$details)?:[];$chips=[];
                foreach($parts as $part){if($part==='' )continue;$pair=explode('=',$part,2);$key=trim($pair[0]);$value=trim($pair[1]??'');$keyLabel=$detailLabels[strtolower($key)]??ucwords(str_replace('_',' ',$key));$chips[]='<span class="audit-detail-item"><small>'.e(translate_plain_text($keyLabel,$lang)).'</small><strong>'.e($value).'</strong></span>';}
                $detailsHtml='<div class="audit-detail-list">'.implode('',$chips).'</div>';
            }else{$detailsHtml='<span class="audit-detail-text">'.e($details).'</span>';}
        }else{$detailsHtml='<span class="audit-muted">—</span>';}
        echo '<tr><td data-label="'.$label('Date').'"><time>'.e(format_date_local((string)$r['created_at'],true)).'</time></td>';
        if($platform)echo '<td data-label="'.$label('Clinic').'">'.e($r['clinic_name']??translate_plain_text('Platform',$lang)).'</td>';
        echo '<td data-label="'.$label('User').'">'.e($r['user']??translate_plain_text('System',$lang)).'</td><td data-label="'.$label('Action').'"><span class="audit-action">'.e(translate_plain_text($action,$lang)).'</span></td><td data-label="'.$label('Record').'">'.e($record?:'—').'</td><td data-label="'.$label('Details').'">'.$detailsHtml.'</td></tr>';
    }
    echo '</tbody></table></div></div></section>';
}
function page_consultations(PDO $pdo): void {$rows=$pdo->query("SELECT c.*,CONCAT(p.first_name,' ',p.last_name) patient,pr.name professional FROM consultations c JOIN patients p ON p.id=c.patient_id AND p.clinic_id=c.clinic_id JOIN professionals pr ON pr.id=c.professional_id AND pr.clinic_id=c.clinic_id WHERE c.clinic_id=".clinic_id().' ORDER BY c.id DESC')->fetchAll();echo '<div class="page-title"><div><h1>Clinical consultations</h1><p>Draft and signed patient records.</p></div><a class="btn primary" href="'.url('consultation_form').'">+ New consultation</a></div><div class="card"><div class="table-wrap"><table><thead><tr><th>Date</th><th>Patient</th><th>Professional</th><th>Reason</th><th>Status</th><th></th></tr></thead><tbody>';if(!$rows)echo '<tr><td colspan="6" class="empty">No consultations yet. <a class="btn small" href="'.url('consultation_form').'">Create consultation</a></td></tr>';foreach($rows as $r)echo '<tr><td>'.e(format_date_local($r['created_at'],true)).'</td><td>'.e($r['patient']).'</td><td>'.e($r['professional']).'</td><td>'.e($r['reason']).'</td><td>'.e(ucfirst($r['status'])).'</td><td><a class="btn small" href="'.url('consultation_form',['id'=>$r['id']]).'">View record</a></td></tr>';echo '</tbody></table></div></div>';}
function page_consultation_form(PDO $pdo): void {$id=(int)($_GET['id']??0);$pid=(int)($_GET['patient_id']??0);$r=['patient_id'=>$pid,'appointment_id'=>'','professional_id'=>'','reason'=>'','assessment'=>'','treatment'=>'','recommendations'=>'','follow_up_date'=>'','status'=>'draft'];if($id){$s=$pdo->prepare('SELECT * FROM consultations WHERE id=? AND clinic_id=?');$s->execute([$id,clinic_id()]);$r=$s->fetch()?:$r;}$locked=$id&&$r['status']==='signed';$patients=$pdo->query("SELECT id,CONCAT(first_name,' ',last_name) name FROM patients WHERE clinic_id=".clinic_id().' ORDER BY last_name')->fetchAll();$pros=$pdo->query('SELECT id,name FROM professionals WHERE clinic_id='.clinic_id().' AND active=1 ORDER BY name')->fetchAll();$apps=$pdo->query("SELECT a.id,CONCAT(p.first_name,' ',p.last_name,' · ',a.starts_at) name FROM appointments a JOIN patients p ON p.id=a.patient_id AND p.clinic_id=a.clinic_id WHERE a.clinic_id=".clinic_id().' ORDER BY a.starts_at DESC LIMIT 100')->fetchAll();echo '<div class="page-title"><div><h1>'.($id?'Consultation':'New consultation').'</h1><p>'.($locked?'This signed record is locked.':'Document assessment and treatment.').'</p></div><a class="btn" href="'.($r['patient_id']?url('patient_clinical',['id'=>$r['patient_id']]):url('consultations')).'">Back</a></div><form class="card form-card" method="post"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="save_consultation"><input type="hidden" name="id" value="'.$id.'"><fieldset '.($locked?'disabled':'').'><div class="form-grid">';select_rows('Patient','patient_id',$r['patient_id'],$patients,true);select_rows('Professional','professional_id',$r['professional_id'],$pros,true);select_rows('Linked appointment','appointment_id',$r['appointment_id'],$apps);field('Reason for visit','reason',$r['reason'],'text',true);textarea_field('Assessment','assessment',$r['assessment'],'wide');textarea_field('Treatment performed','treatment',$r['treatment'],'wide');textarea_field('Recommendations','recommendations',$r['recommendations'],'wide');field('Follow-up date','follow_up_date',$r['follow_up_date'],'date');select_field('Status','status',$r['status'],['draft'=>'Draft','signed'=>'Signed and locked']);echo '</div></fieldset>';if(!$locked)echo '<div class="form-actions"><button class="btn primary">Save consultation</button></div>';echo '</form>';}
function page_consent_form(PDO $pdo): void {$pid=(int)($_GET['patient_id']??0);$p=get_patient($pdo,$pid);$consults=$pdo->prepare("SELECT id,CONCAT(reason,' · ',created_at) name FROM consultations WHERE patient_id=? AND clinic_id=? ORDER BY id DESC");$consults->execute([$pid,clinic_id()]);echo '<div class="page-title"><div><h1>New consent</h1><p>Patient: '.e($p['first_name'].' '.$p['last_name']).'</p></div><a class="btn" href="'.url('patient_clinical',['id'=>$pid]).'">Back</a></div><form class="card form-card" method="post"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="save_consent"><input type="hidden" name="patient_id" value="'.$pid.'"><div class="form-grid">';select_rows('Related consultation','consultation_id','',$consults->fetchAll());field('Consent title','title','Treatment Consent','text',true);textarea_field('Consent text','content','I confirm that the treatment, expected benefits, alternatives and possible risks have been explained to me. I had the opportunity to ask questions and voluntarily consent to proceed.','wide');field('Signer full name','signer_name',$p['first_name'].' '.$p['last_name'],'text',true);field('Type full name as signature','signature_text','', 'text',true);echo '</div><div class="alert error">Saving permanently signs and locks this consent.</div><div class="form-actions"><button class="btn primary">Sign consent</button></div></form>';}


function handle_stripe_connect_callback(PDO $pdo): void {
    redirect('subscription');
}
function page_payment_success(PDO $pdo,string $sessionId): void {
    ?><!doctype html><html lang="<?=e(current_language())?>" dir="<?=e(language_dir())?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="assets/style.css?v=20260901-public-large-type"><link rel="stylesheet" href="assets/brand.css"><link rel="stylesheet" href="assets/premium.css?v=20260902-public-premium-63"><link rel="icon" type="image/png" href="assets/brand/clinivexa-logo-icon.png"><title>Patient payment · Clinivexa</title><link rel="stylesheet" href="assets/professional.css?v=20261105-staff-schedule-fix"><script defer src="assets/professional.js?v=20261105-sidebar-scroll-restore"></script><link rel="stylesheet" href="assets/experience.css?v=20261201-mfa-account-clean"><noscript><style>@media(max-width:960px){body.app-body .sidebar{position:relative;width:100%;height:auto;transform:none!important}body.app-body .sidebar nav{max-height:45vh}body.app-body .mobile-menu,body.app-body .workspace-search,body.app-body .topbar-search,body.app-body .sidebar-close{display:none!important}}@media(max-width:1280px){body.marketing-body .marketing-nav{flex-wrap:wrap}body.marketing-body .marketing-links{display:flex;position:static;flex:0 0 100%;order:5;max-height:none;box-shadow:none}body.marketing-body .marketing-menu-btn{display:none}}</style></noscript><script defer src="assets/experience.js?v=20260910-80"></script></head><body class="public-booking-body"><main class="public-booking-shell"><section class="public-booking-card"><div class="public-booking-brand"><img class="brand-logo-icon public-brand-icon" src="assets/brand/clinivexa-logo-icon.png" alt="Clinivexa"><div><strong>Clinivexa</strong><small>Patient payments</small></div></div><div class="booking-error"><h1>Online patient card payments are no longer processed by Clinivexa</h1><p>Please contact the clinic directly to complete payment. Clinics now accept cash or process cards using their own external terminal/provider.</p></div></section></main></body></html><?php
}
function page_payment_cancel(int $requestId): void { ?><!doctype html><html lang="<?=e(current_language())?>" dir="<?=e(language_dir())?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="assets/style.css?v=20260901-public-large-type"><link rel="stylesheet" href="assets/brand.css"><link rel="stylesheet" href="assets/premium.css?v=20260902-public-premium-63"><link rel="icon" type="image/png" href="assets/brand/clinivexa-logo-icon.png"><title>Patient payment · Clinivexa</title><link rel="stylesheet" href="assets/professional.css?v=20261105-staff-schedule-fix"><script defer src="assets/professional.js?v=20261105-sidebar-scroll-restore"></script><link rel="stylesheet" href="assets/experience.css?v=20261201-mfa-account-clean"><noscript><style>@media(max-width:960px){body.app-body .sidebar{position:relative;width:100%;height:auto;transform:none!important}body.app-body .sidebar nav{max-height:45vh}body.app-body .mobile-menu,body.app-body .workspace-search,body.app-body .topbar-search,body.app-body .sidebar-close{display:none!important}}@media(max-width:1280px){body.marketing-body .marketing-nav{flex-wrap:wrap}body.marketing-body .marketing-links{display:flex;position:static;flex:0 0 100%;order:5;max-height:none;box-shadow:none}body.marketing-body .marketing-menu-btn{display:none}}</style></noscript><script defer src="assets/experience.js?v=20260910-80"></script></head><body class="public-booking-body"><main class="public-booking-shell"><section class="public-booking-card"><div class="public-booking-brand"><img class="brand-logo-icon public-brand-icon" src="assets/brand/clinivexa-logo-icon.png" alt="Clinivexa"><div><strong>Clinivexa</strong><small>Patient payments</small></div></div><div class="booking-error"><h1>Online patient card payments are unavailable</h1><p>Please contact the clinic to pay by cash or card using the clinic's own payment terminal/provider.</p></div></section></main></body></html><?php }

function page_saas_payment_success(PDO $pdo,string $sessionId): void {
    $ok=false;$error='';$clinicName='Clinic';$ownerUsername='';
    if($sessionId==='')$error='Payment confirmation information is missing.';
    else try{$session=stripe_api_request('GET','checkout/sessions/'.rawurlencode($sessionId));$ok=complete_saas_subscription_from_session($pdo,$session);$rid=(int)($session['client_reference_id']??0);if($rid){$r=saas_payment_request($pdo,$rid);$clinicName=(string)($r['clinic_name']??'Clinic');if($ok && (int)($_SESSION['public_registration_clinic_id']??0)===(int)($r['clinic_id']??0)){$ownerUsername=(string)($_SESSION['public_registration_username']??'');unset($_SESSION['public_registration_clinic_id'],$_SESSION['public_registration_owner_id'],$_SESSION['public_registration_email']);}}if(!$ok)$error='Your subscription has not been confirmed yet. Please wait a moment and try again.';}catch(Throwable $e){error_log('Clinivexa subscription confirmation error: '.$e->getMessage());$error='We could not confirm your subscription yet. Please try again or contact Clinivexa support.';}
    ?><!doctype html><html lang="<?=e(current_language())?>" dir="<?=e(language_dir())?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="assets/style.css?v=20260901-public-large-type"><link rel="stylesheet" href="assets/brand.css"><link rel="stylesheet" href="assets/premium.css?v=20260902-public-premium-63"><link rel="icon" type="image/png" href="assets/brand/clinivexa-logo-icon.png"><title>Subscription setup · Clinivexa</title><link rel="stylesheet" href="assets/professional.css?v=20261105-staff-schedule-fix"><script defer src="assets/professional.js?v=20261105-sidebar-scroll-restore"></script><link rel="stylesheet" href="assets/experience.css?v=20261201-mfa-account-clean"><noscript><style>@media(max-width:960px){body.app-body .sidebar{position:relative;width:100%;height:auto;transform:none!important}body.app-body .sidebar nav{max-height:45vh}body.app-body .mobile-menu,body.app-body .workspace-search,body.app-body .topbar-search,body.app-body .sidebar-close{display:none!important}}@media(max-width:1280px){body.marketing-body .marketing-nav{flex-wrap:wrap}body.marketing-body .marketing-links{display:flex;position:static;flex:0 0 100%;order:5;max-height:none;box-shadow:none}body.marketing-body .marketing-menu-btn{display:none}}</style></noscript><script defer src="assets/experience.js?v=20260910-80"></script></head><body class="public-booking-body"><main class="public-booking-shell"><section class="public-booking-card"><div class="public-booking-brand"><img class="brand-logo-icon public-brand-icon" src="assets/brand/clinivexa-logo-icon.png" alt="Clinivexa"><div><strong>Clinivexa</strong><small>Secure subscription billing</small></div></div><?php if($ok):?><div class="booking-success registration-success"><span>✓</span><h1>Your 30-day trial is ready</h1><p><?=e($clinicName)?> is ready to use. No subscription charge is due until the free trial ends.</p><?php if($ownerUsername!==''):?><div class="registration-login-hint"><small>Your username</small><strong><?=e($ownerUsername)?></strong></div><?php endif;?><a class="btn primary" href="<?=url('login')?>">Log in to Clinivexa</a></div><?php else:?><div class="booking-error"><h1>Subscription setup not confirmed</h1><p><?=e($error)?></p><a class="btn" href="<?=url('register')?>">Back to registration</a></div><?php endif;?></section></main></body></html><?php
}
function page_saas_payment_cancel(PDO $pdo,int $requestId=0): void {
    $retry='';$clinicId=(int)($_SESSION['public_registration_clinic_id']??0);
    if($requestId>0 && $clinicId>0){$q=$pdo->prepare('SELECT payment_url,expires_at,clinic_id FROM saas_payment_requests WHERE id=? LIMIT 1');$q->execute([$requestId]);$r=$q->fetch();if($r && (int)$r['clinic_id']===$clinicId && !empty($r['payment_url']) && (empty($r['expires_at'])||strtotime((string)$r['expires_at'])>time()))$retry=(string)$r['payment_url'];}
    ?><!doctype html><html lang="<?=e(current_language())?>" dir="<?=e(language_dir())?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="assets/style.css?v=20260901-public-large-type"><link rel="stylesheet" href="assets/brand.css"><link rel="stylesheet" href="assets/premium.css?v=20260902-public-premium-63"><link rel="icon" type="image/png" href="assets/brand/clinivexa-logo-icon.png"><title>Subscription checkout cancelled · Clinivexa</title><link rel="stylesheet" href="assets/professional.css?v=20261105-staff-schedule-fix"><script defer src="assets/professional.js?v=20261105-sidebar-scroll-restore"></script><link rel="stylesheet" href="assets/experience.css?v=20261201-mfa-account-clean"><noscript><style>@media(max-width:960px){body.app-body .sidebar{position:relative;width:100%;height:auto;transform:none!important}body.app-body .sidebar nav{max-height:45vh}body.app-body .mobile-menu,body.app-body .workspace-search,body.app-body .topbar-search,body.app-body .sidebar-close{display:none!important}}@media(max-width:1280px){body.marketing-body .marketing-nav{flex-wrap:wrap}body.marketing-body .marketing-links{display:flex;position:static;flex:0 0 100%;order:5;max-height:none;box-shadow:none}body.marketing-body .marketing-menu-btn{display:none}}</style></noscript><script defer src="assets/experience.js?v=20260910-80"></script></head><body class="public-booking-body"><main class="public-booking-shell"><section class="public-booking-card"><div class="public-booking-brand"><img class="brand-logo-icon public-brand-icon" src="assets/brand/clinivexa-logo-icon.png" alt="Clinivexa"><div><strong>Clinivexa</strong><small>Subscription billing</small></div></div><div class="booking-error"><h1>Checkout cancelled</h1><p>Your clinic workspace is still waiting for payment setup. No subscription has been activated.</p><?php if($retry!==''):?><a class="btn primary" href="<?=e($retry)?>">Continue payment setup</a><?php endif;?><a class="btn" href="<?=url('home')?>">Back to website</a></div></section></main></body></html><?php }

function payment_method_label(string $method): string {
    return match ($method) {
        'cash' => 'Cash',
        'terminal_card' => 'Card · External terminal',
        'online_card' => 'Online card · Legacy Stripe',
        'card' => 'Card · Legacy',
        'transfer' => 'Bank transfer · Legacy',
        'gift_card' => 'Gift card · Legacy',
        'store_credit' => 'Store credit · Legacy',
        default => ucwords(str_replace('_',' ', $method)),
    };
}
function valid_checkout_payment_method(string $method): bool {
    return in_array($method, ['cash','terminal_card'], true);
}
function sale_totals(PDO $pdo,int $saleId): array {
 $q=$pdo->prepare("SELECT s.*,CONCAT(p.first_name,' ',p.last_name) patient,pr.name professional,COALESCE((SELECT SUM(amount) FROM payments WHERE sale_id=s.id AND clinic_id=s.clinic_id AND status='completed'),0) gross_paid,COALESCE((SELECT SUM(r.amount) FROM refunds r JOIN payments py ON py.id=r.payment_id AND py.clinic_id=r.clinic_id AND py.clinic_id=s.clinic_id WHERE py.sale_id=s.id AND r.clinic_id=s.clinic_id),0) refunded FROM sales s JOIN patients p ON p.id=s.patient_id AND p.clinic_id=s.clinic_id LEFT JOIN professionals pr ON pr.id=s.professional_id AND pr.clinic_id=s.clinic_id WHERE s.id=? AND s.clinic_id=?");$q->execute([$saleId,clinic_id()]);$r=$q->fetch();if(!$r)return [];$r['net_paid']=(float)$r['gross_paid']-(float)$r['refunded'];$r['balance']=max(0,(float)$r['total']-(float)$r['net_paid']);return $r;
}
function page_sales(PDO $pdo): void {
 $rows=$pdo->query("SELECT s.*,CONCAT(p.first_name,' ',p.last_name) patient,COALESCE((SELECT SUM(amount) FROM payments WHERE sale_id=s.id AND clinic_id=s.clinic_id AND status='completed'),0)-COALESCE((SELECT SUM(r.amount) FROM refunds r JOIN payments py ON py.id=r.payment_id AND py.clinic_id=r.clinic_id AND py.clinic_id=s.clinic_id WHERE py.sale_id=s.id AND r.clinic_id=s.clinic_id),0) paid FROM sales s JOIN patients p ON p.id=s.patient_id AND p.clinic_id=s.clinic_id WHERE s.clinic_id=".clinic_id()." ORDER BY s.id DESC")->fetchAll();
 echo '<div class="page-title"><div><h1>Sales & Invoices</h1><p>Checkout, balances, payments and receipts.</p></div><a class="btn primary" href="'.url('checkout').'">+ New checkout</a></div><div class="card"><div class="table-wrap"><table><thead><tr><th>Invoice</th><th>Date</th><th>Patient</th><th>Currency</th><th>Total</th><th>Paid</th><th>Balance</th><th>Fiscal</th><th>Status</th><th></th></tr></thead><tbody>';
 if(!$rows)echo '<tr><td colspan="10" class="empty"><div class="sales-empty-state"><strong>No sales yet.</strong><p>Create your first checkout to issue an invoice and track payments.</p><a class="btn primary small" href="'.url('checkout').'">Create checkout</a></div></td></tr>';
 foreach($rows as $r){$cur=valid_currency((string)($r['currency']??clinic_currency()));$bal=max(0,(float)$r['total']-(float)$r['paid']);$fiscal=!empty($r['fiscal_invoice_requested'])?ucwords(str_replace('_',' ',(string)($r['fiscal_status']?:'requested'))):'No';echo '<tr><td><strong>'.e($r['invoice_number']).'</strong></td><td>'.e(format_date_local($r['created_at'])).'</td><td>'.e($r['patient']).'</td><td><span class="badge">'.e($cur).'</span></td><td>'.money((float)$r['total'],$cur).'</td><td>'.money((float)$r['paid'],$cur).'</td><td>'.money($bal,$cur).'</td><td><span class="badge '.(!empty($r['fiscal_invoice_requested'])?'badge-confirmed':'').'">'.e($fiscal).'</span></td><td><span class="badge badge-'.($bal<0.01?'completed':'pending').'">'.e(ucfirst($r['status'])).'</span></td><td><a class="btn small" href="'.url('sale_view',['id'=>$r['id']]).'">Open</a></td></tr>';}
 echo '</tbody></table></div></div>';
}
function page_checkout(PDO $pdo): void {
 $clinic=current_clinic()?:[];$fiscalEnabled=clinic_fiscal_invoicing_enabled($clinic);$fiscalProfile=fiscal_profile_for_country((string)($clinic['country_code']??'OTHER'));
 $patients=$pdo->query("SELECT id,CONCAT(first_name,' ',last_name) name FROM patients WHERE clinic_id=".clinic_id()." ORDER BY last_name")->fetchAll();
 $pros=$pdo->query('SELECT id,name FROM professionals WHERE clinic_id='.clinic_id().' AND active=1 ORDER BY name')->fetchAll();
 $services=$pdo->query('SELECT id,name,price,tax_rate FROM services WHERE clinic_id='.clinic_id().' AND active=1 ORDER BY name')->fetchAll();
 $apps=$pdo->query("SELECT a.id,CONCAT(p.first_name,' ',p.last_name,' · ',a.starts_at) name FROM appointments a JOIN patients p ON p.id=a.patient_id AND p.clinic_id=a.clinic_id WHERE a.clinic_id=".clinic_id()." ORDER BY a.starts_at DESC LIMIT 100")->fetchAll();
 echo '<div class="page-title"><div><span class="eyebrow">CHECKOUT</span><h1>New checkout</h1><p>Create an invoice and record how the clinic received payment. Patient card processing stays outside Clinivexa.</p></div><a class="btn" href="'.url('sales').'">Back to sales</a></div>';
 echo '<div class="payment-policy-banner"><div class="policy-icon">✓</div><div><strong>Simple patient payments</strong><p>Clinivexa records Cash or Card / external terminal payments. Stripe is used only for the clinic\'s Clinivexa subscription.</p></div></div>';
 echo '<form class="checkout-shell" method="post"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="create_sale">';
 echo '<div class="checkout-main">';
 echo '<section class="card checkout-card"><div class="card-head"><div><span class="step-number">1</span><h2>Patient & visit</h2><p>Choose the patient and optionally connect the invoice to an appointment.</p></div></div><div class="form-grid checkout-fields">';
 select_rows('Patient','patient_id','',$patients,true);select_rows('Professional','professional_id','',$pros);select_rows('Appointment','appointment_id','',$apps);field('Discount','discount_total','0','number',false,'0.01');echo '<p class="field-hint">Discount is applied before tax and reduces the taxable base.</p>';textarea_field('Invoice notes','notes','','wide');
 echo '</div></section>';
 echo '<section class="card checkout-card"><div class="card-head"><div><span class="step-number">2</span><h2>Services</h2><p>Add up to five services. Tax and totals are calculated automatically.</p></div></div><div class="checkout-services">';
 for($i=0;$i<5;$i++){echo '<div class="service-line"><label><span>'.e(translate_plain_text('Service',current_language())).' '.($i+1).'</span><select name="service_id[]"><option value="">Select service</option>';foreach($services as $sv)echo '<option value="'.$sv['id'].'">'.e($sv['name']).' — '.money((float)$sv['price']).'</option>';echo '</select></label><label class="qty-field"><span>Qty</span><input name="quantity[]" value="'.($i===0?'1':'0').'" type="number" min="0" step="0.01"></label></div>';}
 echo '</div></section></div>';
 echo '<aside class="card payment-panel clean-payment-panel"><div class="card-head"><div><span class="step-number">3</span><h2>Payment</h2><p>Optional. Leave the amount at 0 to create an unpaid invoice.</p></div></div><div class="payment-panel-body">';
 field('Amount received now','payment_amount','0.00','number',false,'0.01');
 echo '<div class="payment-method-label">Payment method</div><div class="payment-method-grid two-methods">';
 echo '<label class="payment-choice"><input type="radio" name="payment_method" value="cash" checked><span class="payment-choice-box"><span class="payment-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><circle cx="12" cy="12" r="3"/><path d="M5.5 9h.01M18.5 15h.01"/></svg></span><strong>Cash</strong><small>Cash received directly by the clinic.</small></span></label>';
 echo '<label class="payment-choice"><input type="radio" name="payment_method" value="terminal_card"><span class="payment-choice-box"><span class="payment-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/></svg></span><strong>Card / external terminal</strong><small>Card was processed outside Clinivexa on the clinic\'s own terminal or provider.</small></span></label>';
 echo '</div>';
 field('Reference / terminal receipt','payment_reference','','text',false);textarea_field('Payment notes','payment_notes','');
 if($fiscalEnabled){echo '<div class="checkout-fiscal-choice"><div class="payment-method-label">Patient wants a fiscal invoice?</div><div class="fiscal-yes-no"><label><input type="radio" name="fiscal_invoice_requested" value="0" checked><span><strong>No</strong><small>Record the sale normally. No fiscal issuance is requested in Clinivexa.</small></span></label><label><input type="radio" name="fiscal_invoice_requested" value="1"><span><strong>Yes</strong><small>Require the clinic fiscal setup and prepare this invoice for '.e((string)$fiscalProfile['system']).'.</small></span></label></div><p class="fiscal-checkout-note">Payment method does not decide tax treatment. Cash and card payments remain part of the clinic accounting history.</p></div>';}else{echo '<input type="hidden" name="fiscal_invoice_requested" value="0"><div class="checkout-fiscal-disabled"><strong>Clinivexa fiscal invoicing is off</strong><span>The clinic can continue issuing fiscal documents outside Clinivexa. An owner can enable it in Fiscal Invoicing.</span></div>';}
 echo '<div class="payment-help" id="paymentHelp"><strong>Cash</strong><span>Record only money the clinic has actually received.</span></div>';
 echo '</div><div class="checkout-submit"><button class="btn primary full" type="submit">Create checkout</button><small>Clinivexa never handles or stores the patient\'s card details.</small></div></aside></form>';
 $jsonFlags=JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT;
 echo '<script>(function(){const helps={cash:['
    .json_encode(translate_plain_text('Cash',current_language()),$jsonFlags).','
    .json_encode(translate_plain_text('Record only money the clinic has actually received.',current_language()),$jsonFlags)
    .'],terminal_card:['
    .json_encode(translate_plain_text('Card / external terminal',current_language()),$jsonFlags).','
    .json_encode(translate_plain_text('Process the card on the clinic’s own terminal/provider first, then record the successful payment here.',current_language()),$jsonFlags)
    .']};const box=document.getElementById("paymentHelp");document.querySelectorAll("input[name=payment_method]").forEach(r=>r.addEventListener("change",()=>{const h=helps[r.value];if(box&&h)box.innerHTML="<strong>"+h[0]+"</strong><span>"+h[1]+"</span>";}));})();</script>';
}
function page_sale_view(PDO $pdo): void {
 $id=(int)($_GET['id']??0);$s=sale_totals($pdo,$id);if(!$s){echo '<div class="card empty">Sale not found.</div>';return;}$cur=valid_currency((string)($s['currency']??clinic_currency()));$taxLabel=clinic_tax_label();
 $it=$pdo->prepare('SELECT si.* FROM sale_items si JOIN sales parent_sale ON parent_sale.id=si.sale_id AND parent_sale.clinic_id=? WHERE si.sale_id=? ORDER BY si.id');$it->execute([clinic_id(),$id]);$items=$it->fetchAll();
 $pa=$pdo->prepare("SELECT p.*,u.name received_by_name,COALESCE((SELECT SUM(amount) FROM refunds WHERE payment_id=p.id AND clinic_id=p.clinic_id),0) refunded FROM payments p JOIN sales parent_sale ON parent_sale.id=p.sale_id AND parent_sale.clinic_id=p.clinic_id LEFT JOIN users u ON u.id=p.received_by AND u.clinic_id=p.clinic_id WHERE p.sale_id=? AND p.clinic_id=? ORDER BY p.id DESC");$pa->execute([$id,clinic_id()]);$payments=$pa->fetchAll();
 $rq=$pdo->prepare('SELECT opr.* FROM online_payment_requests opr JOIN sales parent_sale ON parent_sale.id=opr.sale_id AND parent_sale.clinic_id=opr.clinic_id WHERE opr.sale_id=? AND opr.clinic_id=? ORDER BY opr.id DESC');$rq->execute([$id,clinic_id()]);$legacyOnline=$rq->fetchAll();
 echo '<div class="page-title"><div><span class="eyebrow">INVOICE</span><h1>'.e($s['invoice_number']).'</h1><p>'.e($s['patient']).' · '.e(format_date_local($s['created_at'],true)).' · '.e($cur).(!empty($s['fiscal_invoice_requested'])?' · Fiscal invoice requested':'').'</p></div><div class="page-actions"><a class="btn" target="_blank" href="'.url('receipt',['id'=>$id]).'">Print receipt</a><a class="btn" href="'.url('sales').'">Back</a></div></div>';
 echo '<div class="invoice-layout"><section class="card invoice-items-card"><div class="card-head"><div><h2>Invoice items</h2><p>Services, tax and totals for this patient invoice.</p></div>'.status_badge((string)$s['status']).'</div><div class="table-wrap"><table><thead><tr><th>Description</th><th>Qty</th><th>Price</th><th>'.e($taxLabel).'</th><th>Total</th></tr></thead><tbody>';
 foreach($items as $r)echo '<tr><td>'.e($r['description']).'</td><td>'.e((string)$r['quantity']).'</td><td>'.money((float)$r['unit_price'],$cur).'</td><td>'.money((float)$r['line_tax'],$cur).'</td><td><strong>'.money((float)$r['line_total'],$cur).'</strong></td></tr>';
 echo '</tbody></table></div><div class="invoice-summary"><p><span>Subtotal</span><strong>'.money((float)$s['subtotal'],$cur).'</strong></p><p><span>'.e($taxLabel).'</span><strong>'.money((float)$s['tax_total'],$cur).'</strong></p><p><span>Discount</span><strong>-'.money((float)$s['discount_total'],$cur).'</strong></p><p class="total"><span>Total</span><strong>'.money((float)$s['total'],$cur).'</strong></p><p><span>Net paid</span><strong>'.money((float)$s['net_paid'],$cur).'</strong></p><p class="total"><span>Balance</span><strong>'.money((float)$s['balance'],$cur).'</strong></p></div></section>';
 echo '<aside class="card invoice-payment-card"><div class="card-head"><div><h2>Record payment</h2><p>Record payments after the clinic receives them.</p></div></div>';
 if($s['balance']>0.001){echo '<form method="post" class="payment-record-form"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="add_payment"><input type="hidden" name="sale_id" value="'.$id.'">';field('Amount','amount',number_format((float)$s['balance'],2,'.',''),'number',true,'0.01');echo '<p class="field-hint">Currency: <strong>'.e($cur).'</strong></p><div class="payment-method-label">How did the clinic receive it?</div><div class="payment-method-grid compact two-methods"><label class="payment-choice"><input type="radio" name="method" value="cash" checked><span class="payment-choice-box"><span class="payment-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><circle cx="12" cy="12" r="3"/><path d="M5.5 9h.01M18.5 15h.01"/></svg></span><strong>Cash</strong></span></label><label class="payment-choice"><input type="radio" name="method" value="terminal_card"><span class="payment-choice-box"><span class="payment-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/></svg></span><strong>Card / external terminal</strong></span></label></div>';field('Reference / terminal receipt','reference','');textarea_field('Notes','notes','');echo '<button class="btn primary full">Record payment</button><small class="payment-disclaimer">Card transactions must be completed on the clinic\'s own external terminal/provider before they are recorded here.</small></form>';}else echo '<div class="paid-state"><span>✓</span><strong>Paid in full</strong><p>This invoice has no outstanding balance.</p></div>';
 echo '</aside></div>';
 $clinic=current_clinic()?:[];
 $fiscalCountry=valid_country_code((string)($clinic['country_code']??'OTHER'));$fiscalProfile=fiscal_profile_for_country($fiscalCountry);$fiscalMode=clinic_fiscal_mode($clinic);$fiscalRecord=null;$fiscalRegime=fiscal_profile_regime($fiscalCountry);
 try{$fq=$pdo->prepare("SELECT * FROM fiscal_invoice_records WHERE clinic_id=? AND sale_id=? AND regime=? ORDER BY id DESC LIMIT 1");$fq->execute([clinic_id(),$id,$fiscalRegime]);$fiscalRecord=$fq->fetch()?:null;}catch(Throwable $e){}
 echo '<section class="card clinical-section fiscal-invoice-card"><div class="card-head"><div><span class="card-kicker">'.e(strtoupper((string)$fiscalProfile['country_name']).' · '.(string)$fiscalProfile['authority']).'</span><h2>'.e((string)$fiscalProfile['system']).'</h2><p>Country fiscal readiness for this invoice. Clinivexa does not transmit this record to the authority or provider from this screen.</p></div>';
 if($fiscalRecord)echo '<span class="status prepared">Prepared locally</span>';elseif($fiscalMode==='prepare')echo '<span class="status pending">Not prepared</span>';else echo '<span class="status inactive">Disabled</span>';
 echo '</div>';
 if($fiscalRecord){echo '<div class="fiscal-record-summary"><span><small>Invoice</small><strong>'.e((string)$fiscalRecord['invoice_number']).'</strong></span><span><small>Fiscal profile</small><strong>'.e((string)$fiscalProfile['system']).'</strong></span><span><small>Local record hash</small><strong class="mono">'.e(substr((string)$fiscalRecord['record_hash'],0,20)).'…</strong></span><span><small>Transmission</small><strong>Not sent</strong></span></div><div class="alert"><strong>Readiness record locked.</strong> This snapshot is retained as a local audit artifact. It must not be represented as a government-submitted, cleared, signed or certified invoice.</div>';}
 elseif($fiscalMode==='prepare'){echo '<div class="fiscal-action-row"><div><strong>Prepare '.e((string)$fiscalProfile['system']).' snapshot</strong><p>Clinivexa will capture the invoice, patient identity, tax amounts, country profile and previous local record hash for the later certified transport/integration layer.</p></div>';
     if(has_permission('sales.manage'))echo '<form method="post"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="prepare_fiscal_record"><input type="hidden" name="sale_id" value="'.$id.'"><button class="btn primary">Prepare country fiscal snapshot</button></form>';
     echo '</div>';}
 else{echo '<div class="alert warning"><strong>Country fiscal preparation is off.</strong> An owner can enable preparation mode in Clinic Settings or review the Fiscal Invoicing center. This does not enable government transmission.</div>';}
 echo '</section>';
 if($legacyOnline){echo '<div class="card clinical-section legacy-payment-card"><div class="card-head"><div><h2>Legacy online payment records</h2><p>Read-only history from the previous clinic Stripe integration. New patient card payments are not processed by Clinivexa.</p></div></div><div class="table-wrap"><table><thead><tr><th>Date</th><th>Amount</th><th>Status</th></tr></thead><tbody>';foreach($legacyOnline as $r){$rcur=valid_currency((string)($r['currency']??$cur));echo '<tr><td>'.e(format_date_local($r['created_at'],true)).'</td><td>'.money((float)$r['amount'],$rcur).'</td><td>'.e(ucfirst((string)$r['status'])).'</td></tr>';}echo '</tbody></table></div></div>';}
 echo '<div class="card clinical-section"><div class="card-head"><div><h2>Payment history</h2><p>All payments recorded against this invoice.</p></div></div><div class="table-wrap"><table><thead><tr><th>Date</th><th>Method</th><th>Amount</th><th>Refunded</th><th>Reference</th><th></th></tr></thead><tbody>';
 if(!$payments)echo '<tr><td colspan="6" class="empty">No payments yet.</td></tr>';
 foreach($payments as $r){echo '<tr><td>'.e(format_date_local($r['created_at'],true)).'</td><td>'.e(payment_method_label((string)$r['method'])).'</td><td>'.money((float)$r['amount'],$cur).'</td><td>'.money((float)$r['refunded'],$cur).'</td><td>'.e($r['reference']).'</td><td>';if(is_admin() && (float)$r['amount']>(float)$r['refunded'] && ($r['method']??'')!=='online_card')echo '<form method="post" class="inline-form" onsubmit="return confirm(&quot;Record this refund? Make sure the money was returned through the same external method first.&quot;)"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="refund_payment"><input type="hidden" name="payment_id" value="'.$r['id'].'"><input name="amount" type="number" step="0.01" max="'.((float)$r['amount']-(float)$r['refunded']).'" placeholder="Amount" required><input name="reason" placeholder="Reason" required><button class="btn small danger">Record refund</button></form>';echo '</td></tr>';}
 echo '</tbody></table></div></div>';
}
function page_receipt(PDO $pdo): void {
 $id=(int)($_GET['id']??0);$s=sale_totals($pdo,$id);if(!$s){echo 'Receipt not found.';return;}$cur=valid_currency((string)($s['currency']??clinic_currency()));$clinic=current_clinic();$taxLabel=clinic_tax_label();$it=$pdo->prepare('SELECT * FROM sale_items WHERE sale_id=?');$it->execute([$id]);echo '<div class="receipt"><h1>'.e(($clinic['name']??'Clinivexa')).'</h1><p>'.e(($clinic['address']??'')).'</p>';if(!empty($clinic['tax_number']))echo '<p>'.e($taxLabel).' #: '.e($clinic['tax_number']).'</p>';echo '<hr><h2>Receipt '.e($s['invoice_number']).'</h2><p>Patient: '.e($s['patient']).'<br>Date: '.e(format_date_local($s['created_at'],true)).'<br>Currency: '.e($cur).'</p><table><tbody>';foreach($it->fetchAll() as $r)echo '<tr><td>'.e($r['description']).' × '.e((string)$r['quantity']).'</td><td>'.money((float)$r['line_total'],$cur).'</td></tr>';echo '</tbody></table><hr><p>Subtotal: '.money((float)$s['subtotal'],$cur).'<br>'.e($taxLabel).': '.money((float)$s['tax_total'],$cur).'<br>Discount: '.money((float)$s['discount_total'],$cur).'</p><h2>Total: '.money((float)$s['total'],$cur).'</h2><p>Paid: '.money((float)$s['net_paid'],$cur).'<br>Balance: '.money((float)$s['balance'],$cur).'</p><button onclick="window.print()">Print</button></div><style>.sidebar,.topbar{display:none}.content{padding:0}.receipt{max-width:680px;margin:30px auto;font-family:Arial}.receipt table{width:100%}.receipt td:last-child{text-align:right}@media print{button{display:none}}</style>';
}
function page_packages(PDO $pdo): void {
 $pkgs=$pdo->query("SELECT pk.*,s.name service FROM packages pk JOIN services s ON s.id=pk.service_id AND s.clinic_id=pk.clinic_id WHERE pk.active=1 AND pk.clinic_id=".clinic_id()." ORDER BY pk.name")->fetchAll();$owned=$pdo->query("SELECT pp.*,CONCAT(p.first_name,' ',p.last_name) patient,pk.name package_name FROM patient_packages pp JOIN patients p ON p.id=pp.patient_id AND p.clinic_id=pp.clinic_id JOIN packages pk ON pk.id=pp.package_id AND pk.clinic_id=pp.clinic_id WHERE pp.clinic_id=".clinic_id()." ORDER BY pp.id DESC")->fetchAll();$services=$pdo->query('SELECT id,name FROM services WHERE clinic_id='.clinic_id().' AND active=1 ORDER BY name')->fetchAll();$patients=$pdo->query("SELECT id,CONCAT(first_name,' ',last_name) name FROM patients WHERE clinic_id=".clinic_id()." ORDER BY last_name")->fetchAll();$apps=$pdo->query("SELECT a.id,CONCAT(p.first_name,' ',p.last_name,' · ',a.starts_at) name FROM appointments a JOIN patients p ON p.id=a.patient_id AND p.clinic_id=a.clinic_id WHERE a.clinic_id=".clinic_id()." ORDER BY a.starts_at DESC LIMIT 100")->fetchAll();
 echo '<div class="page-title"><div><h1>Packages</h1><p>Prepaid treatment sessions, expirations and redemptions.</p></div></div><div class="grid-2">';if(is_admin()){echo '<form class="card form-card" method="post"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="save_package"><div class="card-head"><div><h2>Create package</h2></div></div><div class="form-grid">';field('Package name','name','', 'text',true);select_rows('Service','service_id','',$services,true);field('Sessions','sessions','6','number',true);field('Price','price','0','number',true,'0.01');field('Validity days','validity_days','365','number',true);echo '</div><div class="form-actions"><button class="btn primary">Save package</button></div></form>';}echo '<form class="card form-card" method="post"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="assign_package"><div class="card-head"><div><h2>Assign package</h2></div></div><div class="form-grid">';select_rows('Patient','patient_id','',$patients,true);$packageRows=array_map(fn($r)=>['id'=>$r['id'],'name'=>$r['name'].' · '.$r['sessions'].' sessions · '.money((float)$r['price'])],$pkgs);select_rows('Package','package_id','',$packageRows,true);field('Purchase date','purchased_at',date('Y-m-d'),'date',true);echo '</div><div class="form-actions"><button class="btn primary">Assign to patient</button></div></form></div><div class="card clinical-section"><div class="card-head"><div><h2>Patient packages</h2></div></div><div class="table-wrap"><table><thead><tr><th>Patient</th><th>Package</th><th>Used</th><th>Remaining</th><th>Expires</th><th>Status</th><th>Redeem</th></tr></thead><tbody>';if(!$owned)echo '<tr><td colspan="7" class="empty"><strong>No patient packages yet.</strong><br>Assign a package to a patient to track sessions and expiry here.</td></tr>';foreach($owned as $r){$rem=(int)$r['sessions_total']-(int)$r['sessions_used'];echo '<tr><td>'.e($r['patient']).'</td><td>'.e($r['package_name']).'</td><td>'.$r['sessions_used'].'/'.$r['sessions_total'].'</td><td>'.$rem.'</td><td>'.e($r['expires_at']).'</td><td>'.e(ucfirst($r['status'])).'</td><td>';if($rem>0&&$r['status']==='active'){echo '<form method="post" class="inline-form"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="redeem_package"><input type="hidden" name="patient_package_id" value="'.$r['id'].'"><select name="appointment_id"><option value="">No appointment</option>';foreach($apps as $a)echo '<option value="'.$a['id'].'">'.e($a['name']).'</option>';echo '</select><button class="btn small">Use session</button></form>';}echo '</td></tr>';}echo '</tbody></table></div></div>';
}
function page_financial(PDO $pdo): void {
 $base=clinic_currency();$today=date('Y-m-d');$month=date('Y-m');
 $q=$pdo->prepare("SELECT COALESCE(SUM(total),0) FROM sales WHERE clinic_id=? AND currency=? AND DATE(created_at)=?");$q->execute([clinic_id(),$base,$today]);$salesToday=(float)$q->fetchColumn();
 $q=$pdo->prepare("SELECT COALESCE(SUM(p.amount),0) FROM payments p JOIN sales s ON s.id=p.sale_id AND s.clinic_id=p.clinic_id WHERE p.clinic_id=? AND s.currency=? AND p.status='completed' AND DATE(p.created_at)=?");$q->execute([clinic_id(),$base,$today]);$paidToday=(float)$q->fetchColumn();
 $q=$pdo->prepare("SELECT COALESCE(SUM(total),0) FROM sales WHERE clinic_id=? AND currency=? AND DATE_FORMAT(created_at,'%Y-%m')=?");$q->execute([clinic_id(),$base,$month]);$monthSales=(float)$q->fetchColumn();
 $q=$pdo->prepare("SELECT COALESCE(SUM(s.total-COALESCE((SELECT SUM(amount) FROM payments p WHERE p.sale_id=s.id AND p.clinic_id=s.clinic_id AND p.status='completed'),0)+COALESCE((SELECT SUM(r.amount) FROM refunds r JOIN payments p2 ON p2.id=r.payment_id AND p2.clinic_id=r.clinic_id AND p2.clinic_id=s.clinic_id WHERE p2.sale_id=s.id AND r.clinic_id=s.clinic_id),0)),0) FROM sales s WHERE s.clinic_id=? AND s.currency=?");$q->execute([clinic_id(),$base]);$outstanding=(float)$q->fetchColumn();
 $methods=$pdo->prepare("SELECT p.method,s.currency,SUM(GREATEST(0,p.amount-COALESCE((SELECT SUM(r.amount) FROM refunds r WHERE r.payment_id=p.id AND r.clinic_id=p.clinic_id),0))) total FROM payments p JOIN sales s ON s.id=p.sale_id AND s.clinic_id=p.clinic_id WHERE p.clinic_id=? AND p.status='completed' GROUP BY p.method,s.currency ORDER BY s.currency,total DESC");$methods->execute([clinic_id()]);$methods=$methods->fetchAll();
 $curr=$pdo->prepare("SELECT currency,COUNT(*) invoices,SUM(total) sales_total FROM sales WHERE clinic_id=? GROUP BY currency ORDER BY currency");$curr->execute([clinic_id()]);$curr=$curr->fetchAll();
 echo '<div class="page-title"><div><h1>Financial Dashboard</h1><p>Base-currency KPIs are shown in <strong>'.e($base).'</strong><span>. Other currencies are kept separate to avoid invalid currency totals.</span></p></div></div><div class="stats-grid"><div class="stat"><span>Sales today</span><strong>'.money($salesToday,$base).'</strong></div><div class="stat"><span>Payments today</span><strong>'.money($paidToday,$base).'</strong></div><div class="stat"><span>Sales this month</span><strong>'.money($monthSales,$base).'</strong></div><div class="stat"><span>Outstanding</span><strong>'.money(max(0,$outstanding),$base).'</strong></div></div>';
 echo '<div class="grid-2"><div class="card clinical-section"><div class="card-head"><div><h2>Revenue by currency</h2></div></div><div class="table-wrap"><table><thead><tr><th>Currency</th><th>Invoices</th><th>Sales</th></tr></thead><tbody>';if(!$curr)echo '<tr><td colspan="3" class="empty">No sales yet.</td></tr>';foreach($curr as $r){$c=valid_currency($r['currency']);echo '<tr><td><strong>'.e($c).'</strong></td><td>'.(int)$r['invoices'].'</td><td>'.money((float)$r['sales_total'],$c).'</td></tr>';}echo '</tbody></table></div></div>';
 echo '<div class="card clinical-section"><div class="card-head"><div><h2>Payments by method</h2></div></div><div class="table-wrap financial-method-table"><table><thead><tr><th>Method</th><th>Currency</th><th>Net received</th></tr></thead><tbody>';if(!$methods)echo '<tr><td colspan="3" class="empty">No payments yet.</td></tr>';foreach($methods as $r){$c=valid_currency($r['currency']);echo '<tr><td>'.e(payment_method_label((string)$r['method'])).'</td><td>'.e($c).'</td><td>'.money((float)$r['total'],$c).'</td></tr>';}echo '</tbody></table></div></div></div>';
}



function page_accounting(PDO $pdo): void {
    $cid=clinic_id();$currency=clinic_currency();$settings=accounting_settings($pdo,$cid);
    $from=(string)($_GET['date_from']??date('Y-m-01'));$to=(string)($_GET['date_to']??date('Y-m-t'));
    $validAccountingDate=static function(string $value): bool {$parsed=DateTime::createFromFormat('!Y-m-d',$value);return $parsed!==false&&$parsed->format('Y-m-d')===$value;};if(!$validAccountingDate($from)||!$validAccountingDate($to)||$from>$to){$from=date('Y-m-01');$to=date('Y-m-t');}
    $incomeQ=$pdo->prepare("SELECT p.id,p.created_at,p.amount,p.method,p.reference,s.id sale_id,s.invoice_number,s.currency,CONCAT(pt.first_name,' ',pt.last_name) patient FROM payments p JOIN sales s ON s.id=p.sale_id AND s.clinic_id=p.clinic_id JOIN patients pt ON pt.id=s.patient_id AND pt.clinic_id=s.clinic_id WHERE p.clinic_id=? AND p.status='completed' AND DATE(p.created_at) BETWEEN ? AND ? ORDER BY p.created_at DESC");$incomeQ->execute([$cid,$from,$to]);$income=$incomeQ->fetchAll();
    $expenseQ=$pdo->prepare('SELECT * FROM accounting_expenses WHERE clinic_id=? AND expense_date BETWEEN ? AND ? ORDER BY expense_date DESC,id DESC');$expenseQ->execute([$cid,$from,$to]);$expenses=$expenseQ->fetchAll();
    $invoiceQ=$pdo->prepare("SELECT s.*,CONCAT(p.first_name,' ',p.last_name) patient FROM sales s JOIN patients p ON p.id=s.patient_id AND p.clinic_id=s.clinic_id WHERE s.clinic_id=? AND DATE(s.created_at) BETWEEN ? AND ? ORDER BY s.created_at DESC");$invoiceQ->execute([$cid,$from,$to]);$invoices=$invoiceQ->fetchAll();
    $incomeTotal=0.0;foreach($income as $r)if(valid_currency((string)$r['currency'])===$currency)$incomeTotal+=(float)$r['amount'];$refundQ=$pdo->prepare("SELECT COALESCE(SUM(r.amount),0) FROM refunds r JOIN payments p ON p.id=r.payment_id AND p.clinic_id=r.clinic_id JOIN sales s ON s.id=p.sale_id AND s.clinic_id=p.clinic_id WHERE r.clinic_id=? AND s.currency=? AND DATE(r.created_at) BETWEEN ? AND ?");$refundQ->execute([$cid,$currency,$from,$to]);$refundTotal=(float)$refundQ->fetchColumn();
    $expenseTotal=0.0;foreach($expenses as $r)if(valid_currency((string)$r['currency'])===$currency)$expenseTotal+=(float)$r['amount'];
    $invoiceTotal=0.0;foreach($invoices as $r)if(valid_currency((string)$r['currency'])===$currency)$invoiceTotal+=(float)$r['total'];
    echo '<div class="page-title accounting-title"><div><span class="eyebrow">ACCOUNTING & TAXES</span><h1>Accounting & Taxes</h1><p>Income, expenses, invoice documents and accountant delivery in one organized workspace.</p></div><a class="btn" href="'.e(url('financial')).'">Financial dashboard</a></div>';
    echo '<form method="get" class="card accounting-period"><input type="hidden" name="page" value="accounting"><label><span>From</span><input type="date" name="date_from" value="'.e($from).'"></label><label><span>To</span><input type="date" name="date_to" value="'.e($to).'"></label><button class="btn primary" type="submit">Apply period</button></form>';
    echo '<div class="accounting-kpis"><article><small>Income received</small><strong>'.money($incomeTotal,$currency).'</strong><span>Cash + external card payments recorded</span></article><article><small>Expenses</small><strong>'.money($expenseTotal,$currency).'</strong><span>Clinic costs entered for this period</span></article><article><small>Net cash flow</small><strong>'.money($incomeTotal-$refundTotal-$expenseTotal,$currency).'</strong><span>Income received minus refunds and recorded expenses</span></article><article><small>Invoice sales</small><strong>'.money($invoiceTotal,$currency).'</strong><span>Invoices created: <em>'.count($invoices).'</em></span></article></div>';
    echo '<div class="accounting-layout"><section class="card accounting-main"><div class="card-head"><div><span class="card-kicker">INCOME</span><h2>Money received</h2><p>Every completed payment stays visible here, regardless of cash or card.</p></div><span class="badge">'.count($income).' payments</span></div><div class="table-wrap"><table><thead><tr><th>Date</th><th>Invoice</th><th>Patient</th><th>Method</th><th>Amount</th></tr></thead><tbody>';
    if(!$income)echo '<tr><td colspan="5" class="empty">No payments in this period.</td></tr>';foreach($income as $r){$cur=valid_currency((string)$r['currency']);echo '<tr><td>'.e(format_date_local($r['created_at'],true)).'</td><td><a href="'.e(url('sale_view',['id'=>$r['sale_id']])).'"><strong>'.e($r['invoice_number']).'</strong></a></td><td>'.e($r['patient']).'</td><td>'.e(payment_method_label((string)$r['method'])).'</td><td><strong>'.money((float)$r['amount'],$cur).'</strong></td></tr>';}echo '</tbody></table></div></section>';
    echo '<aside class="card expense-create"><div class="card-head"><div><span class="card-kicker">EXPENSES</span><h2>Add clinic expense</h2><p>Record materials, services, rent, software and other business costs.</p></div></div>';
    if(has_permission('accounting.manage')){echo '<form method="post" enctype="multipart/form-data" class="accounting-expense-form"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="save_expense"><div class="form-grid">';field('Expense date','expense_date',date('Y-m-d'),'date',true);field('Vendor / supplier','vendor','', 'text',true);field('Category','category','');field('Amount','amount','','number',true,'0.01');field('Tax amount','tax_amount','0','number',false,'0.01');select_field('Currency','currency',$currency,currency_options());field('Payment method','payment_method','');field('Reference','reference','');textarea_field('Description','description','','wide');echo '<label class="wide accounting-upload"><span>Invoice / receipt document</span><input type="file" name="document" accept=".pdf,.xml,.jpg,.jpeg,.png,application/pdf,application/xml,text/xml,image/jpeg,image/png"><small>PDF, XML, JPG or PNG · up to 12 MB</small></label></div><button class="btn primary full" type="submit">Save expense</button></form>';}
    echo '</aside></div>';
    echo '<section class="card accounting-expense-history"><div class="card-head"><div><span class="card-kicker">EXPENSE HISTORY</span><h2>Recorded expenses</h2><p>Documents stay attached to the expense and can be shared with the accountant.</p></div></div><div class="table-wrap"><table><thead><tr><th>Date</th><th>Vendor</th><th>Category</th><th>Amount</th><th>Document</th><th></th></tr></thead><tbody>';
    if(!$expenses)echo '<tr><td colspan="6" class="empty">No expenses in this period.</td></tr>';foreach($expenses as $r){$cur=valid_currency((string)$r['currency']);echo '<tr><td>'.e(format_date_local($r['expense_date'])).'</td><td><strong>'.e($r['vendor']).'</strong><small>'.e($r['description']?:$r['reference']).'</small></td><td>'.e($r['category']?:'—').'</td><td><strong>'.money((float)$r['amount'],$cur).'</strong><small>Tax: '.money((float)$r['tax_amount'],$cur).'</small></td><td>'.(!empty($r['document_stored_name'])?'<a class="btn small" target="_blank" href="'.e(app_base_url().'/index.php?page=accounting_document&id='.(int)$r['id']).'">Open document</a>':'—').'</td><td>';if(has_permission('accounting.manage'))echo '<form method="post" onsubmit="return confirm(\'Delete this expense?\')"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="delete_expense"><input type="hidden" name="id" value="'.(int)$r['id'].'"><button class="btn small danger" type="submit">Delete</button></form>';echo '</td></tr>';}echo '</tbody></table></div></section>';
    echo '<section class="card accountant-center"><div class="accountant-center-copy"><span class="eyebrow">ACCOUNTANT CENTER</span><h2>Send everything your accountant needs</h2><p>Clinivexa creates a secure 7-day package with income CSV, expense CSV, invoice views and uploaded expense documents for the selected dates.</p><div class="accountant-package-features"><span>Income & payment history</span><span>Expenses & tax amounts</span><span>Invoice views</span><span>Uploaded PDF / XML receipts</span></div></div><div class="accountant-center-forms">';
    if(has_permission('accounting.manage')){echo '<form method="post" class="accountant-contact-form"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="save_accounting_settings"><h3>Accountant contact</h3>';field('Accountant name','accountant_name',(string)($settings['accountant_name']??''));field('Accountant email','accountant_email',(string)($settings['accountant_email']??''),'email',true);echo '<button class="btn" type="submit">Save accountant</button></form><form method="post" class="accountant-send-form"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="send_accounting_package"><h3>Send accounting package</h3>';field('Send to','accountant_email',(string)($settings['accountant_email']??''),'email',true);field('From','date_from',$from,'date',true);field('To','date_to',$to,'date',true);echo '<button class="btn primary full" type="submit">Send to accountant</button><small>The accountant receives a secure link. No Clinivexa login is required.</small></form>';}
    echo '</div></section>';
}

function serve_accounting_document(PDO $pdo,string $token,int $id): void {
    header('Cache-Control: private, no-store, max-age=0');
    header('Pragma: no-cache');
    header('Referrer-Policy: no-referrer');
    header('X-Content-Type-Options: nosniff');
    $clinicId=0;$package=[];
    if($token!==''){$package=accounting_package_lookup($pdo,$token);if(!$package){http_response_code(404);exit('Accounting package not found or expired.');}$clinicId=(int)$package['clinic_id'];}
    elseif(auth_user() && has_permission('accounting.view')){$clinicId=clinic_id();}
    else{http_response_code(403);exit('Access denied.');}
    $q=$pdo->prepare('SELECT * FROM accounting_expenses WHERE id=? AND clinic_id=? LIMIT 1');$q->execute([$id,$clinicId]);$r=$q->fetch();if(!$r||empty($r['document_stored_name'])){http_response_code(404);exit('Document not found.');}
    if($package && ((string)$r['expense_date']<(string)$package['date_from']||(string)$r['expense_date']>(string)$package['date_to'])){http_response_code(403);exit('Document is outside this package period.');}
    $file=app_path('uploads/accounting').'/'.$clinicId.'/'.basename((string)$r['document_stored_name']);if(!is_file($file)){http_response_code(404);exit('Document file is missing.');}
    $mime=(string)($r['document_mime']?:'application/octet-stream');$name=str_replace('"','',basename((string)($r['document_original_name']?:'accounting-document')));header('Content-Type: '.$mime);header('Content-Disposition: inline; filename="'.$name.'"');header('Content-Length: '.filesize($file));header('X-Content-Type-Options: nosniff');header('Cache-Control: private, no-store, max-age=0');readfile($file);
}

function serve_accounting_export(PDO $pdo,string $token,string $kind): void {
    header('Cache-Control: private, no-store, max-age=0');
    header('Pragma: no-cache');
    header('Referrer-Policy: no-referrer');
    header('X-Content-Type-Options: nosniff');
    $package=accounting_package_lookup($pdo,$token);if(!$package){http_response_code(404);exit('Accounting package not found or expired.');}$cid=(int)$package['clinic_id'];$from=(string)$package['date_from'];$to=(string)$package['date_to'];
    header('X-Robots-Tag: noindex, nofollow, noarchive');header('Cache-Control: private, no-store, max-age=0');header('X-Content-Type-Options: nosniff');
    header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="clinivexa-'.$kind.'-'.$from.'-'.$to.'.csv"');$out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");
    if($kind==='expenses'){fputcsv($out,['Date','Vendor','Category','Description','Amount','Tax','Currency','Payment method','Reference']);$q=$pdo->prepare('SELECT * FROM accounting_expenses WHERE clinic_id=? AND expense_date BETWEEN ? AND ? ORDER BY expense_date,id');$q->execute([$cid,$from,$to]);foreach($q->fetchAll() as $r)fputcsv($out,[$r['expense_date'],$r['vendor'],$r['category'],$r['description'],$r['amount'],$r['tax_amount'],$r['currency'],$r['payment_method'],$r['reference']]);}
    else{fputcsv($out,['Date','Invoice','Patient','Payment method','Amount','Currency','Reference']);$q=$pdo->prepare("SELECT p.created_at,s.invoice_number,CONCAT(pt.first_name,' ',pt.last_name) patient,p.method,p.amount,s.currency,p.reference FROM payments p JOIN sales s ON s.id=p.sale_id AND s.clinic_id=p.clinic_id JOIN patients pt ON pt.id=s.patient_id AND pt.clinic_id=s.clinic_id WHERE p.clinic_id=? AND p.status='completed' AND DATE(p.created_at) BETWEEN ? AND ? ORDER BY p.created_at");$q->execute([$cid,$from,$to]);foreach($q->fetchAll() as $r)fputcsv($out,[$r['created_at'],$r['invoice_number'],$r['patient'],payment_method_label((string)$r['method']),$r['amount'],$r['currency'],$r['reference']]);}
    fclose($out);
}

function page_public_accounting_invoice(PDO $pdo,string $token,int $saleId): void {
    header('Cache-Control: private, no-store, max-age=0');
    header('Pragma: no-cache');
    header('Referrer-Policy: no-referrer');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex, nofollow, noarchive');header('Cache-Control: private, no-store, max-age=0');
    $package=accounting_package_lookup($pdo,$token);if(!$package||$saleId<1){http_response_code(404);exit('Invoice not found.');}$q=$pdo->prepare("SELECT s.*,CONCAT(p.first_name,' ',p.last_name) patient FROM sales s JOIN patients p ON p.id=s.patient_id AND p.clinic_id=s.clinic_id WHERE s.id=? AND s.clinic_id=? AND DATE(s.created_at) BETWEEN ? AND ? LIMIT 1");$q->execute([$saleId,(int)$package['clinic_id'],$package['date_from'],$package['date_to']]);$s=$q->fetch();if(!$s){http_response_code(404);exit('Invoice not found.');}$it=$pdo->prepare('SELECT * FROM sale_items WHERE sale_id=? ORDER BY id');$it->execute([$saleId]);$items=$it->fetchAll();$cur=valid_currency((string)$s['currency']);
    echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($s['invoice_number']).' · '.e($package['clinic_name']).'</title><style>body{font-family:Arial,sans-serif;background:#f6f7fb;color:#20263a;margin:0;padding:28px}.sheet{max-width:850px;margin:auto;background:#fff;border:1px solid #e5e8f0;border-radius:18px;padding:34px}.top{display:flex;justify-content:space-between;gap:20px}.muted{color:#6f7687}table{width:100%;border-collapse:collapse;margin-top:24px}th,td{padding:12px;border-bottom:1px solid #eceef4;text-align:left}th{text-transform:uppercase;font-size:11px;color:#757d90}.right{text-align:right}.totals{margin-left:auto;max-width:330px;margin-top:24px}.totals p{display:flex;justify-content:space-between}.total{font-size:20px;font-weight:800}.print{margin-top:24px;padding:10px 15px;border:0;border-radius:10px;background:#5b3df5;color:#fff;font-weight:700}@media print{body{background:#fff;padding:0}.sheet{border:0}.print{display:none}}</style></head><body><main class="sheet"><div class="top"><div><h1>'.e($package['clinic_name']).'</h1><p class="muted">Accounting package invoice view</p></div><div><strong>'.e($s['invoice_number']).'</strong><p class="muted">'.e(format_date_local($s['created_at'],true)).'</p></div></div><p><strong>Patient:</strong> '.e($s['patient']).'</p><table><thead><tr><th>Description</th><th>Qty</th><th>Price</th><th>Tax</th><th class="right">Total</th></tr></thead><tbody>';foreach($items as $r)echo '<tr><td>'.e($r['description']).'</td><td>'.e((string)$r['quantity']).'</td><td>'.money((float)$r['unit_price'],$cur).'</td><td>'.money((float)$r['line_tax'],$cur).'</td><td class="right">'.money((float)$r['line_total'],$cur).'</td></tr>';echo '</tbody></table><div class="totals"><p><span>Subtotal</span><strong>'.money((float)$s['subtotal'],$cur).'</strong></p><p><span>Tax</span><strong>'.money((float)$s['tax_total'],$cur).'</strong></p><p><span>Discount</span><strong>-'.money((float)$s['discount_total'],$cur).'</strong></p><p class="total"><span>Total</span><strong>'.money((float)$s['total'],$cur).'</strong></p></div><button class="print" onclick="window.print()">Print / Save PDF</button></main></body></html>';
}

function page_public_accounting_package(PDO $pdo,string $token): void {
    header('Cache-Control: private, no-store, max-age=0');
    header('Pragma: no-cache');
    header('Referrer-Policy: no-referrer');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex, nofollow, noarchive');header('Cache-Control: private, no-store, max-age=0');
    $p=accounting_package_lookup($pdo,$token);if(!$p){http_response_code(404);echo '<h2>Accounting package unavailable</h2><p>This secure link is invalid or expired.</p>';return;}$pdo->prepare('UPDATE accounting_packages SET downloaded_at=COALESCE(downloaded_at,?) WHERE id=?')->execute([date('Y-m-d H:i:s'),$p['id']]);
    $cid=(int)$p['clinic_id'];$from=(string)$p['date_from'];$to=(string)$p['date_to'];$iq=$pdo->prepare("SELECT s.*,CONCAT(pt.first_name,' ',pt.last_name) patient FROM sales s JOIN patients pt ON pt.id=s.patient_id AND pt.clinic_id=s.clinic_id WHERE s.clinic_id=? AND DATE(s.created_at) BETWEEN ? AND ? ORDER BY s.created_at DESC");$iq->execute([$cid,$from,$to]);$invoices=$iq->fetchAll();$eq=$pdo->prepare('SELECT * FROM accounting_expenses WHERE clinic_id=? AND expense_date BETWEEN ? AND ? ORDER BY expense_date DESC');$eq->execute([$cid,$from,$to]);$expenses=$eq->fetchAll();
    echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Accounting package · '.e($p['clinic_name']).'</title><style>body{font-family:Inter,Arial,sans-serif;background:#f5f6fb;color:#1f2740;margin:0}.wrap{max-width:1050px;margin:auto;padding:40px 20px}.hero{background:linear-gradient(135deg,#171d37,#5b3df5);color:#fff;padding:32px;border-radius:24px}.hero h1{margin:6px 0}.hero p{color:#ddd9ff}.actions{display:flex;gap:10px;flex-wrap:wrap;margin:18px 0}.btn{display:inline-block;padding:11px 15px;border-radius:10px;background:#fff;color:#31256d;text-decoration:none;font-weight:800}.card{background:#fff;border:1px solid #e4e7ef;border-radius:18px;margin-top:18px;padding:22px}table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:11px;border-bottom:1px solid #edf0f5}th{font-size:11px;text-transform:uppercase;color:#737b90}.pill{display:inline-block;padding:5px 8px;border-radius:99px;background:#f0edff;color:#4d3bb1;font-size:12px}.doc{display:flex;justify-content:space-between;gap:12px;align-items:center;padding:12px 0;border-bottom:1px solid #edf0f5}.doc:last-child{border:0}@media(max-width:700px){.wrap{padding:18px 12px}.card{overflow:auto}}</style></head><body><main class="wrap"><section class="hero"><span class="pill">SECURE ACCOUNTING PACKAGE</span><h1>'.e($p['clinic_name']).'</h1><p>'.e($from).' → '.e($to).' · Link expires '.e(format_date_local($p['expires_at'],true)).'</p><div class="actions"><a class="btn" href="'.e(app_base_url().'/index.php?page=accounting_export&kind=income&token='.rawurlencode($token)).'">Download income CSV</a><a class="btn" href="'.e(app_base_url().'/index.php?page=accounting_export&kind=expenses&token='.rawurlencode($token)).'">Download expenses CSV</a></div></section><section class="card"><h2>Invoices</h2><p>'.count($invoices).' invoice'.(count($invoices)===1?'':'s').' in this period.</p><table><thead><tr><th>Date</th><th>Invoice</th><th>Patient</th><th>Total</th><th></th></tr></thead><tbody>';if(!$invoices)echo '<tr><td colspan="5">No invoices.</td></tr>';foreach($invoices as $r){$cur=valid_currency((string)$r['currency']);echo '<tr><td>'.e(format_date_local($r['created_at'])).'</td><td><strong>'.e($r['invoice_number']).'</strong></td><td>'.e($r['patient']).'</td><td>'.money((float)$r['total'],$cur).'</td><td><a href="'.e(app_base_url().'/index.php?page=accounting_invoice&token='.rawurlencode($token).'&id='.(int)$r['id']).'">View / PDF</a></td></tr>';}echo '</tbody></table></section><section class="card"><h2>Expense documents</h2>'; $docs=0;foreach($expenses as $r)if(!empty($r['document_stored_name'])){$docs++;echo '<div class="doc"><span><strong>'.e($r['vendor']).'</strong><small> · '.e($r['expense_date']).' · '.money((float)$r['amount'],valid_currency((string)$r['currency'])).'</small></span><a href="'.e(app_base_url().'/index.php?page=accounting_document&token='.rawurlencode($token).'&id='.(int)$r['id']).'">Open document</a></div>';}if(!$docs)echo '<p>No uploaded expense documents in this period.</p>';echo '</section></main></body></html>';
}

function page_users(PDO $pdo): void {
    $clinic=current_clinic()?:[];$rowsQuery=$pdo->prepare('SELECT id,name,username,email,role,active,last_login_at FROM users WHERE clinic_id=? ORDER BY CASE WHEN role=\'owner\' THEN 0 ELSE 1 END,name');$rowsQuery->execute([clinic_id()]);$rows=$rowsQuery->fetchAll();
    $total=count($rows);$active=0;foreach($rows as $row)if((int)$row['active']===1)$active++;
    $limit=max(0,(int)($clinic['max_users']??0));$available=max(0,$limit-$active);
    echo '<div class="page-title"><div><span class="eyebrow">ACCESS MANAGEMENT</span><h1>User Accounts</h1><p>Every employee has an individual username, password, role and access status.</p></div><a class="btn primary" href="'.url('user_form').'">+ New user</a></div>';
    echo '<section class="user-account-summary" aria-label="Account summary"><article class="user-account-stat"><span>Total accounts</span><strong>'.$total.'</strong></article><article class="user-account-stat"><span>Active accounts</span><strong>'.$active.'</strong></article><article class="user-account-stat"><span>Available seats</span><strong>'.($limit>0?$available:'—').($limit>0?'<small> / '.$limit.'</small>':'').'</strong></article></section>';
    echo '<div class="card user-accounts-card"><div class="table-wrap"><table><thead><tr><th>User</th><th>Login</th><th>Role</th><th>Status</th><th>Last login</th><th></th></tr></thead><tbody>';
    if(!$rows)echo '<tr><td colspan="6" class="empty"><div class="user-accounts-empty"><strong>No user accounts yet</strong><p>Add a user account to give a team member access to this clinic.</p><a class="btn primary small" href="'.url('user_form').'">Create first user</a></div></td></tr>';
    foreach($rows as $r){$isOwner=(string)$r['role']==='owner';$lastLogin=!empty($r['last_login_at'])?format_date_local((string)$r['last_login_at'],true):'Never';echo '<tr><td><div class="user-account-identity"><strong>'.e($r['name']).'</strong><small>'.e($r['email']).'</small></div></td><td>'.e($r['username']).'</td><td>'.e(ucwords(str_replace('_',' ',$r['role']))).'</td><td><span class="badge badge-'.((int)$r['active']?'completed':'cancelled').'">'.((int)$r['active']?'Active':'Disabled').'</span></td><td>'.e($lastLogin).'</td><td>'.($isOwner?'<span class="user-owner-note"><strong>Owner account</strong><small>Managed from the platform clinic profile.</small></span>':'<a class="btn small" href="'.url('user_form',['id'=>$r['id']]).'">Open</a>').'</td></tr>';}
    echo '</tbody></table></div></div>';
}
function page_user_form(PDO $pdo): void {
    $idRaw=$_GET['id']??0;$id=is_scalar($idRaw)?(int)$idRaw:0;$r=['name'=>'','username'=>'','email'=>'','role'=>'receptionist','active'=>1];
    if($id){$q=$pdo->prepare('SELECT * FROM users WHERE id=? AND clinic_id=? LIMIT 1');$q->execute([$id,clinic_id()]);$found=$q->fetch();if(!$found){flash('error','User account not found in this clinic.');redirect('users');}if((string)$found['role']==='owner'){flash('error','This account is managed from the clinic profile and cannot be edited here.');redirect('users');}$r=$found;}
    echo '<div class="page-title"><div><span class="eyebrow">ACCESS MANAGEMENT</span><h1>'.($id?'Edit user':'New user').'</h1><p>Give each team member a separate login. Usernames and email addresses must be unique across Clinivexa.</p></div><a class="btn" href="'.url('users').'">Back</a></div>';
    echo '<div class="user-form-guidance"><strong>New users must change their temporary password when they first sign in.</strong></div><form method="post" class="card form-card user-account-form" autocomplete="off"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="save_user"><input type="hidden" name="id" value="'.$id.'"><div class="form-grid">';
    field('Full name','name',$r['name'],'text',true);field('Username','username',$r['username'],'text',true);field('Email','email',$r['email'],'email',true);select_field('Role','role',$r['role'],['admin'=>'Administrator','manager'=>'Clinic manager','receptionist'=>'Receptionist','professional'=>'Professional','accountant'=>'Accountant','inventory'=>'Inventory','marketing'=>'Marketing','auditor'=>'Read-only auditor']);field($id?'New password (leave blank to keep current)':'Temporary password','password','','password',!$id);
    echo '<label class="check-field"><input type="checkbox" name="active" value="1" '.(!empty($r['active'])?'checked':'').'> Active account</label></div><div class="form-actions"><button class="btn primary">Save user</button></div></form>';
}

function page_my_account(PDO $pdo): void {
    $u=auth_user();
    $langs=supported_languages();
     $mfa=mfa_user_row($pdo,(int)$u['id']);$recoveryReveal=$_SESSION['mfa_recovery_reveal']??null;unset($_SESSION['mfa_recovery_reveal']);
    echo '<div class="page-title"><div><span class="eyebrow">ACCOUNT SECURITY</span><h1>My Account</h1><p>Personal login and security.</p></div></div>';
    if(!empty($u['must_change_password'])){
        echo '<div class="alert warning"><strong>Temporary password in use.</strong> Change your password now to unlock the rest of Clinivexa.</div>';
    }
    echo '<div class="my-account-layout">'
        .'<section class="card my-account-profile" aria-labelledby="account-profile-title">'
        .'<div class="my-account-identity"><div class="account-avatar">'.e(initials((string)$u['name'])).'</div>'
        .'<div><span class="eyebrow">ACCOUNT PROFILE</span><h2 id="account-profile-title">'.e((string)$u['name']).'</h2>'
        .'<span class="badge info">'.e(ucwords(str_replace('_',' ',(string)$u['role']))).'</span></div></div>'
        .'<div class="my-account-details"><div><span>Username</span><strong>'.e((string)$u['username']).'</strong></div>'
        .'<div><span>Email</span><strong>'.e((string)$u['email']).'</strong></div></div></section>'
        .'<section class="card form-card my-account-panel mfa-security-panel"><div class="card-head"><div><h2>Multi-factor authentication</h2><p>'.(!empty($mfa['enabled_at'])?'Enabled. Sign-ins require an authenticator code or recovery code.':'Add an authenticator app as a second sign-in step.').'</p></div><span class="badge '.(!empty($mfa['enabled_at'])?'success':'info').'">'.(!empty($mfa['enabled_at'])?'Enabled':'Not enabled').'</span></div>';
    if(is_array($recoveryReveal)&&$recoveryReveal){echo '<section class="mfa-recovery-sheet" aria-labelledby="mfa-recovery-title"><div class="mfa-recovery-heading"><span class="mfa-recovery-icon" aria-hidden="true">!</span><div><h3 id="mfa-recovery-title">Save these recovery codes now.</h3><p>Each code works once. They will not be shown again. Store them somewhere private and never share a screenshot.</p></div></div><ol class="mfa-recovery-codes">';foreach($recoveryReveal as $index=>$code)echo '<li><span class="mfa-code-index">'.str_pad((string)($index+1),2,'0',STR_PAD_LEFT).'</span><code>'.e((string)$code).'</code></li>';echo '</ol></section>';}
    if(!empty($mfa['enabled_at'])){
        echo '<div class="mfa-security-actions">';
        echo '<details class="mfa-security-action"><summary>Generate new recovery codes</summary>';
        echo '<div class="mfa-action-content"><p>Creating a new set invalidates all previous recovery codes.</p>';
        echo '<form method="post" class="mfa-action-form">';
        echo '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
        echo '<input type="hidden" name="action" value="mfa_regenerate_recovery">';
        echo '<label>Current password<input type="password" name="current_password" autocomplete="current-password" required></label>';
        echo '<label>Authenticator or recovery code<input type="text" name="factor" autocomplete="one-time-code" required></label>';
        echo '<button class="btn primary" type="submit">Generate new recovery codes</button></form></div></details>';
        echo '<details class="mfa-security-action mfa-security-action-danger"><summary>Turn off MFA</summary>';
        echo '<div class="mfa-action-content"><p>Future sign-ins will no longer ask for an authenticator or recovery code.</p>';
        echo '<form method="post" class="mfa-action-form">';
        echo '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
        echo '<input type="hidden" name="action" value="mfa_disable">';
        echo '<label>Current password<input type="password" name="current_password" autocomplete="current-password" required></label>';
        echo '<label>Authenticator or recovery code<input type="text" name="factor" autocomplete="one-time-code" required></label>';
        echo '<button class="btn danger" type="submit">Turn off MFA</button></form></div></details></div>';
    }elseif(!empty($mfa['pending_secret_ciphertext'])&&!empty($mfa['pending_expires_at'])&&strtotime((string)$mfa['pending_expires_at'])>=time()){
        try{$secret=mfa_decrypt($mfa['pending_secret_ciphertext']);}catch(Throwable $e){$secret=null;}
        if($secret){$uri='otpauth://totp/'.rawurlencode('Clinivexa:'.(string)$u['email']).'?secret='.rawurlencode($secret).'&issuer=Clinivexa&algorithm=SHA1&digits=6&period=30';echo '<div class="alert info"><strong>Authenticator setup expires in 10 minutes.</strong><p>Scan this code with your authenticator app.</p><div class="mfa-qr-panel"><div id="clinivexa-mfa-qr" data-otpauth="'.e($uri).'" aria-label="Authenticator setup QR code"></div></div><small>If you cannot scan it, use this setup key:</small><p><code class="mfa-secret">'.e($secret).'</code></p><p>Account: '.e((string)$u['email']).'</p><a class="btn small" href="'.e($uri).'">Open authenticator app</a></div><script src="assets/qrcode.min.js?v=20261201-mfa-qr"></script><script src="assets/mfa-qr-init.js?v=20261201-mfa-qr"></script><form method="post" class="form-grid"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="mfa_confirm">';field('Current password','current_password','','password',true);field('6-digit authenticator code','code','','text',true);echo '<div class="form-actions"><button class="btn primary" type="submit">Confirm and enable MFA</button></div></form>';}
    }else{
        echo '<form method="post" class="form-grid"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="mfa_begin">';field('Current password','current_password','','password',true);echo '<div class="form-actions"><button class="btn primary" type="submit">Set up MFA</button></div></form>';
    }
    echo '</section>'
        .'<form method="post" class="card form-card my-account-panel"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="save_language">'
        .'<div class="card-head"><div><h2>Interface language</h2><p>Your interface will use this language after saving.</p></div></div><label>Language<select name="language" required>';
    foreach($langs as $code=>$name){
        echo '<option value="'.e((string)$code).'" '.($code===current_language()?'selected':'').'>'.e((string)$name).'</option>';
    }
    echo '</select><small class="field-help">Choose the language you want to use throughout Clinivexa.</small></label>'
        .'<div class="form-actions"><button class="btn primary" type="submit">Save language</button></div></form>'
        .'<form method="post" class="card form-card my-account-panel"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="change_my_password">'
        .'<div class="card-head"><div><h2>Change password</h2><p>Use at least 8 characters. Choose a password you do not use for another account.</p></div></div><div class="form-grid">';
    field('Current password','current_password','','password',true);
    field('New password','new_password','','password',true);
    field('Confirm new password','confirm_password','','password',true);
    echo '</div><div class="form-actions"><button class="btn primary" type="submit">Change password</button></div></form></div>';
}
function page_fiscal_invoicing(PDO $pdo): void {
    $clinic=current_clinic()?:[];
    $country=valid_country_code((string)($clinic['country_code']??'OTHER'));
    $profile=fiscal_profile_for_country($country);
    $mode=clinic_fiscal_mode($clinic);
    $regime=fiscal_profile_regime($country);
    $taxReady=trim((string)($clinic['tax_number']??''))!=='';$enabled=clinic_fiscal_invoicing_enabled($clinic);
    $connection=clinic_fiscal_connection($pdo,clinic_id());
    if($connection && valid_country_code((string)($connection['country_code'] ?? 'OTHER'))!==$country) $connection=[];
    $providerOptions=fiscal_provider_options_for_country($country);
    $providerCode=(string)($connection['provider_code'] ?? ($providerOptions[0]['code'] ?? 'manual_profile'));
    $provider=fiscal_provider_definition($country,$providerCode) ?: ($providerOptions[0] ?? ['code'=>'manual_profile','name'=>'Manual profile only','fields'=>[],'hint'=>'']);
    $connectionSummary=clinic_fiscal_connection_summary($connection,$country);
    $credentials=(array)($connection['credentials'] ?? []);
    $environment=(string)($connection['environment_mode'] ?? 'sandbox');
    $softwareId=trim((string)($credentials['software_id'] ?? ($clinic['fiscal_software_id'] ?? '')));
    if($softwareId==='') $softwareId='CLINIVEXA-'.str_pad((string)clinic_id(),6,'0',STR_PAD_LEFT);
    $credentials=array_merge([
        'provider_company'=>'','account_label'=>'','api_key'=>'','api_secret'=>'','username'=>'','password'=>'','software_id'=>$softwareId,'sender_id'=>(string)($connection['sender_id'] ?? ''),'endpoint_url'=>(string)($connection['endpoint_url'] ?? ''),
    ],$credentials);
    $stats=['prepared'=>0,'latest'=>null];
    try{$q=$pdo->prepare('SELECT COUNT(*) c,MAX(created_at) latest FROM fiscal_invoice_records WHERE clinic_id=? AND regime=?');$q->execute([clinic_id(),$regime]);$r=$q->fetch()?:[];$stats=['prepared'=>(int)($r['c']??0),'latest'=>$r['latest']??null];}catch(Throwable $e){}
    try{$q=$pdo->prepare('SELECT f.*,s.patient_id,CONCAT(p.first_name," ",p.last_name) patient_name FROM fiscal_invoice_records f JOIN sales s ON s.id=f.sale_id AND s.clinic_id=f.clinic_id JOIN patients p ON p.id=s.patient_id AND p.clinic_id=s.clinic_id WHERE f.clinic_id=? AND f.regime=? ORDER BY f.id DESC LIMIT 20');$q->execute([clinic_id(),$regime]);$records=$q->fetchAll();}catch(Throwable $e){$records=[];}
    $providerOptionsForUi=$providerOptions;foreach($providerOptionsForUi as &$providerOption){$providerOption['name']=translate_plain_text((string)$providerOption['name'],current_language());$providerOption['hint']=translate_plain_text((string)$providerOption['hint'],current_language());}unset($providerOption);$providerJson=json_encode($providerOptionsForUi,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    $fieldLabels=['provider_company'=>'Provider company name','account_label'=>'Clinic account / tenant ID','api_key'=>'API key','api_secret'=>'API secret / token','username'=>'Username','password'=>'Password','software_id'=>'Software / installation ID','sender_id'=>'Sender / emitter ID','endpoint_url'=>'Endpoint URL'];
    $fieldLabels=array_map(static fn($label)=>translate_plain_text((string)$label,current_language()),$fieldLabels);
    $fieldHelp=['provider_company'=>'The PAC, access point or fiscal provider chosen by this clinic.','account_label'=>'The clinic account, tenant or integration identifier given by the provider.','api_key'=>'The provider API key used by this clinic.','api_secret'=>'The secret token for this clinic. Leave blank to keep the saved value.','username'=>'Provider login or issuing username.','password'=>'Provider password. Leave blank to keep the saved value.','software_id'=>'Clinivexa installation or software identifier used by the provider profile.','sender_id'=>'Optional sender, emitter or mailbox identifier for the clinic.','endpoint_url'=>'Optional custom endpoint when the clinic provider gives one.'];
    $statusMap=['not_configured'=>'Not configured','incomplete'=>'Needs information','manual'=>'Manual profile only','ready_for_testing'=>'Saved · ready to test','validated_locally'=>'Validated locally'];
    $statusLabel=$statusMap[$connectionSummary['status'] ?? 'not_configured'] ?? 'Not configured';
    $stepsDone=0; if($taxReady) $stepsDone++; if(($connectionSummary['status'] ?? '')!=='not_configured') $stepsDone++; if(in_array(($connectionSummary['status'] ?? ''),['manual','validated_locally'],true)) $stepsDone++;
    $progressPct=(int)round(($stepsDone/3)*100);
    echo '<link rel="stylesheet" href="assets/fiscal-workspace.css?v=20260915-39"><div class="fiscal-workspace">';
    echo '<div class="page-title fiscal-page-title"><div><span class="eyebrow">CLINIC-OWNED FISCAL HUB</span><h1>Fiscal Invoicing</h1><p>Each clinic connects and manages its own tax profile, provider credentials and readiness workflow. Clinivexa keeps the experience simple and organized.</p></div>'.(is_owner()?'<a class="btn primary" href="'.e(url('clinic_settings')).'#country-fiscal-center">Open clinic settings</a>':'').'</div>';
    echo '<section class="card fiscal-command-center"><div class="fiscal-command-top"><div class="fiscal-command-brand"><div class="fiscal-country-code">'.e($country).'</div><div><span class="card-kicker">'.e(strtoupper((string)$profile['country_name'])).'</span><h2 data-i18n-skip>'.e((string)$profile['system']).'</h2><p data-i18n-skip>'.e((string)$profile['authority']).' · '.e((string)$profile['transport']).'</p></div></div><div class="fiscal-command-status"><span class="status-pill status-'.e((string)($connectionSummary['status'] ?? 'not_configured')).'">'.e($statusLabel).'</span><strong>'.$progressPct.'%</strong><small>setup progress</small></div></div>';
    echo '<div class="fiscal-command-grid">';
    echo '<article><small>Tax authority</small><strong data-i18n-skip>'.e((string)$profile['authority']).'</strong><p>Country profile selected automatically from the clinic country.</p></article>';
    echo '<article><small>Expected identifier</small><strong data-i18n-skip>'.e((string)$profile['tax_id_label']).'</strong><p>'.($taxReady?e((string)$clinic['tax_number']):'Add the clinic tax registration in Clinic Settings.').'</p></article>';
    echo '<article><small>Provider</small><strong>'.e((string)($connectionSummary['provider_label'] ?? 'Not configured')).'</strong><p>'.e(($connectionSummary['environment'] ?? 'sandbox')==='production'?'Production profile':'Sandbox / test profile').'</p></article>';
    echo '<article><small>Local snapshots</small><strong>'.(int)$stats['prepared'].'</strong><p>'.($stats['latest']?'Last: '.e(format_date_local($stats['latest'],true)):'No local fiscal snapshots yet').'</p></article>';
    echo '</div>';
    echo '<div class="fiscal-command-footer"><span>Clinic-owned credentials are stored separately per clinic.</span><span>Clinivexa never shares one clinic’s fiscal provider access with another clinic.</span><span>Government submission remains disabled until a real country connector is implemented.</span></div></section>';

    echo '<section class="card fiscal-master-switch '.($enabled?'is-on':'is-off').'"><div><span class="eyebrow">CLINIVEXA FISCAL INVOICING</span><h2>Use Clinivexa fiscal invoicing?</h2><p>'.($enabled?'Yes. Checkout can ask whether the patient wants a fiscal invoice and Clinivexa will require the clinic fiscal setup.':'No. Clinivexa records normal sales and payments, while the clinic handles fiscal invoicing outside the platform.').'</p></div>';
    if(is_owner()){echo '<form method="post" class="fiscal-switch-actions"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="toggle_fiscal_invoicing"><button class="fiscal-choice-btn '.(!$enabled?'selected':'').'" aria-pressed="'.(!$enabled?'true':'false').'" type="submit" name="enabled" value="0"><strong>No</strong><small>Invoice outside Clinivexa</small></button><button class="fiscal-choice-btn '.($enabled?'selected':'').'" aria-pressed="'.($enabled?'true':'false').'" type="submit" name="enabled" value="1"><strong>Yes</strong><small>Use the clinic fiscal flow</small></button></form>';}
    echo '</section>';
    echo '<div class="fiscal-quick-grid">';
    echo '<section class="card fiscal-progress-card"><div class="card-head"><div><h2>Setup progress</h2><p>A simple path for each clinic owner or manager.</p></div></div><div class="fiscal-progress-track"><i style="width:'.$progressPct.'%"></i></div><div class="fiscal-step-grid"><a href="#fiscal-identity" class="'.($taxReady?'done':'todo').'"><b>Step 1</b><strong>Tax identity</strong><small>'.($taxReady?'Configured':'Missing '.$profile['tax_id_label']).'</small></a><a href="#fiscal-connector-card" class="'.(($connectionSummary['status'] ?? '')!=='not_configured'?'done':'todo').'"><b>Step 2</b><strong>Provider setup</strong><small>'.(($connectionSummary['status'] ?? '')!=='not_configured'?'Saved':'Not started').'</small></a><a href="#fiscal-validation" class="'.(in_array(($connectionSummary['status'] ?? ''),['manual','validated_locally'],true)?'done':'todo').'"><b>Step 3</b><strong>Validation</strong><small>'.(in_array(($connectionSummary['status'] ?? ''),['manual','validated_locally'],true)?'Checked':'Pending').'</small></a></div></section>';
    echo '</div>';

    echo '<div class="fiscal-builder-grid">';
    echo '<section class="card fiscal-step-card fiscal-identity-card" id="fiscal-identity"><div class="card-head"><div><span class="card-kicker">STEP 1</span><h2>Clinic fiscal identity</h2><p>These values come from Clinic Settings.</p></div><a class="btn small" href="'.e(url('clinic_settings')).'#country-fiscal-center">Edit</a></div><div class="fiscal-identity-grid">';
    echo '<article><small>Country</small><strong>'.e((string)$profile['country_name']).'</strong></article>';
    echo '<article><small>Tax identifier type</small><strong data-i18n-skip>'.e((string)$profile['tax_id_label']).'</strong></article>';
    echo '<article><small>Tax number</small><strong>'.($taxReady?e((string)$clinic['tax_number']):'Missing').'</strong></article>';
    echo '<article><small>Invoice prefix</small><strong>'.e((string)($clinic['invoice_prefix'] ?? 'INV')).'</strong></article>';
    echo '</div>'; if(!$taxReady) echo '<div class="alert warning"><strong>Before connecting a provider:</strong> add the clinic '.e((string)$profile['tax_id_label']).' in Clinic Settings so the provider profile matches the clinic legal identity.</div>'; echo '</section>';

    echo '<section class="card fiscal-step-card fiscal-connector-card" id="fiscal-connector-card" data-provider-options="'.e((string)$providerJson).'"><div class="card-head"><div><span class="card-kicker">STEP 2</span><h2>Clinic-owned provider connection</h2><p>Choose how this clinic will connect to its own fiscal provider.</p></div><span class="status-pill status-'.e((string)($connectionSummary['status'] ?? 'not_configured')).'">'.e($statusLabel).'</span></div>';
    echo '<form method="post" class="fiscal-connector-form"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="save_fiscal_connection">';
    echo '<div class="form-grid fiscal-connector-grid">';
    echo '<label><span>Provider option</span><select name="provider_code" id="fiscal-provider-code">';
    foreach($providerOptions as $opt){ echo '<option value="'.e((string)$opt['code']).'" '.(((string)$opt['code']===$providerCode)?'selected':'').'>'.e((string)$opt['name']).'</option>'; }
    echo '</select><small id="fiscal-provider-hint">'.e((string)($provider['hint'] ?? '')).'</small></label>';
    echo '<label><span>Environment</span><select name="environment_mode"><option value="sandbox" '.($environment==='sandbox'?'selected':'').'>Sandbox / test</option><option value="production" '.($environment==='production'?'selected':'').'>Production</option></select><small>Use sandbox until the clinic confirms its live credentials.</small></label>';
    foreach(['provider_company','account_label','api_key','api_secret','username','password','software_id','sender_id','endpoint_url'] as $fname){
        $type=in_array($fname,['api_key','api_secret','password'],true)?'password':'text';
        $value=(string)($credentials[$fname] ?? '');
        $placeholder='';
        if(in_array($fname,['api_key','api_secret','password'],true) && $value!=='') $placeholder='Saved. Leave blank to keep current value';
        elseif($fname==='software_id' && $value==='') $value=$softwareId;
        $displayValue=in_array($fname,['api_key','api_secret','password'],true)?'':$value;
        echo '<label class="fiscal-provider-field" data-field-wrap="'.e($fname).'"><span data-field-label="'.e($fname).'">'.e($fieldLabels[$fname]).'</span><input type="'.$type.'" name="'.e($fname).'" value="'.e($displayValue).'" '.(in_array($fname,['api_key','api_secret','password'],true)&&$value!==''?'data-saved-secret="1" ':'').($placeholder!==''?'placeholder="'.e($placeholder).'"':'').'><small data-field-help="'.e($fname).'">'.e($fieldHelp[$fname]).'</small></label>';
    }
    echo '</div><div class="fiscal-connector-actions"><button class="btn primary" type="submit">Save clinic provider setup</button><span>Credentials are stored per clinic. Hidden secret fields can be left blank to keep their saved value.</span></div></form></section>';

    echo '<section class="card fiscal-step-card fiscal-test-card" id="fiscal-validation"><div class="card-head"><div><span class="card-kicker">STEP 3</span><h2>Validate the setup</h2><p>Local validation confirms the clinic profile is complete. It does not send invoices to the tax authority.</p></div></div>';
    echo '<div class="fiscal-test-grid"><article><small>Current result</small><strong>'.e($statusLabel).'</strong><p>'.e((string)($connectionSummary['message'] ?? 'Save the provider profile to begin.')).'</p></article><article><small>Configured fields</small><strong>'.(int)($connectionSummary['configured_fields'] ?? 0).' / '.(int)($connectionSummary['expected_fields'] ?? 0).'</strong><p>Required fields depend on the selected provider option.</p></article><article><small>Last validated</small><strong>'.e(!empty($connectionSummary['tested_at'])?format_date_local((string)$connectionSummary['tested_at'],true):'Not yet').'</strong><p>'.e(($connectionSummary['environment'] ?? 'sandbox')==='production'?'Production profile':'Sandbox / test profile').'</p></article></div>';
    if(is_owner()) echo '<form method="post" class="fiscal-test-form"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="test_fiscal_connection"><button class="btn primary" type="submit">Test setup</button><small>This performs a local readiness validation only.</small></form>';
    echo '<div class="alert warning fiscal-compliance-notice"><strong>Compliance boundary:</strong> Clinivexa can prepare and validate a local country fiscal profile, but it still does not sign, certify, clear, transmit or report invoices to <span data-i18n-skip>'.e((string)$profile['authority']).'</span> or to a clinic provider. Real country connectors can be added later on top of this clinic-owned setup.</div></section>';
    echo '</div>';

    if($country==='MX')echo '<details class="card fiscal-provider-help"><summary><span class="fiscal-help-icon" aria-hidden="true">?</span><span>Where does the clinic get these credentials?</span></summary><div class="fiscal-help-body"><p>The clinic keeps its RFC and tax certificates with SAT, then contracts its own PAC or invoicing provider. The PAC gives the clinic the API/account credentials required for its integration. Clinivexa should only ask for fields that the selected provider actually supplies.</p></div></details>';
    echo '<section class="card fiscal-history-card"><div class="card-head"><div><h2>Recent fiscal snapshots</h2><p>Immutable local readiness records created for the current country profile.</p></div><a class="btn small" href="'.e(url('sales')).'">Open invoices</a></div>';
    if(!$records){echo '<div class="empty fiscal-empty"><strong>No fiscal snapshots yet</strong><p>'.($mode==='prepare'?'Open an invoice and choose Prepare country fiscal snapshot.':'Enable Preparation mode in Clinic Settings first.').'</p></div>';}
    else{echo '<div class="table-wrap"><table><thead><tr><th>Invoice</th><th>Patient</th><th>Prepared</th><th>Local hash</th><th>Status</th><th></th></tr></thead><tbody>';foreach($records as $r){echo '<tr><td><strong>'.e((string)$r['invoice_number']).'</strong><small>'.e((string)$profile['code']).'</small></td><td>'.e((string)$r['patient_name']).'</td><td>'.e(format_date_local((string)$r['created_at'],true)).'</td><td><code>'.e(substr((string)$r['record_hash'],0,14)).'…</code></td><td><span class="badge badge-pending">'.e(ucfirst((string)$r['status'])).'</span></td><td><a class="btn small" href="'.e(url('sale_view',['id'=>$r['sale_id']])).'">Open</a></td></tr>'; } echo '</tbody></table></div>'; }
    echo '</section>';

    echo '<script>(function(){var card=document.getElementById("fiscal-connector-card");if(!card)return;var providerSelect=document.getElementById("fiscal-provider-code");var hint=document.getElementById("fiscal-provider-hint");var options=[];try{options=JSON.parse(card.dataset.providerOptions||"[]")}catch(e){}var labels='.json_encode($fieldLabels,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).';function byCode(code){for(var i=0;i<options.length;i++){if(options[i].code===code)return options[i];}return options[0]||null;}function refresh(){var selected=byCode(providerSelect.value);if(!selected)return;if(hint)hint.textContent=selected.hint||"";var required=(selected.fields||[]).slice();document.querySelectorAll(".fiscal-provider-field").forEach(function(wrap){var field=wrap.getAttribute("data-field-wrap")||"";var input=wrap.querySelector("input");var show=required.indexOf(field)!==-1||field==="sender_id"||field==="endpoint_url"||field==="software_id";wrap.style.display=show?"":"none";if(input){if(required.indexOf(field)!==-1&&!(input.dataset.savedSecret==="1"&&input.value==="")){input.setAttribute("required","required");}else{input.removeAttribute("required");}if(labels[field]){var label=wrap.querySelector("[data-field-label]");if(label)label.textContent=labels[field];}}});}providerSelect.addEventListener("change",refresh);refresh();})();</script>';
    echo '</div>';
}

function page_clinic_settings(PDO $pdo): void {
    $c=current_clinic(); if(!$c){echo '<div class="card">Clinic not found.</div>';return;}
    echo '<div class="page-title"><div><span class="eyebrow">SETTINGS</span><h1>Clinic Settings</h1><p>Configure identity, country, currency, tax, local date/time formats and privacy information.</p></div></div>';
    echo '<form class="settings-sections" method="post"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="save_clinic_settings">';
    echo '<section class="card form-card"><div class="card-head"><div><h2>Clinic identity</h2><p>Contact and invoice identity used across the platform.</p></div></div><div class="form-grid">';
    field('Clinic name','name',$c['name'],'text',true);field('Email','email',$c['email']??'','email');field('Phone','phone',$c['phone']??'');field('WhatsApp','whatsapp',$c['whatsapp']??'');field('Website','website',$c['website']??'','url');textarea_field('Address','address',$c['address']??'','wide');textarea_field('Clinic description','description',$c['description']??'','wide');textarea_field('Online booking welcome message','booking_message',$c['booking_message']??'','wide');echo '<label><span>Invoice prefix</span><input type="text" data-country-invoice-prefix value="'.e(invoice_prefix_for_country((string)($c['country_code']??'OTHER'))).'" readonly><small>Set automatically from the clinic country.</small></label>';
    echo '</div></section>';
    echo '<section class="card form-card"><div class="card-head"><div><h2>Country & localization</h2><p>These settings control currency, dates, times and the default clinic language.</p></div></div><div class="form-grid">';
    select_field('Country','country_code',$c['country_code']??'CA',country_options());select_field('Clinic operating currency','currency',$c['currency']??country_defaults(valid_country_code((string)($c['country_code']??'OTHER')))['currency'],currency_options());select_field('Default language','locale',$c['locale']??'en',locale_options());select_field('Timezone','timezone',$c['timezone']??'UTC',timezone_options());
    select_field('Date format','date_format',$c['date_format']??'Y-m-d',['Y-m-d'=>'YYYY-MM-DD','d/m/Y'=>'DD/MM/YYYY','m/d/Y'=>'MM/DD/YYYY','d.m.Y'=>'DD.MM.YYYY','d-m-Y'=>'DD-MM-YYYY']);select_field('Time format','time_format',$c['time_format']??'24',['24'=>'24-hour','12'=>'12-hour AM/PM']);
    echo '<label class="wide switch-row"><span><strong>Apply this currency to all clinic locations</strong><small>Keep this enabled if every location uses the same operating currency.</small></span><input type="checkbox" name="sync_location_currency" checked></label>';echo '</div><div class="alert"><strong>Currency policy:</strong> Clinivexa subscription pricing is always USD. This clinic operating currency is separate and can be changed for future patient invoices and reports. Existing invoices keep their original currency.</div></section>';
    echo '<section class="card form-card"><div class="card-head"><div><h2>Tax & compliance profile</h2><p>Use the tax terminology and registration details required in the clinic’s country.</p></div></div><div class="form-grid">';
    field('Tax label','tax_label',$c['tax_label']??'Tax');field('Tax / VAT registration number','tax_number',$c['tax_number']??'');field('Default tax rate %','default_tax_rate',(string)($c['default_tax_rate']??0),'number',false,'0.001');field('Privacy contact email','privacy_contact_email',$c['privacy_contact_email']??'','email');field('Privacy policy URL','privacy_policy_url',$c['privacy_policy_url']??'','url');field('Terms URL','terms_url',$c['terms_url']??'','url');field('Data retention days (0 = policy managed)','data_retention_days',(string)($c['data_retention_days']??0),'number');
    echo '</div><div class="alert"><strong>Europe / GDPR:</strong> These fields help configure the platform, but the clinic remains responsible for its legal notices, retention policy, processor agreements and lawful basis for processing health data.</div></section>';
    $fiscalCountry=valid_country_code((string)($c['country_code']??'OTHER'));$fiscalProfile=fiscal_profile_for_country($fiscalCountry);$fiscalMode=clinic_fiscal_mode($c);$fiscalSoftware=trim((string)($c['fiscal_software_id']??''));if($fiscalSoftware==='')$fiscalSoftware=trim((string)($c['verifactu_software_id']??''));if($fiscalSoftware==='')$fiscalSoftware='CLINIVEXA-'.str_pad((string)clinic_id(),6,'0',STR_PAD_LEFT);$fiscalProvider=(string)($c['fiscal_provider']??'');
    $allFiscalProfiles=[];foreach(country_options() as $code=>$countryName){$fp=fiscal_profile_for_country($code);$allFiscalProfiles[$code]=['country'=>$countryName,'system'=>$fp['system'],'authority'=>$fp['authority'],'category'=>$fp['category'],'transport'=>$fp['transport'],'tax_id_label'=>$fp['tax_id_label'],'invoice_prefix'=>invoice_prefix_for_country($code),'tax_label'=>(string)(country_defaults($code)['tax_label']??'Tax')];}$fiscalProfilesJson=json_encode($allFiscalProfiles,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    echo '<section class="card form-card fiscal-hub-card" id="country-fiscal-center" data-fiscal-profiles="'.e((string)$fiscalProfilesJson).'"><div class="fiscal-hub-hero"><div class="fiscal-country-code" data-fiscal-country-code>'.e($fiscalCountry).'</div><div class="fiscal-hub-title"><span class="card-kicker">COUNTRY FISCAL CENTER</span><h2 data-fiscal-system>'.e((string)$fiscalProfile['system']).'</h2><p><span data-fiscal-country>'.e((string)$fiscalProfile['country_name']).'</span> · <span data-fiscal-authority>'.e((string)$fiscalProfile['authority']).'</span></p></div><span class="fiscal-system-badge" data-fiscal-category>'.e((string)$fiscalProfile['category']).'</span></div>';
    echo '<div class="fiscal-system-grid"><span><small>Country</small><strong data-fiscal-country-grid>'.e((string)$fiscalProfile['country_name']).'</strong></span><span><small>Tax authority</small><strong data-fiscal-authority-grid>'.e((string)$fiscalProfile['authority']).'</strong></span><span><small>Digital framework</small><strong data-fiscal-system-grid>'.e((string)$fiscalProfile['system']).'</strong></span><span><small>Format / network</small><strong data-fiscal-transport>'.e((string)$fiscalProfile['transport']).'</strong></span></div>';
    echo '<div class="form-grid fiscal-hub-form"><label><span>Clinivexa fiscal invoicing</span><input type="text" value="'.e($fiscalMode==='prepare'?'Enabled':'Off').'" readonly><input type="hidden" name="fiscal_mode" value="'.e($fiscalMode).'"><small>Turn this on or off from Fiscal Invoicing.</small></label>';
    echo '<label><span>Expected tax identifier</span><input type="text" data-fiscal-tax-id-label value="'.e((string)$fiscalProfile['tax_id_label']).'" readonly><small>Enter the actual number above in Tax & compliance profile.</small></label>';
    echo '<label><span>Clinivexa installation identifier</span><input type="text" value="'.e($fiscalSoftware).'" readonly><input type="hidden" name="fiscal_software_id" value="'.e($fiscalSoftware).'"><small>Used only inside local readiness records. It is not a tax-authority registration, certificate or approval.</small></label>';
    echo '<div class="wide fiscal-settings-note"><strong>Clinic-owned provider connection</strong><p>Provider credentials, PAC / access point selection and testing are now managed in the Fiscal Invoicing center so each clinic can connect its own profile securely.</p><a class="btn small" href="'.e(url('fiscal_invoicing')).'">Open Fiscal Invoicing</a><input type="hidden" name="fiscal_provider" value="'.e($fiscalProvider).'" /></div></div>';
    $taxReady=trim((string)($c['tax_number']??''))!=='';$prefixReady=trim((string)($c['invoice_prefix']??''))!=='';
    echo '<div class="fiscal-readiness-checklist"><div class="is-ready"><span>✓</span><div><small>Country profile</small><strong>Matched</strong></div></div><div class="'.($taxReady?'is-ready':'needs-attention').'"><span>'.($taxReady?'✓':'!').'</span><div><small>Tax registration</small><strong>'.($taxReady?'Added':'Missing').'</strong></div></div><div class="'.($prefixReady?'is-ready':'needs-attention').'"><span>'.($prefixReady?'✓':'!').'</span><div><small>Invoice numbering</small><strong>'.($prefixReady?'Ready':'Missing').'</strong></div></div><div class="'.($fiscalMode==='prepare'?'is-ready':'is-off').'"><span>'.($fiscalMode==='prepare'?'✓':'○').'</span><div><small>Local snapshot mode</small><strong>'.($fiscalMode==='prepare'?'On':'Off').'</strong></div></div></div>';
    echo '<div class="alert warning fiscal-compliance-notice"><strong>Preparation mode is a readiness layer, not government submission.</strong> Clinivexa can build and hash a country-specific local invoice snapshot, but it does not yet sign, certify, clear, transmit or report invoices to the tax authority or a fiscal provider.</div><div class="fiscal-hub-footer"><a class="btn" href="'.e(url('fiscal_invoicing')).'">Open Fiscal Invoicing center</a><span>Changing Country above updates this profile instantly; save settings to apply it to the clinic.</span></div></section>';
    // Keep legacy Spain fields synchronized without exposing a second configuration UI.
    echo '<input type="hidden" name="verifactu_mode" value="'.e($fiscalCountry==='ES'?$fiscalMode:'off').'"><input type="hidden" name="verifactu_software_id" value="'.e($fiscalSoftware).'">';
    echo '<script>(function(){var hub=document.getElementById("country-fiscal-center"),country=document.querySelector("select[name=country_code]");if(!hub||!country)return;var profiles={};try{profiles=JSON.parse(hub.dataset.fiscalProfiles||"{}")}catch(e){}function put(sel,v){var el=hub.querySelector(sel);if(el)el.textContent=v||"—"}function refresh(){var code=country.value||"OTHER",p=profiles[code]||profiles.OTHER;if(!p)return;put("[data-fiscal-country-code]",code);put("[data-fiscal-system]",p.system);put("[data-fiscal-country]",p.country);put("[data-fiscal-authority]",p.authority);put("[data-fiscal-category]",p.category);put("[data-fiscal-country-grid]",p.country);put("[data-fiscal-authority-grid]",p.authority);put("[data-fiscal-system-grid]",p.system);put("[data-fiscal-transport]",p.transport);var tax=hub.querySelector("[data-fiscal-tax-id-label]");if(tax)tax.value=p.tax_id_label||"Tax registration number";var pre=document.querySelector("[data-country-invoice-prefix]");if(pre)pre.value=p.invoice_prefix||"INV";}country.addEventListener("change",function(){refresh();var p=profiles[country.value]||profiles.OTHER;var label=document.querySelector("input[name=tax_label]");if(label&&p&&p.tax_label)label.value=p.tax_label});refresh();})();</script>';
    echo '<section class="card form-card payment-policy-section"><div class="card-head"><div><h2>Patient payments</h2><p>Clinivexa records payments but does not process patient cards.</p></div></div><div class="payment-policy-mini"><div class="settings-payment-item"><span class="settings-payment-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><circle cx="12" cy="12" r="3"/><path d="M5.5 9h.01M18.5 15h.01"/></svg></span><span class="settings-payment-copy"><strong>Cash</strong><small>Recorded directly in Clinivexa.</small></span></div><div class="settings-payment-item"><span class="settings-payment-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/></svg></span><span class="settings-payment-copy"><strong>Card / external terminal</strong><small>Processed by the clinic outside Clinivexa, then recorded here.</small></span></div></div></section>';
    echo '<div class="form-actions sticky-actions"><button class="btn primary">Save international settings</button></div></form>';
}
function page_subscription(PDO $pdo): void {
 $c=current_clinic();$used=storage_used_bytes(clinic_id());$limit=(int)($c['storage_mb']??0)*1024*1024;$users=active_user_count(clinic_id());$platformCur='USD';$stripeReady=platform_stripe_configured();$latest=latest_saas_payment_request($pdo,clinic_id());
 $monthly=(float)($c['monthly_price']??0);$annual=(float)($c['annual_price']??0);$cycle=(string)($c['billing_cycle']??'monthly');$subscriptionStatus=(string)($c['subscription_status']??'');$activeStripe=!empty($c['stripe_subscription_id'])&&in_array($subscriptionStatus,['active','trial','past_due'],true);$billingNeedsAttention=$activeStripe&&$subscriptionStatus==='past_due';$cancelAtPeriodEnd=$activeStripe&&!empty($c['cancel_at_period_end']);$renewal=$c['current_period_end']??null;$annualSaving=max(0,($monthly*12)-$annual);
 echo '<div class="page-title"><div><span class="eyebrow">CLINICFLOW BILLING</span><h1>Subscription</h1><p>Pay Clinivexa securely with card or Apple Pay. Stripe handles automatic monthly or annual renewals.</p></div></div>';
 echo '<div class="stats-grid"><div class="stat"><span>Plan</span><strong>'.e($c['plan_name']??'No plan').'</strong></div><div class="stat"><span>Status</span><strong>'.e(ucwords(str_replace('_',' ',$c['subscription_status']??''))).'</strong></div><div class="stat"><span>Users</span><strong>'.$users.' / '.(int)$c['max_users'].'</strong></div><div class="stat"><span>Storage</span><strong>'.number_format($used/1048576,1).' / '.number_format($limit/1048576,0).' MB</strong></div></div>';
 if($activeStripe){
   $price=$cycle==='annual'?$annual:$monthly;
   $billingEyebrow=$billingNeedsAttention?'PAYMENT NEEDS ATTENTION':($cancelAtPeriodEnd?'CANCELLATION SCHEDULED':'AUTOMATIC BILLING ACTIVE');
   $billingMessage=$billingNeedsAttention?'Stripe could not collect the latest subscription payment. Update the saved payment method in Stripe to avoid interruption.':($cancelAtPeriodEnd?'Your subscription remains active until the current billing period ends. Stripe will not renew it after that date.':'Stripe will automatically charge the clinic\'s saved payment method every '.($cycle==='annual'?'year':'month').' until the subscription is cancelled.');
   $renewalLabel=$cancelAtPeriodEnd?'Access through':'Next renewal';
   echo '<section class="card auto-billing-active'.($billingNeedsAttention?' billing-attention':'').($cancelAtPeriodEnd?' billing-cancellation-scheduled':''). '"><div class="auto-billing-icon">'.($billingNeedsAttention?'!':($cancelAtPeriodEnd?'↗':'✓')).'</div><div class="auto-billing-main"><span class="eyebrow">'.e($billingEyebrow).'</span><h2>'.e(ucfirst($cycle)).' automatic subscription</h2><p>'.e($billingMessage).'</p><div class="auto-billing-meta"><span><small>Recurring amount</small><strong>'.money($price,$platformCur).'</strong></span><span><small>'.e($renewalLabel).'</small><strong>'.e($renewal?format_date_local($renewal):'Synced by Stripe').'</strong></span><span><small>Payment processor</small><strong>Stripe</strong></span></div></div>';
   echo '<form method="post"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="open_saas_billing_portal"><button class="btn primary">Manage billing</button><small class="payment-disclaimer">Update card details, view invoices or manage cancellation in Stripe.</small></form></section>';
 }else{
   echo '<section class="card recurring-choice-card"><div class="card-head"><div><span class="eyebrow">START SUBSCRIPTION</span><h2>Choose how often to pay</h2><p>Your first successful payment starts an automatic recurring Stripe subscription.</p></div><div class="wallet-badges"><span>💳 Card</span><span data-i18n-skip>Apple Pay</span></div></div>';
   if($stripeReady){echo '<div class="billing-cycle-options">';
     if($monthly>0)echo '<form method="post" class="billing-cycle-option"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="create_saas_checkout"><input type="hidden" name="billing_cycle" value="monthly"><span class="cycle-label">MONTHLY</span><strong>'.money($monthly,$platformCur).'</strong><small>per month</small><p>Automatically charged every month.</p><button class="btn primary full">Subscribe monthly</button></form>';
     if($annual>0)echo '<form method="post" class="billing-cycle-option featured"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="create_saas_checkout"><input type="hidden" name="billing_cycle" value="annual"><span class="cycle-label">ANNUAL</span><strong>'.money($annual,$platformCur).'</strong><small>per year</small>'.($annualSaving>0?'<span class="save-badge">Save '.money($annualSaving,$platformCur).'/year</span>':'').'<p>Automatically charged once every year.</p><button class="btn primary full">Subscribe annually</button></form>';
     echo '</div><div class="stripe-checkout-note"><strong>Secure Stripe Checkout</strong><span>Card and eligible wallets such as Apple Pay are shown by Stripe. Clinivexa never sees or stores card numbers.</span></div>';
   }else {$billing=platform_setting('billing_email','billing@clinivexa.com');echo '<div class="alert warn">Online subscription billing is not configured yet. Contact <a href="mailto:'.e($billing).'">'.e($billing).'</a>.</div>';}
   echo '</section>';
 }
 if($latest && ($latest['status']??'')==='pending' && !empty($latest['payment_url']) && (empty($latest['expires_at']) || (strtotime((string)$latest['expires_at'])!==false && strtotime((string)$latest['expires_at'])>time())) && !$activeStripe)echo '<div class="card clinical-section"><h2>Pending Stripe Checkout</h2><p>You already have a secure subscription checkout session available.</p><a class="btn primary" href="'.e($latest['payment_url']).'">Continue payment</a></div>';
 echo '<aside class="card subscription-separation-card"><span class="eyebrow">PAYMENT SEPARATION</span><h2>Clinivexa subscription only</h2><div class="separation-flow"><div><span>1</span><strong>Clinic → Clinivexa</strong><small>Card or Apple Pay through your Clinivexa Stripe subscription.</small></div><div><span>2</span><strong>Patient → Clinic</strong><small>Patient payments remain outside this Stripe subscription and belong directly to the clinic.</small></div></div></aside>';
}
function page_saas_dashboard(PDO $pdo): void {
 $clinics=(int)$pdo->query('SELECT COUNT(*) FROM clinics')->fetchColumn();$active=(int)$pdo->query("SELECT COUNT(*) FROM clinics WHERE subscription_status='active'")->fetchColumn();$trial=(int)$pdo->query("SELECT COUNT(*) FROM clinics WHERE subscription_status='trial'")->fetchColumn();$attention=(int)$pdo->query("SELECT COUNT(*) FROM clinics WHERE subscription_status IN ('past_due','cancelled','pending_setup','incomplete')")->fetchColumn();
 $mrr=(float)$pdo->query("SELECT COALESCE(SUM(CASE WHEN c.billing_cycle='annual' THEN p.annual_price/12 ELSE p.monthly_price END),0) FROM clinics c JOIN plans p ON p.id=c.plan_id WHERE c.subscription_status='active'")->fetchColumn();$arr=$mrr*12;
 $recent=$pdo->query("SELECT c.id,c.name,c.email,c.subscription_status,c.billing_cycle,c.created_at,p.name plan_name FROM clinics c LEFT JOIN plans p ON p.id=c.plan_id ORDER BY c.id DESC LIMIT 6")->fetchAll();
 $plans=$pdo->query("SELECT p.name,COUNT(c.id) clinics FROM plans p LEFT JOIN clinics c ON c.plan_id=p.id GROUP BY p.id,p.name ORDER BY clinics DESC,p.name")->fetchAll();
 echo '<div class="page-title saas-heading"><div><span class="eyebrow">PLATFORM COMMAND CENTER</span><h1>Clinivexa SaaS</h1><p>Subscriptions, customer health and growth at a glance.</p></div><a class="btn primary" href="'.url('saas_clinic').'">+ Add clinic</a></div>';
 $cards=[['Total clinics',$clinics,'building','All customer workspaces'],['Active subscriptions',$active,'check','Currently paying'],['Free trials',$trial,'schedule','In trial period'],['Needs attention',$attention,'alert','Billing or setup follow-up'],['MRR','USD '.number_format($mrr,2),'money','Estimated monthly recurring'],['ARR','USD '.number_format($arr,2),'trend','Annualized recurring revenue']];
 echo '<div class="dashboard-kpi-grid saas-kpis">';foreach($cards as $c)echo '<article class="dashboard-kpi"><span class="kpi-icon">'.icon_svg($c[2]).'</span><div><small>'.e($c[0]).'</small><strong>'.$c[1].'</strong><em>'.e($c[3]).'</em></div></article>';echo '</div>';
 echo '<div class="dashboard-main-grid"><section class="card"><div class="card-head"><div><span class="card-kicker">LATEST CUSTOMERS</span><h2>Recent clinics</h2><p>Newest workspaces and subscription state.</p></div><a class="text-link" href="'.url('saas_clinics').'">View all '.icon_svg('arrow','inline-icon').'</a></div><div class="table-wrap"><table><thead><tr><th>Clinic</th><th>Plan</th><th>Billing</th><th>Status</th><th></th></tr></thead><tbody>';if(!$recent)echo '<tr><td colspan="5" class="empty">No clinics yet.</td></tr>';foreach($recent as $r)echo '<tr><td><strong>'.e($r['name']).'</strong><small>'.e($r['email']).'</small></td><td>'.e($r['plan_name']?:'—').'</td><td>'.e(ucfirst($r['billing_cycle']?:'monthly')).'</td><td>'.status_badge((string)$r['subscription_status']).'</td><td><a class="btn small" href="'.url('saas_clinic',['id'=>$r['id']]).'">Manage</a></td></tr>';echo '</tbody></table></div></section><aside class="dashboard-side"><section class="card"><div class="card-head"><div><span class="card-kicker">PLAN MIX</span><h2>Clinics by plan</h2><p>Current customer distribution.</p></div></div><div class="plan-mix">';foreach($plans as $p)echo '<div><span><strong>'.e($p['name']).'</strong><small>'.(int)$p['clinics'].' clinic'.((int)$p['clinics']===1?'':'s').'</small></span><b>'.($clinics?round((int)$p['clinics']/$clinics*100):0).'%</b></div>';echo '</div></section><section class="card platform-summary"><div class="card-head"><div><span class="card-kicker">BILLING STANDARD</span><h2>Clinivexa subscriptions</h2></div></div><div class="platform-currency-premium"><span>USD</span><div><strong>Platform billing currency</strong><small>Public plans and Stripe base prices remain standardized in US dollars.</small></div></div><a class="btn full" href="'.url('saas_subscriptions').'">Manage subscriptions</a></section></aside></div>';
}
function page_saas_clinics(PDO $pdo): void {
 $rows=$pdo->query('SELECT c.*,p.name plan_name,p.monthly_price,(SELECT COUNT(*) FROM users u WHERE u.clinic_id=c.id AND u.active=1) users_count FROM clinics c LEFT JOIN plans p ON p.id=c.plan_id ORDER BY c.id DESC')->fetchAll();$platformCurrency=platform_currency();
 echo '<div class="page-title"><div><span class="eyebrow">CUSTOMERS</span><h1>Clinics</h1><p>Manage clinic customers, plans, billing and access from one clean workspace.</p></div><a class="btn primary" href="'.url('saas_clinic').'">+ Add clinic</a></div>';
 echo '<div class="card"><div class="table-wrap"><table><thead><tr><th>Clinic</th><th>Plan</th><th>Clinic currency</th><th>Clinivexa billing</th><th>Users</th><th>Subscription</th><th>Period end</th><th></th></tr></thead><tbody>';
 foreach($rows as $r){$auto=!empty($r['stripe_subscription_id']);echo '<tr><td><strong>'.e($r['name']).'</strong><small>'.e($r['email']).'</small></td><td>'.e($r['plan_name']).' · '.money((float)$r['monthly_price'],'USD').'</td><td><span class="badge">'.e(valid_currency((string)($r['currency']??'USD'))).'</span></td><td><span class="badge badge-'.($auto?'completed':'pending').'">'.($auto?'Stripe active':'Manual / not started').'</span></td><td>'.(int)$r['users_count'].'</td><td>'.status_badge((string)$r['subscription_status']).'</td><td>'.e(format_date_local($r['current_period_end']??$r['trial_ends_at']??null)).'</td><td><a class="btn small" href="'.url('saas_clinic',['id'=>$r['id']]).'">Manage</a></td></tr>';}
 echo '</tbody></table></div></div>';
}
function page_saas_clinic(PDO $pdo): void {
    $id=(int)($_GET['id']??0);$defaultCountry=valid_country_code(platform_setting('default_country','CA'));$defaults=country_defaults($defaultCountry);$defaultCurrency=valid_currency((string)$defaults['currency']);$defaultTimezone=valid_timezone(platform_setting('default_timezone',$defaults['timezone']));$defaultLanguage=valid_locale(platform_setting('default_language',$defaults['locale']));
    $c=['name'=>'','slug'=>'','email'=>'','phone'=>'','address'=>'','plan_id'=>1,'status'=>'active','subscription_status'=>'pending_setup','trial_ends_at'=>null,'current_period_end'=>null,'country_code'=>$defaultCountry,'currency'=>$defaultCurrency,'locale'=>$defaultLanguage,'timezone'=>$defaultTimezone,'date_format'=>$defaults['date_format'],'time_format'=>$defaults['time_format'],'tax_label'=>$defaults['tax_label'],'tax_number'=>'','default_tax_rate'=>0,'invoice_prefix'=>platform_setting('invoice_prefix','INV'),'billing_cycle'=>'monthly','stripe_customer_id'=>null,'stripe_subscription_id'=>null];
    if($id){$q=$pdo->prepare('SELECT * FROM clinics WHERE id=?');$q->execute([$id]);$c=$q->fetch()?:$c;}
    $plans=$pdo->query('SELECT id,name,monthly_price,annual_price FROM plans WHERE active=1 ORDER BY monthly_price')->fetchAll();$owners=[];if($id){$oq=$pdo->prepare("SELECT id,name,username,email,active,last_login_at,created_at FROM users WHERE clinic_id=? AND role='owner' ORDER BY created_at");$oq->execute([$id]);$owners=$oq->fetchAll();}
    $latest=$id?latest_saas_payment_request($pdo,$id):[];$stripeReady=platform_stripe_configured();$subStatus=(string)($c['subscription_status']??'pending_setup');
    echo '<div class="page-title"><div><span class="eyebrow">GLOBAL TENANT</span><h1>'.($id?'Manage clinic':'Create clinic').'</h1><p>'.($id?'Clinic profile, owner access and Stripe-managed subscription.':'Create the clinic, its first owner and the 30-day Stripe trial in one step.').'</p></div><a class="btn" href="'.url('saas_clinics').'">Back</a></div>';
    if(!$stripeReady&&!$id)echo '<div class="alert error"><strong>Stripe setup required.</strong> Configure your Clinivexa platform Stripe keys before creating clinics. New clinics now start their free trial through Stripe Checkout.</div>';
    echo '<form class="settings-sections" method="post" autocomplete="off"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="save_clinic"><input type="hidden" name="id" value="'.$id.'">';
    echo '<section class="card form-card"><div class="card-head"><div><h2>Clinic</h2><p>Customer identity and contact information.</p></div></div><div class="form-grid">';field('Clinic name','name',$c['name'],'text',true);field('Slug','slug',$c['slug']??'','text',true);field('Clinic email','email',$c['email']??'','email');field('Phone','phone',$c['phone']??'');textarea_field('Address','address',$c['address']??'','wide');if($id)select_field('Account access','status',$c['status'],['active'=>'Active','suspended'=>'Suspended','archived'=>'Archived']);echo '</div></section>';
    echo '<section class="card form-card subscription-onboarding-card"><div class="card-head"><div><h2>Clinivexa subscription</h2><p>Stripe controls the free trial, saved payment method, renewals and subscription dates automatically.</p></div><span class="badge badge-'.($subStatus==='active'||$subStatus==='trial'?'completed':'pending').'">'.e(ucwords(str_replace('_',' ',$subStatus))).'</span></div><div class="form-grid">';
    $stripeSubscriptionActive=$id && !empty($c['stripe_subscription_id']);
    if($stripeSubscriptionActive){$currentPlanName='Current plan';foreach($plans as $p)if((int)$p['id']===(int)$c['plan_id']){$currentPlanName=(string)$p['name'];break;}echo '<label>Plan<input type="text" value="'.e($currentPlanName).'" disabled><input type="hidden" name="plan_id" value="'.(int)$c['plan_id'].'"><small>Managed from the Subscription page while Stripe billing is active.</small></label><label>Automatic billing<input type="text" value="'.e(ucfirst((string)$c['billing_cycle']).' automatic renewal').'" disabled><input type="hidden" name="billing_cycle" value="'.e((string)$c['billing_cycle']).'"><small>Change the Stripe subscription instead of editing it here.</small></label>';}else{echo '<label>Plan<select name="plan_id" required>';foreach($plans as $p){$label=$p['name'].' · '.money((float)$p['monthly_price'],'USD').'/month · '.money((float)$p['annual_price'],'USD').'/year';echo '<option value="'.$p['id'].'" '.((int)$p['id']===(int)$c['plan_id']?'selected':'').'>'.e($label).'</option>';}echo '</select></label>';select_field('Automatic billing','billing_cycle',(string)($c['billing_cycle']??'monthly'),['monthly'=>'Monthly automatic renewal','annual'=>'Annual automatic renewal'],true);}
    echo '<div class="wide trial-summary"><div><span>30</span><strong>day free trial</strong><small>Stripe collects the payment method during setup. First charge happens after 30 days.</small></div><div><span>USD</span><strong>Clinivexa subscription</strong><small>Base subscription pricing is always USD. Stripe may present a local-currency equivalent where supported.</small></div><div><span>↻</span><strong>Automatic renewals</strong><small>Stripe renews monthly or annually until the clinic cancels.</small></div></div></div>';
    if($id){echo '<div class="stripe-state-line"><span><strong>Stripe subscription</strong><small>'.(!empty($c['stripe_subscription_id'])?'Connected and managed by Stripe':'Waiting for owner setup').'</small></span><span><strong>Trial ends</strong><small>'.e($c['trial_ends_at']?format_date_local($c['trial_ends_at']):'Set by Stripe after setup').'</small></span><span><strong>Next renewal</strong><small>'.e($c['current_period_end']?format_date_local($c['current_period_end']):'Set by Stripe').'</small></span></div>';}
    echo '</section>';
    if(!$id){echo '<section class="card form-card"><div class="card-head"><div><h2>First clinic owner</h2><p>Clinivexa emails this owner a secure Stripe setup link immediately after creation.</p></div><span class="badge badge-completed">Required</span></div><div class="form-grid"><label>Full name<input type="text" name="owner_name" required autocomplete="off"></label><label>Username<input type="text" name="owner_username" required autocomplete="off" autocapitalize="none" spellcheck="false"></label><label>Owner email<input type="email" name="owner_email" required autocomplete="off"></label><label>Temporary password<input type="password" name="owner_password" required minlength="8" autocomplete="new-password"></label></div><div class="alert"><strong>What happens next:</strong> Clinivexa creates the clinic and owner, Stripe creates a subscription Checkout with a 30-day free trial, and the owner receives the secure setup link by email. Their card/Apple Pay payment method is saved by Stripe, not Clinivexa.</div></section>';}
    echo '<section class="card form-card"><div class="card-head"><div><h2>International profile</h2><p>These settings control the clinic’s patient-facing operations. Clinivexa SaaS pricing remains in USD.</p></div></div><div class="form-grid">';select_field('Country','country_code',$c['country_code']??'CA',country_options());select_field('Clinic operating currency','currency',$c['currency']??$defaultCurrency,currency_options());select_field('Default language','locale',$c['locale']??'en',locale_options());select_field('Timezone','timezone',$c['timezone']??'UTC',timezone_options());select_field('Date format','date_format',$c['date_format']??'Y-m-d',['Y-m-d'=>'YYYY-MM-DD','d/m/Y'=>'DD/MM/YYYY','m/d/Y'=>'MM/DD/YYYY','d.m.Y'=>'DD.MM.YYYY','d-m-Y'=>'DD-MM-YYYY']);select_field('Time format','time_format',$c['time_format']??'24',['24'=>'24-hour','12'=>'12-hour AM/PM']);field('Tax label','tax_label',$c['tax_label']??'Tax');field('Tax / VAT number','tax_number',$c['tax_number']??'');field('Default tax rate %','default_tax_rate',(string)($c['default_tax_rate']??0),'number',false,'0.001');echo '<label><span>Invoice prefix</span><input type="text" data-auto-invoice-prefix value="'.e(invoice_prefix_for_country((string)($c['country_code']??'OTHER'))).'" readonly><small>Generated automatically from the clinic country.</small></label>';if($id)echo '<label class="wide switch-row"><span><strong>Apply this currency to all clinic locations</strong><small>Recommended when the clinic operates in one billing currency.</small></span><input type="checkbox" name="sync_location_currency" checked></label>';echo '</div><div class="alert"><strong>Currency rule:</strong> Clinivexa subscription plans are priced in USD. The clinic operating currency is separate and is used for patient invoices, checkout and clinic financial reports. Existing patient invoices always keep their original currency.</div></section>';
    echo '<div class="form-actions sticky-actions"><button class="btn primary" '.(!$stripeReady&&!$id?'disabled':'').'>'.($id?'Save clinic':'Create clinic & send Stripe setup').'</button></div></form>';
    if($id && empty($c['stripe_subscription_id'])){echo '<section class="card onboarding-delivery-card"><div class="card-head"><div><span class="eyebrow">OWNER ONBOARDING</span><h2>Stripe setup invitation</h2><p>The clinic owner must complete this setup before Clinivexa access is enabled.</p></div></div>';if($latest&&!empty($latest['payment_url']))echo '<div class="share-row"><input id="clinic-stripe-link" readonly value="'.e($latest['payment_url']).'"><button type="button" class="btn" data-copy-target="clinic-stripe-link">Copy Stripe link</button><a class="btn primary" target="_blank" href="'.e($latest['payment_url']).'">Open</a></div>';echo '<form method="post" class="form-actions"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="resend_clinic_onboarding"><input type="hidden" name="clinic_id" value="'.$id.'"><button class="btn primary">Resend onboarding email</button></form></section>';}
    if($id){echo '<section class="card form-card clinical-section"><div class="card-head"><div><h2>Clinic owners</h2><p>Owner accounts with full clinic administration access.</p></div><span class="badge">'.count($owners).' owner'.(count($owners)===1?'':'s').'</span></div>';if(!$owners)echo '<div class="empty">No owner account exists yet.</div>';else{echo '<div class="table-wrap"><table><thead><tr><th>Owner</th><th>Username</th><th>Status</th><th>Last login</th></tr></thead><tbody>';foreach($owners as $o){echo '<tr><td><strong>'.e($o['name']).'</strong><small>'.e($o['email']).'</small></td><td>'.e($o['username']).'</td><td><span class="badge badge-'.((int)$o['active']?'completed':'cancelled').'">'.((int)$o['active']?'Active':'Disabled').'</span></td><td>'.e($o['last_login_at']?:'Never').'</td></tr>';}echo '</tbody></table></div>';}echo '</section><form class="card form-card clinical-section" method="post" autocomplete="off"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="create_clinic_owner"><input type="hidden" name="clinic_id" value="'.$id.'"><div class="card-head"><div><h2>Add another owner</h2><p>Create an additional clinic owner only when needed.</p></div></div><div class="form-grid"><label>Full name<input type="text" name="name" required autocomplete="off"></label><label>Username<input type="text" name="username" required autocomplete="off" autocapitalize="none" spellcheck="false"></label><label>Email<input type="email" name="email" required autocomplete="off"></label><label>Temporary password<input type="password" name="password" minlength="8" required autocomplete="new-password"></label></div><div class="form-actions"><button class="btn primary">Add owner</button></div></form>';}
}

function page_saas_plans(PDO $pdo): void {
 $rows=$pdo->query('SELECT p.*,(SELECT COUNT(*) FROM clinics c WHERE c.plan_id=p.id) clinic_count FROM plans p ORDER BY p.active DESC,p.monthly_price')->fetchAll();
 echo '<div class="page-title"><div><h1>Subscription Plans</h1><p>Create, price and control the plans available to clinic customers.</p></div><a class="btn primary" href="'.url('saas_plan_form').'">+ Add plan</a></div>';
 echo '<div class="plan-grid">';
 foreach($rows as $r){$features=array_filter(array_map('trim',preg_split('/[\r\n]+/',(string)($r['features']??''))));echo '<article class="plan-card '.((int)$r['featured']?'featured':'').' '.(!(int)$r['active']?'inactive':'').'">'.((int)$r['featured']?'<span class="plan-ribbon">Popular</span>':'').'<div class="plan-head"><div><small>'.e(strtoupper($r['code'])).'</small><h2>'.e($r['name']).'</h2></div><span class="badge">'.((int)$r['active']?'Active':'Archived').'</span></div><p class="muted">'.e($r['description']??'').'</p><div class="plan-price"><strong>'.money((float)$r['monthly_price'],'USD').'</strong><span>/month</span></div><div class="plan-limits"><span><b>'.(int)$r['max_users'].'</b> users</span><span><b>'.number_format((int)$r['storage_mb']/1024,1).' GB</b> storage</span><span><b>'.(int)$r['max_locations'].'</b> locations</span><span><b>7</b> day Stripe trial</span></div>';
 if($features){echo '<ul class="feature-list">';foreach($features as $f)echo '<li>✓ '.e($f).'</li>';echo '</ul>';}
 echo '<div class="plan-actions"><a class="btn" href="'.url('saas_plan_form',['id'=>$r['id']]).'">Edit</a><form method="post" onsubmit="return confirm(\'Delete this plan? Assigned plans will be archived.\')"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="delete_plan"><input type="hidden" name="id" value="'.$r['id'].'"><button class="btn danger">Delete</button></form><span class="muted">'.(int)$r['clinic_count'].' clinics</span></div></article>';}
 echo '</div>';
}
function page_saas_plan_form(PDO $pdo): void {
 $id=(int)($_GET['id']??0);$p=['code'=>'','name'=>'','description'=>'','features'=>'Appointments\nPatients\nRole-based users','monthly_price'=>'59','annual_price'=>'590','max_users'=>5,'storage_mb'=>5120,'max_locations'=>1,'trial_days'=>30,'featured'=>0,'active'=>1];
 if($id){$q=$pdo->prepare('SELECT * FROM plans WHERE id=?');$q->execute([$id]);$p=$q->fetch()?:$p;}
 echo '<div class="page-title"><div><h1>'.($id?'Edit plan':'New subscription plan').'</h1><p>Set pricing, limits and customer-facing features. Every new clinic receives the same 30-day Stripe trial.</p></div><a class="btn" href="'.url('saas_plans').'">Back to plans</a></div><form method="post" class="card form-card"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="save_plan"><input type="hidden" name="id" value="'.$id.'"><div class="form-grid">';
 field('Plan name','name',(string)$p['name'],'text',true);field('Plan code','code',(string)$p['code'],'text',true);field('Monthly price (USD)','monthly_price',(string)$p['monthly_price'],'number',true,'0.01');field('Annual price (USD)','annual_price',(string)($p['annual_price']??0),'number',false,'0.01');field('Maximum active users','max_users',(string)$p['max_users'],'number',true);field('Storage allowance (MB)','storage_mb',(string)$p['storage_mb'],'number',true);field('Maximum locations','max_locations',(string)$p['max_locations'],'number',true);echo '<div class="wide alert"><strong>Free trial:</strong> 30 days, controlled automatically by Stripe for every new clinic.</div>';textarea_field('Description','description',(string)($p['description']??''));textarea_field('Features — one per line','features',(string)($p['features']??''));
 echo '<label class="check"><input type="checkbox" name="featured" '.((int)($p['featured']??0)?'checked':'').'> Feature this plan</label><label class="check"><input type="checkbox" name="active" '.((int)$p['active']?'checked':'').'> Plan is active</label></div><div class="form-actions"><button class="btn primary">Save plan</button></div></form>';
}
function page_saas_subscriptions(PDO $pdo): void {
 $rows=$pdo->query('SELECT c.*,p.name plan_name,p.monthly_price,p.annual_price FROM clinics c LEFT JOIN plans p ON p.id=c.plan_id ORDER BY c.id DESC')->fetchAll();
 echo '<div class="page-title"><div><span class="eyebrow">CUSTOMER BILLING</span><h1>Subscriptions</h1><p>Review every clinic subscription, plan, billing cycle and renewal date.</p></div></div>';
 echo '<div class="subscription-list">';
 if(!$rows) echo '<div class="card empty">No clinic subscriptions found.</div>';
 foreach($rows as $r){
   $status=(string)($r['subscription_status']??'trial');
   $renewal=$r['current_period_end']?:($r['trial_ends_at']?:'Not scheduled');
   $price=(($r['billing_cycle']??'monthly')==='annual')?(float)($r['annual_price']??0):(float)($r['monthly_price']??0);
   echo '<article class="subscription-card"><div class="subscription-clinic"><div class="subscription-avatar">'.e(initials($r['name'])).'</div><div><strong>'.e($r['name']).'</strong><span>'.e($r['email']).'</span></div></div><div class="subscription-detail"><small>Plan</small><strong>'.e($r['plan_name']??'No plan').'</strong></div><div class="subscription-detail"><small>Status</small>'.status_badge($status).'</div><div class="subscription-detail"><small>Billing</small><strong>'.e(ucfirst($r['billing_cycle']??'monthly')).'</strong><span>'.money($price,'USD').'</span></div><div class="subscription-detail"><small>Next renewal</small><strong>'.e($renewal==='Not scheduled'?$renewal:format_date_local($renewal)).'</strong></div><a class="btn subscription-edit-btn" href="'.url('saas_subscription_edit',['id'=>$r['id']]).'">Manage subscription</a></article>';
 }
 echo '</div>';
}
function page_saas_subscription_edit(PDO $pdo): void {
 $id=(int)($_GET['id']??0);$q=$pdo->prepare('SELECT c.*,p.name plan_name,p.monthly_price,p.annual_price,p.max_users,p.storage_mb,p.max_locations FROM clinics c LEFT JOIN plans p ON p.id=c.plan_id WHERE c.id=?');$q->execute([$id]);$r=$q->fetch();if(!$r){flash('error','Clinic subscription not found.');redirect('saas_subscriptions');}
 $plans=$pdo->query('SELECT id,name,monthly_price,annual_price,max_users,storage_mb,max_locations FROM plans WHERE active=1 OR id='.(int)$r['plan_id'].' ORDER BY featured DESC,monthly_price')->fetchAll();$status=(string)($r['subscription_status']??'trial');$latest=latest_saas_payment_request($pdo,$id);$stripeReady=platform_stripe_configured();
 echo '<div class="page-title subscription-edit-title"><div><span class="eyebrow">SUBSCRIPTION MANAGEMENT</span><h1>'.e($r['name']).'</h1><p>Plan access and Clinivexa billing are managed here. Patient payments are completely separate.</p></div><a class="btn" href="'.url('saas_subscriptions').'">← Back to subscriptions</a></div>';
 echo '<div class="subscription-edit-layout"><aside class="card subscription-summary"><div class="subscription-avatar large">'.e(initials($r['name'])).'</div><h2>'.e($r['name']).'</h2><p>'.e($r['email']).'</p><div class="summary-status">'.status_badge($status).'</div><dl><div><dt>Current plan</dt><dd>'.e($r['plan_name']??'No plan').'</dd></div><div><dt>Billing cycle</dt><dd>'.e(ucfirst($r['billing_cycle']??'monthly')).'</dd></div><div><dt>Currency</dt><dd>'.e(valid_currency((string)($r['currency']??platform_currency()))).'</dd></div><div><dt>Stripe billing</dt><dd>'.(!empty($r['stripe_subscription_id'])?'Active':'Waiting for setup').'</dd></div><div><dt>Trial ends</dt><dd>'.e($r['trial_ends_at']?format_date_local($r['trial_ends_at']):'Stripe-managed').'</dd></div><div><dt>Next renewal</dt><dd>'.e($r['current_period_end']?format_date_local($r['current_period_end']):'Stripe-managed').'</dd></div></dl></aside><div class="subscription-editor-stack">';
 if(empty($r['stripe_subscription_id'])){echo '<form method="post" class="card subscription-editor"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="save_subscription"><input type="hidden" name="clinic_id" value="'.$r['id'].'"><div class="editor-section"><div class="editor-heading"><span>01</span><div><h2>Before Stripe setup</h2><p>You can change the plan or billing cycle before the owner completes Checkout. Trial and renewal dates are never entered manually.</p></div></div><div class="form-grid"><label class="wide">Subscription plan<select name="plan_id" required>';
 foreach($plans as $p){$meta=money((float)$p['monthly_price'],'USD').'/month · '.(int)$p['max_users'].' users · '.round(((int)$p['storage_mb'])/1024,1).' GB';echo '<option value="'.$p['id'].'" '.((int)$p['id']===(int)$r['plan_id']?'selected':'').'>'.e($p['name'].' — '.$meta).'</option>';}
 echo '</select></label>';select_field('Automatic billing','billing_cycle',(string)($r['billing_cycle']??'monthly'),['monthly'=>'Monthly recurring','annual'=>'Annual recurring'],true);echo '</div><div class="alert"><strong>30-day trial:</strong> Stripe starts the trial after the owner completes Checkout and saves a payment method.</div></div><div class="editor-footer"><a class="btn" href="'.url('saas_subscriptions').'">Cancel</a><button class="btn primary">Save setup</button></div></form>';}
 else echo '<section class="card clean-info-card"><div class="info-hero-icon">✓</div><h2>Stripe is the billing source of truth</h2><p>The free trial, subscription status, payment method, renewal dates and cancellation are synchronized from Stripe. Clinivexa no longer asks you to enter those dates manually.</p></section>';
 echo '<section class="card stripe-platform-card"><div class="card-head"><div><span class="eyebrow">STRIPE · PLATFORM ONLY</span><h2>Collect Clinivexa subscription</h2><p>Generate a secure recurring Stripe Checkout link for this clinic. The payment goes to your Clinivexa Stripe account.</p></div><span class="badge badge-'.($stripeReady?'completed':'pending').'">'.($stripeReady?'Configured':'Not configured').'</span></div>';
 if(!empty($r['stripe_subscription_id'])){echo '<div class="alert success"><strong>Automatic Stripe subscription active.</strong><br>Stripe will renew this clinic automatically based on its billing cycle.</div><form method="post" class="stripe-checkout-form"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="open_saas_billing_portal"><input type="hidden" name="clinic_id" value="'.$id.'"><button class="btn primary">Open Stripe billing portal</button></form>';}
 elseif($stripeReady){echo '<form method="post" class="stripe-checkout-form"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="create_saas_checkout"><input type="hidden" name="clinic_id" value="'.$id.'">';select_field('Billing cycle','billing_cycle',(string)($r['billing_cycle']??'monthly'),['monthly'=>'Monthly recurring','annual'=>'Annual recurring'],true);echo '<button class="btn primary">Generate recurring Stripe checkout</button></form>';}else echo '<div class="alert warn">Add your Clinivexa Stripe secret key in config.php to generate subscription links.</div>';
 if($latest && !empty($latest['payment_url']) && ($latest['status']??'')==='pending')echo '<div class="generated-payment-link"><strong>Latest secure payment link</strong><div class="share-row"><input id="saas-pay-link" readonly value="'.e($latest['payment_url']).'"><button type="button" class="btn small" data-copy-target="saas-pay-link">Copy link</button><a class="btn small primary" target="_blank" href="'.e($latest['payment_url']).'">Open</a></div></div>';
 echo '<div class="settings-note"><strong>Patient payments are not part of this Stripe integration.</strong><br>Clinics use their own cash register, terminal or external payment provider for patients.</div></section></div></div>';
}
function page_saas_billing(PDO $pdo): void {
 $platformCurrency='USD';$mrr=(float)$pdo->query("SELECT COALESCE(SUM(CASE WHEN c.billing_cycle='annual' THEN p.annual_price/12 ELSE p.monthly_price END),0) FROM clinics c JOIN plans p ON p.id=c.plan_id WHERE c.subscription_status='active'")->fetchColumn();$collected=(float)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM saas_transactions WHERE status='paid' AND type='payment' AND currency='USD' AND paid_at>=DATE_FORMAT(CURDATE(),'%Y-%m-01')")->fetchColumn();$mrrHtml='<span class="currency-total">USD '.e(number_format($mrr,2)).'</span>';$collectedHtml='<span class="currency-total">USD '.e(number_format($collected,2)).'</span>';$past=(int)$pdo->query("SELECT COUNT(*) FROM clinics WHERE subscription_status='past_due'")->fetchColumn();$stripeReady=platform_stripe_configured();
 echo '<div class="page-title"><div><span class="eyebrow">PLATFORM REVENUE</span><h1>SaaS Billing</h1><p>Clinivexa subscription revenue only. Patient payments never enter this area.</p></div></div>';
 echo '<section class="stripe-platform-hero card"><div class="stripe-platform-mark">S</div><div><span class="eyebrow">YOUR STRIPE ACCOUNT</span><h2>Clinivexa subscription payments</h2><p>Stripe is connected only to your SaaS business for monthly or annual clinic subscriptions.</p><div class="stripe-platform-pills"><span>✓ Clinic → Clinivexa</span><span>✓ Recurring subscriptions</span><span>✓ Patient payments excluded</span></div></div><span class="badge badge-'.($stripeReady?'completed':'pending').'">'.($stripeReady?'Stripe configured':'Stripe not configured').'</span></section>';
 echo '<div class="stats-grid"><div class="stat"><span>Estimated MRR</span><strong class="multi-currency-total">'.$mrrHtml.'</strong></div><div class="stat"><span>Collected this month</span><strong class="multi-currency-total">'.$collectedHtml.'</strong></div><div class="stat"><span>Past-due clinics</span><strong>'.$past.'</strong></div><div class="stat"><span>Payment processor</span><strong>'.($stripeReady?'Stripe · Platform':'Manual').'</strong></div></div>';
 $pending=[];try{$pending=$pdo->query("SELECT r.*,c.name clinic_name FROM saas_payment_requests r JOIN clinics c ON c.id=r.clinic_id ORDER BY r.id DESC LIMIT 30")->fetchAll();}catch(Throwable $e){}
 if($pending){echo '<div class="card clinical-section"><div class="card-head"><div><h2>Stripe checkout activity</h2><p>Recurring Clinivexa subscription checkout sessions.</p></div></div><div class="table-wrap"><table><thead><tr><th>Created</th><th>Clinic</th><th>Cycle</th><th>Status</th><th>Amount</th><th></th></tr></thead><tbody>';foreach($pending as $r){$cur=valid_currency((string)$r['currency']);echo '<tr><td>'.e(format_date_local($r['created_at'],true)).'</td><td>'.e($r['clinic_name']).'</td><td>'.e(ucfirst($r['billing_cycle'])).'</td><td>'.status_badge((string)$r['status']).'</td><td>'.money((float)$r['amount'],$cur).'</td><td>'.(!empty($r['payment_url'])&&$r['status']==='pending'?'<a class="btn small" target="_blank" href="'.e($r['payment_url']).'">Open</a>':'').'</td></tr>';}echo '</tbody></table></div></div>';}
 $clinics=$pdo->query('SELECT id,name FROM clinics ORDER BY name')->fetchAll();echo '<form method="post" class="card form-card"><div class="card-head"><div><h2>Manual billing record</h2><p>Use this only for payments, credits or refunds handled outside Stripe.</p></div></div><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="record_saas_payment"><div class="form-grid">';select_rows('Clinic','clinic_id','',$clinics,true);select_field('Type','type','payment',['payment'=>'Payment','refund'=>'Refund','credit'=>'Credit','invoice'=>'Invoice']);select_field('Status','status','paid',['paid'=>'Paid','pending'=>'Pending','failed'=>'Failed','void'=>'Void']);field('Amount','amount','','number',true,'0.01');echo '<label>Currency<input type="text" value="USD — US Dollar" disabled><input type="hidden" name="currency" value="USD"></label>';field('Reference','reference','');field('Paid at','paid_at',date('Y-m-d\TH:i'),'datetime-local');textarea_field('Description','description','');echo '</div><div class="form-actions"><button class="btn primary">Record transaction</button></div></form>';
 $rows=$pdo->query('SELECT t.*,c.name clinic_name FROM saas_transactions t JOIN clinics c ON c.id=t.clinic_id ORDER BY t.id DESC LIMIT 200')->fetchAll();echo '<div class="card"><div class="card-head"><div><h2>Transaction history</h2><p>Stripe-confirmed and manual Clinivexa billing records.</p></div></div><div class="table-wrap"><table><thead><tr><th>Date</th><th>Clinic</th><th>Type</th><th>Status</th><th>Reference</th><th>Amount</th></tr></thead><tbody>';if(!$rows)echo '<tr><td colspan="6" class="empty">No platform billing transactions yet.</td></tr>';foreach($rows as $r){$cur=valid_currency($r['currency']);echo '<tr><td>'.e(format_date_local($r['paid_at']??$r['created_at'],true)).'</td><td>'.e($r['clinic_name']).'</td><td>'.e(ucfirst($r['type'])).'</td><td>'.status_badge((string)$r['status']).'</td><td>'.e($r['reference']?:'—').'</td><td>'.money((float)$r['amount'],$cur).'</td></tr>';}echo '</tbody></table></div></div>';
}
function page_saas_settings(PDO $pdo): void {
 $settings=[];foreach($pdo->query('SELECT setting_key,setting_value FROM saas_settings')->fetchAll() as $r)$settings[$r['setting_key']]=$r['setting_value'];
 $d=['company_name'=>'Clinivexa','contact_email'=>'contact@clinivexa.com','support_email'=>'support@clinivexa.com','billing_email'=>'billing@clinivexa.com','default_country'=>'CA','default_currency'=>'USD','default_timezone'=>'America/Toronto','default_language'=>'en','default_trial_days'=>'30','grace_period_days'=>'7','invoice_prefix'=>'CX'];$settings=array_merge($d,$settings);
 echo '<div class="page-title"><div><h1>Platform Settings</h1><p>Global defaults used when provisioning new clinics. Clinivexa subscription pricing is fixed in USD while each clinic keeps its own operating currency.</p></div></div><form method="post" class="card form-card settings-sections"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="save_saas_settings"><div class="section-heading"><h2>Company</h2><p>Default identity and billing settings for your SaaS platform. Clinivexa plan prices and Stripe subscription base prices are fixed in USD. Clinic operating currencies remain independent.</p></div><div class="form-grid">';field('Company name','company_name',$settings['company_name'],'text',true);field('General & sales email','contact_email',$settings['contact_email'],'email',true);field('Support email','support_email',$settings['support_email'],'email',true);field('Billing email','billing_email',$settings['billing_email'],'email',true);select_field('Default country','default_country',valid_country_code($settings['default_country']),country_options());echo '<label>Clinivexa subscription currency<input type="text" value="USD — US Dollar" disabled><input type="hidden" name="default_currency" value="USD"><small>Public plans and Stripe subscription base prices are fixed in USD.</small></label>';select_field('Default timezone','default_timezone',valid_timezone($settings['default_timezone']),timezone_options());select_field('Default language','default_language',valid_locale($settings['default_language']),locale_options());echo '<div class="alert"><strong>Free trial:</strong> Fixed at 30 days and managed by Stripe Checkout for every new clinic.</div>';field('Grace period days','grace_period_days',$settings['grace_period_days'],'number',true);field('Invoice prefix','invoice_prefix',$settings['invoice_prefix'],'text',true);echo '</div><div class="form-actions sticky-actions"><button class="btn primary">Save settings</button></div></form><div class="card"><h2>Production checklist</h2><div class="checklist"><span>✓ Multi-clinic tenant isolation</span><span>✓ Team permissions</span><span>✓ Multi-country / multi-currency profiles</span><span>✓ Per-clinic timezone and tax settings</span><span>✓ Private clinical document delivery</span><span>○ Configure HTTPS and production email</span><span>○ Configure Stripe live keys and signed webhooks</span><span>○ Configure encrypted off-site backups and retention policy</span></div></div>';
}


function page_locations(PDO $pdo): void {$rows=$pdo->query('SELECT l.*,(SELECT COUNT(*) FROM rooms r WHERE r.location_id=l.id AND r.clinic_id=l.clinic_id AND r.active=1) rooms,(SELECT COUNT(*) FROM appointments a WHERE a.location_id=l.id AND a.clinic_id=l.clinic_id) appointments FROM locations l WHERE l.clinic_id='.clinic_id().' ORDER BY l.active DESC,l.name')->fetchAll();$c=current_clinic();$limit=(int)($c['max_locations']??1);$activeLocations=count(array_filter($rows,fn($x)=>(int)$x['active']===1));echo '<div class="page-title"><div><span class="eyebrow">ENTERPRISE</span><h1>Locations</h1><p>Manage branches, addresses, local calendars and operational settings.</p></div><a class="btn primary" href="'.url('location_form').'">+ Add location</a></div><div class="usage-banner"><div><strong>'.$activeLocations.' of '.$limit.' locations used</strong><span>Your subscription automatically enforces this limit.</span></div><div class="progress"><i style="width:'.min(100,$activeLocations/max(1,$limit)*100).'%"></i></div></div><div class="location-grid">';if(!$rows)echo '<div class="card empty">Create your first clinic location.</div>';foreach($rows as $r)echo '<article class="location-card"><div class="location-icon">'.icon_svg('location').'</div><div class="location-main"><div class="card-kicker">'.e($r['code']?:'BRANCH').'</div><h2>'.e($r['name']).'</h2><p>'.e(trim($r['address'].' '.$r['city'].' '.$r['province'])).'</p><div class="mini-stats"><span><b>'.$r['rooms'].'</b> Rooms</span><span><b>'.$r['appointments'].'</b> Appointments</span><span>'.status_badge($r['active']?'active':'inactive').'</span></div></div><a class="btn small" href="'.url('location_form',['id'=>$r['id']]).'">Manage</a></article>';echo '</div>';}
function page_location_form(PDO $pdo): void {
    $id=(int)($_GET['id']??0);$c=current_clinic();$r=['name'=>'','code'=>'','address'=>'','city'=>'','province'=>'','postal_code'=>'','country'=>$c['country_code']??'CA','phone'=>'','email'=>'','timezone'=>$c['timezone']??'UTC','currency'=>$c['currency']??'USD','invoice_prefix'=>$c['invoice_prefix']??'INV','opening_hours'=>'Monday–Friday 9:00–17:00','active'=>1];
    if($id){$q=$pdo->prepare('SELECT * FROM locations WHERE id=? AND clinic_id=?');$q->execute([$id,clinic_id()]);$r=$q->fetch()?:$r;}
    echo '<div class="page-title"><div><span class="eyebrow">LOCATION PROFILE</span><h1>'.($id?'Edit location':'New location').'</h1><p>Configure a physical branch with its local timezone and currency.</p></div><a class="btn" href="'.url('locations').'">Back</a></div><form class="card form-card" method="post"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="save_location"><input type="hidden" name="id" value="'.$id.'"><div class="form-grid">';
    field('Location name','name',$r['name'],'text',true);field('Short code','code',$r['code']);field('Address','address',$r['address']);field('City','city',$r['city']);field('Province / state / region','province',$r['province']);field('Postal code','postal_code',$r['postal_code']);select_field('Country','country',$r['country']?:($c['country_code']??'CA'),country_options());field('Phone','phone',$r['phone']);field('Email','email',$r['email'],'email');select_field('Timezone','timezone',$r['timezone']?:($c['timezone']??'UTC'),timezone_options());select_field('Currency','currency',$r['currency']?:($c['currency']??'USD'),currency_options());echo '<label><span>Invoice prefix</span><input type="text" data-auto-invoice-prefix value="'.e(invoice_prefix_for_country((string)($r['country']?:($c['country_code']??'OTHER')))).'" readonly><small>Generated automatically from this location country.</small></label>';textarea_field('Opening hours','opening_hours',$r['opening_hours'],'wide');echo '<label class="check"><input type="checkbox" name="active" '.($r['active']?'checked':'').'> Active location</label></div><div class="form-actions"><button class="btn primary">Save location</button></div></form>';
    if($id)echo '<form class="danger-zone" method="post" onsubmit="return confirm(&quot;Delete or archive this location?&quot;)"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="delete_location"><input type="hidden" name="id" value="'.$id.'"><button class="btn danger">Delete / archive location</button></form>';
    echo '<script>(function(){var c=document.querySelector("select[name=country]"),p=document.querySelector("[data-auto-invoice-prefix]");if(!c||!p)return;function u(){p.value=c.value==="OTHER"?"INV":c.value;}c.addEventListener("change",u);u();})();</script>';
}
function page_rooms(PDO $pdo): void {$rows=$pdo->query('SELECT r.*,l.name location_name,(SELECT COUNT(*) FROM appointments a WHERE a.room_id=r.id AND a.clinic_id=r.clinic_id AND DATE(a.starts_at)=CURDATE() AND a.status NOT IN (\'cancelled\',\'no_show\')) today_count FROM rooms r JOIN locations l ON l.id=r.location_id AND l.clinic_id=r.clinic_id WHERE r.clinic_id='.clinic_id().' ORDER BY l.name,r.name')->fetchAll();echo '<div class="page-title"><div><span class="eyebrow">RESOURCES</span><h1>Rooms & Equipment</h1><p>Prevent double-bookings and see where every treatment happens.</p></div><a class="btn primary" href="'.url('room_form').'">+ Add room</a></div><div class="cards-grid">';if(!$rows)echo '<div class="card empty"><strong>No rooms configured yet.</strong><p>Set up your first treatment room or equipment space.</p><a class="btn primary small" href="'.url('room_form').'">Add your first room</a></div>';foreach($rows as $r)echo '<article class="resource-card"><div class="resource-top"><span class="resource-icon">'.icon_svg('room').'</span>'.status_badge($r['active']?'available':'inactive').'</div><h2>'.e($r['name']).'</h2><p>'.e($r['room_type']).' · '.e($r['location_name']).'</p><div class="resource-meta"><span>Capacity <b>'.$r['capacity'].'</b></span><span>Today <b>'.$r['today_count'].'</b></span></div>'.(trim((string)$r['equipment'])!==''?'<small>'.e($r['equipment']).'</small>':'').'<a class="btn small" href="'.url('room_form',['id'=>$r['id']]).'">Edit room</a></article>';echo '</div>';}
function page_room_form(PDO $pdo): void {$id=(int)($_GET['id']??0);$r=['location_id'=>'','name'=>'','room_type'=>'Treatment room','capacity'=>1,'equipment'=>'','active'=>1];if($id){$q=$pdo->prepare('SELECT * FROM rooms WHERE id=? AND clinic_id=?');$q->execute([$id,clinic_id()]);$found=$q->fetch();if(!$found){flash('error','Room not found in this clinic.');redirect('rooms');}$r=$found;}$loc=$pdo->query('SELECT id,name FROM locations WHERE clinic_id='.clinic_id().' AND active=1 ORDER BY name')->fetchAll();echo '<div class="page-title"><div><h1>'.($id?'Edit room':'New room').'</h1><p>Assign this resource to a physical location.</p></div><a class="btn" href="'.url('rooms').'">Back</a></div><form class="card form-card" method="post"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="save_room"><input type="hidden" name="id" value="'.$id.'"><div class="form-grid">';select_rows('Location','location_id',$r['location_id'],$loc,true);field('Room name','name',$r['name'],'text',true);field('Type','room_type',$r['room_type']);field('Capacity','capacity',(string)$r['capacity'],'number');textarea_field('Equipment / features','equipment',$r['equipment'],'wide');echo '<label class="check"><input type="checkbox" name="active" '.($r['active']?'checked':'').'> Available for booking</label></div><div class="form-actions"><button class="btn primary">Save room</button></div></form>';if($id)echo '<form class="danger-zone" method="post"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="delete_room"><input type="hidden" name="id" value="'.$id.'"><button class="btn danger">Archive room</button></form>';}
function page_staff_schedule(PDO $pdo): void {
    $professionalId=(int)($_GET['professional_id']??0);
    $professionals=$pdo->query("SELECT p.id,p.name,p.title,p.user_id,u.name user_name,u.role user_role FROM professionals p LEFT JOIN users u ON u.id=p.user_id AND u.clinic_id=p.clinic_id AND u.active=1 WHERE p.clinic_id=".clinic_id()." AND p.active=1 ORDER BY p.name")->fetchAll();
    if(!$professionals){echo '<div class="page-title"><div><span class="eyebrow">WORKFORCE</span><h1>Staff Schedule</h1><p>Manage provider availability used by Online Booking.</p></div></div><div class="card empty">No active professionals are available. Add a professional before building schedules.</div>';return;}
    if(!$professionalId)$professionalId=(int)$professionals[0]['id'];
    $selected=null;foreach($professionals as $pro){if((int)$pro['id']===$professionalId){$selected=$pro;break;}}
    if(!$selected){$professionalId=(int)$professionals[0]['id'];$selected=$professionals[0];}
    $locations=$pdo->query('SELECT id,name FROM locations WHERE clinic_id='.clinic_id().' AND active=1 ORDER BY name')->fetchAll();
    $q=$pdo->prepare('SELECT * FROM staff_schedules WHERE clinic_id=? AND professional_id=?');$q->execute([clinic_id(),$professionalId]);
    $existing=[];foreach($q->fetchAll() as $x)$existing[$x['location_id'].'-'.$x['day_of_week']]=$x;
    $days=['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
    echo '<div class="page-title schedule-page-title"><div><span class="eyebrow">ONLINE AVAILABILITY</span><h1>Staff Schedule</h1><p>These are the same hours Online Booking uses when showing clients available appointment times.</p></div><a class="btn" href="'.url('online_booking').'">Online Booking</a></div>';
    echo '<section class="schedule-filter-card card"><form method="get" class="schedule-filter-form"><input type="hidden" name="page" value="staff_schedule"><label><span>Professional</span><select name="professional_id" onchange="this.form.submit()">';
    foreach($professionals as $pro)echo '<option value="'.$pro['id'].'" '.($professionalId==(int)$pro['id']?'selected':'').'>'.e($pro['name']).($pro['title']?' · '.e($pro['title']):'').'</option>';
    echo '</select></label><div class="schedule-user-summary"><span class="schedule-user-avatar">'.e(initials($selected['name'])).'</span><div><strong>'.e($selected['name']).'</strong><small>'.e($selected['title']?:'Professional').($selected['user_name']?' · account: '.e($selected['user_name']):' · no login account required').'</small></div></div></form></section>';
    if(!$locations){echo '<div class="empty card">No active locations are available. Add a location before creating staff schedules.</div>';return;}
    echo '<div class="schedule-sync-banner card"><strong>One availability source</strong><span>Save a working day here and Online Booking immediately uses the same shift, break and daily capacity for this professional and location.</span></div>';
    echo '<div class="schedule-grid modern-schedule-grid">';
    foreach($locations as $loc){$workingCount=0;for($i=0;$i<7;$i++)if(isset($existing[$loc['id'].'-'.$i]))$workingCount++;
        echo '<section class="card schedule-card"><div class="schedule-card-head"><div><span class="location-pill">'.icon_svg('location','inline-icon').' LOCATION</span><h2>'.e($loc['name']).'</h2><p>Weekly hours, breaks and online-booking capacity.</p></div><div class="schedule-week-summary"><strong>'.$workingCount.'</strong><span>bookable days</span></div></div><div class="schedule-table-head"><span>Day</span><span>Working</span><span>Start</span><span>Break start</span><span>Break end</span><span>End</span><span>Max appointments</span><span>Action</span></div><div class="schedule-days">';
        for($d=0;$d<7;$d++){$x=$existing[$loc['id'].'-'.$d]??['start_time'=>'09:00','end_time'=>'17:00','break_start'=>'12:00','break_end'=>'13:00','max_appointments'=>12];$working=isset($existing[$loc['id'].'-'.$d]);
            echo '<form method="post" class="day-row modern-day-row"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="action" value="save_schedule"><input type="hidden" name="professional_id" value="'.$professionalId.'"><input type="hidden" name="location_id" value="'.$loc['id'].'"><input type="hidden" name="day_of_week" value="'.$d.'"><div class="day-cell"><strong>'.$days[$d].'</strong><small>'.($working?'Online booking enabled':'Not bookable').'</small></div><label class="switch-control" title="Toggle working day"><input type="checkbox" name="working" '.($working?'checked':'').'><span class="switch-track"><i></i></span><b>'.($working?'Working':'Off').'</b></label><label class="compact-field"><span>Start</span><input type="time" name="start_time" value="'.e($x['start_time']).'"></label><label class="compact-field"><span>Break start</span><input type="time" name="break_start" value="'.e($x['break_start']).'"></label><label class="compact-field"><span>Break end</span><input type="time" name="break_end" value="'.e($x['break_end']).'"></label><label class="compact-field"><span>End</span><input type="time" name="end_time" value="'.e($x['end_time']).'"></label><label class="compact-field max-field"><span>Max appointments</span><input type="number" name="max_appointments" value="'.(int)$x['max_appointments'].'" min="1" max="99"></label><button class="btn primary small schedule-save" type="submit">Save</button></form>';
        }
        echo '</div></section>';
    }
    echo '</div><aside class="schedule-help card"><span class="help-icon">i</span><div><strong>How it works</strong><p>Online Booking reads these exact hours for each professional and location. Professionals do not need a staff login account to have bookable availability.</p></div></aside>';
}
function page_notifications(PDO $pdo): void {
    $q=$pdo->prepare('SELECT id,type,title,message,action_url,created_at,read_at FROM notifications WHERE clinic_id=? AND (user_id IS NULL OR user_id=?) ORDER BY id DESC LIMIT 100');
    $q->execute([clinic_id(),(int)(auth_user()['id']??0)]);
    $rows=$q->fetchAll();
    $count=$pdo->prepare('SELECT COUNT(*) FROM notifications WHERE clinic_id=? AND (user_id IS NULL OR user_id=?) AND read_at IS NULL');
    $count->execute([clinic_id(),(int)(auth_user()['id']??0)]);
    $unreadCount=(int)$count->fetchColumn();

    echo '<div class="page-title"><div><span class="eyebrow">INBOX</span><h1>Notifications</h1><p>Operational events that need your attention.</p></div></div>';
    if($rows){
        echo '<div class="notifications-toolbar"><span class="notifications-count">'.(int)$unreadCount.' <span>unread</span></span>';
        if($unreadCount>0)echo '<form method="post"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="mark_all_notifications_read"><button class="btn small" type="submit">Mark all as read</button></form>';
        echo '</div><div class="notification-list">';
        foreach($rows as $r){
            $unread=empty($r['read_at']);
            $actionUrl='';
            $rawUrl=(string)($r['action_url']??'');
            if($rawUrl!==''&&!str_contains($rawUrl,"\r")&&!str_contains($rawUrl,"\n")){
                $parts=parse_url($rawUrl);
                if(is_array($parts)&&($parts['path']??'')==='index.php'&&array_intersect(array_keys($parts),['scheme','host','user','pass','fragment'])===[]){
                    $query=[];parse_str((string)($parts['query']??''),$query);
                    if(($query['page']??'')==='appointment_form'&&filter_var($query['id']??null,FILTER_VALIDATE_INT)!==false&&(int)$query['id']>0)
                        $actionUrl=url('appointment_form',['id'=>(int)$query['id']]);
                }
            }
            echo '<article class="notification-card '.($unread?'unread':'read').'" data-notification-type="'.e((string)($r['type']??'info')).'"><span class="notification-dot" aria-hidden="true"></span><div class="notification-content"><strong>'.e((string)$r['title']).'</strong><p>'.e((string)$r['message']).'</p><small>'.e(format_date_local((string)$r['created_at'],true)).($unread?' · <span class="notification-unread-label">Unread</span>':' · Read').'</small></div><div class="notification-actions">';
            if($actionUrl!=='')echo '<a class="btn small" href="'.e($actionUrl).'">View appointment</a>';
            if($unread)echo '<form method="post"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="mark_notification"><input type="hidden" name="id" value="'.(int)$r['id'].'"><button class="btn small" type="submit">Mark read</button></form>';
            echo '</div></article>';
        }
        echo '</div>';
    }else{
        echo '<div class="card notification-empty"><span class="notification-empty-icon" aria-hidden="true">'.icon_svg('bell').'</span><h2>You are all caught up.</h2><p>New appointment requests and other clinic updates will appear here.</p></div>';
    }
}
