<?php
declare(strict_types=1);

$config = require __DIR__ . '/config.php';
date_default_timezone_set((string)($config['timezone'] ?? 'UTC'));

// Production error handling: never print stack traces, credentials, or SQL errors to visitors.
if (($config['environment'] ?? 'production') === 'production') {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', __DIR__ . '/storage/php-error.log');
}

// Harden sessions. app_url is authoritative in production, so the cookie stays Secure
// even when the request arrives through a reverse proxy/CDN.
ini_set('session.use_strict_mode','1');
ini_set('session.use_only_cookies','1');
ini_set('session.cookie_httponly','1');
$configuredUrl=(string)($config['app_url'] ?? '');
$isHttps=(!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || str_starts_with(strtolower($configuredUrl), 'https://');
session_name((string)($config['session_name'] ?? 'clinivexa_session'));
session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$isHttps,'httponly'=>true,'samesite'=>'Lax']);
session_start();

function app_path(string $relative=''): string {
    $relative=ltrim(str_replace('\\','/',$relative),'/');
    return __DIR__ . ($relative !== '' ? DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative) : '');
}

require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/international.php';
require_once __DIR__ . '/interface.php';
require_once __DIR__ . '/scheduling.php';
require_once __DIR__ . '/mfa.php';

function db(): PDO {
    static $pdo;
    global $config;
    if (!$pdo) {
        if (!extension_loaded('pdo_mysql')) {
            http_response_code(500);
            exit('PDO MySQL is not enabled. Enable extension=pdo_mysql in php.ini.');
        }
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $config['db_host'],
            $config['db_port'],
            $config['db_name'],
            $config['db_charset']
        );
        try {
            $pdo = new PDO($dsn, $config['db_user'], $config['db_pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            error_log('Clinivexa database connection failed: '.$e->getMessage());
            http_response_code(503);
            exit('<h2>Clinivexa is temporarily unavailable</h2><p>The database connection could not be established. Please try again shortly.</p>');
        }
        try {
            $pdo->query('SELECT 1 FROM users LIMIT 1');
            apply_consent_doctor_signature_v1($pdo);
            apply_consent_patient_address_v2($pdo);
        } catch (Throwable $e) {
            error_log('Clinivexa database schema check failed: '.$e->getMessage());
            http_response_code(503);
            exit('<h2>Clinivexa setup is not complete</h2><p>The application database has not been initialized yet.</p>');
        }
    }
    return $pdo;
}

function db_column_exists(PDO $pdo, string $table, string $column): bool {
    static $cache=[];
    $key=$table.'.'.$column;
    if(array_key_exists($key,$cache)) return $cache[$key];
    try{
        $q=$pdo->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=? LIMIT 1');
        $q->execute([$table,$column]);
        return $cache[$key]=(bool)$q->fetchColumn();
    }catch(Throwable $e){ return $cache[$key]=false; }
}

function db_table_exists(PDO $pdo,string $table): bool {
    static $cache=[];
    if(array_key_exists($table,$cache)) return $cache[$table];
    try{
        $q=$pdo->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? LIMIT 1');
        $q->execute([$table]);
        return $cache[$table]=(bool)$q->fetchColumn();
    }catch(Throwable $e){return $cache[$table]=false;}
}
function db_index_exists(PDO $pdo,string $table,string $index): bool {
    try{
        $q=$pdo->prepare('SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME=? LIMIT 1');
        $q->execute([$table,$index]);
        return (bool)$q->fetchColumn();
    }catch(Throwable $e){return false;}
}

/**
 * Public consultation/demo request storage.
 * Idempotent and safe for existing installations. No configuration files are changed.
 */
function apply_consultation_booking_2026_08(PDO $pdo): void {
    try{
        $pdo->exec("CREATE TABLE IF NOT EXISTS consultation_requests (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            full_name VARCHAR(190) NOT NULL,
            clinic_name VARCHAR(190) NOT NULL,
            email VARCHAR(190) NOT NULL,
            phone VARCHAR(80) NULL,
            country VARCHAR(100) NOT NULL,
            team_size VARCHAR(50) NOT NULL,
            preferred_date DATE NOT NULL,
            preferred_time VARCHAR(20) NOT NULL,
            timezone VARCHAR(100) NOT NULL,
            current_software VARCHAR(190) NULL,
            message TEXT NULL,
            plan_hint VARCHAR(50) NULL,
            language VARCHAR(10) NOT NULL DEFAULT 'en',
            status VARCHAR(30) NOT NULL DEFAULT 'new',
            ip_address VARCHAR(45) NULL,
            user_agent VARCHAR(500) NULL,
            created_at DATETIME NOT NULL,
            KEY idx_consultation_created(created_at),
            KEY idx_consultation_status(status),
            KEY idx_consultation_email(email),
            KEY idx_consultation_ip_created(ip_address,created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }catch(Throwable $e){
        error_log('Clinivexa consultation schema migration failed: '.$e->getMessage());
    }
}

/**
 * One-time launch pricing migration for the August 2026 Clinivexa pricing update.
 * This intentionally updates database plan records (not configuration files) once,
 * so existing production installs receive the same pricing as fresh installs.
 */
function apply_launch_pricing_2026_08(PDO $pdo): void {
    $marker='launch_pricing_2026_08_30_v1';
    try{
        $q=$pdo->prepare('SELECT setting_value FROM saas_settings WHERE setting_key=? LIMIT 1');
        $q->execute([$marker]);
        if($q->fetchColumn()!==false) return;
        $pdo->beginTransaction();
        $update=$pdo->prepare('UPDATE plans SET monthly_price=?,annual_price=?,trial_days=30,updated_at=? WHERE code=?');
        $now=date('Y-m-d H:i:s');
        foreach([
            'starter'=>[59,590],
            'professional'=>[119,1190],
            'enterprise'=>[249,2490],
        ] as $code=>$prices){
            $update->execute([$prices[0],$prices[1],$now,$code]);
        }
        $setting=$pdo->prepare('INSERT INTO saas_settings(setting_key,setting_value,updated_at) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=VALUES(updated_at)');
        $setting->execute(['default_trial_days','30',$now]);
        $setting->execute([$marker,'1',$now]);
        $pdo->commit();
    }catch(Throwable $e){
        if($pdo->inTransaction()) $pdo->rollBack();
        error_log('Clinivexa launch pricing migration failed: '.$e->getMessage());
    }
}


/**
 * Production hardening migration for the August 2026 Clinivexa release.
 * Idempotent and safe for existing installations. It changes database schema/data only,
 * never application configuration files.
 */
function apply_production_hardening_2026_08(PDO $pdo): void {
    $marker='production_hardening_2026_08_30_v2';
    try{
        $q=$pdo->prepare('SELECT setting_value FROM saas_settings WHERE setting_key=? LIMIT 1');
        $q->execute([$marker]);
        if($q->fetchColumn()!==false) return;
        if(!db_column_exists($pdo,'professionals','user_id')){
            $pdo->exec('ALTER TABLE professionals ADD COLUMN user_id INT UNSIGNED NULL AFTER clinic_id');
        }
        $pdo->exec("CREATE TABLE IF NOT EXISTS professional_services (
            clinic_id INT UNSIGNED NOT NULL,
            professional_id INT UNSIGNED NOT NULL,
            service_id INT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY(professional_id,service_id),
            KEY idx_prof_services_clinic(clinic_id,service_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS professional_locations (
            clinic_id INT UNSIGNED NOT NULL,
            professional_id INT UNSIGNED NOT NULL,
            location_id INT NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY(professional_id,location_id),
            KEY idx_prof_locations_clinic(clinic_id,location_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS booking_blackouts (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            clinic_id INT UNSIGNED NOT NULL,
            professional_id INT UNSIGNED NULL,
            location_id INT NULL,
            starts_at DATETIME NOT NULL,
            ends_at DATETIME NOT NULL,
            reason VARCHAR(190) NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            KEY idx_blackout_clinic_time(clinic_id,starts_at,ends_at),
            KEY idx_blackout_prof(professional_id),
            KEY idx_blackout_location(location_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS password_reset_tokens (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            token_hash CHAR(64) NOT NULL UNIQUE,
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL,
            ip_address VARCHAR(45) NULL,
            created_at DATETIME NOT NULL,
            KEY idx_password_reset_user(user_id,expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            login_hash CHAR(64) NOT NULL,
            ip_address VARCHAR(45) NOT NULL,
            success TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            KEY idx_login_attempt_window(login_hash,ip_address,created_at),
            KEY idx_login_attempt_ip(ip_address,created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // Preserve current behavior on upgrade: existing professionals initially receive all
        // currently-active services and locations. Owners can narrow these assignments afterward.
        $pdo->exec("INSERT IGNORE INTO professional_services(clinic_id,professional_id,service_id,created_at)
            SELECT p.clinic_id,p.id,s.id,NOW() FROM professionals p JOIN services s ON s.clinic_id=p.clinic_id AND s.active=1 WHERE p.active=1");
        $pdo->exec("INSERT IGNORE INTO professional_locations(clinic_id,professional_id,location_id,created_at)
            SELECT p.clinic_id,p.id,l.id,NOW() FROM professionals p JOIN locations l ON l.clinic_id=p.clinic_id AND l.active=1 WHERE p.active=1");

        // Link professionals to a unique matching user account where possible.
        $pdo->exec("UPDATE professionals p JOIN users u ON u.clinic_id=p.clinic_id AND u.active=1 AND p.email<>'' AND u.email<>'' AND LOWER(u.email)=LOWER(p.email)
            SET p.user_id=u.id WHERE p.user_id IS NULL");
        $pdo->exec("UPDATE professionals p JOIN users u ON u.clinic_id=p.clinic_id AND u.active=1 AND LOWER(u.name)=LOWER(p.name)
            SET p.user_id=u.id WHERE p.user_id IS NULL AND (SELECT COUNT(*) FROM users ux WHERE ux.clinic_id=p.clinic_id AND ux.active=1 AND LOWER(ux.name)=LOWER(p.name))=1");

        $now=date('Y-m-d H:i:s');
        $set=$pdo->prepare('INSERT INTO saas_settings(setting_key,setting_value,updated_at) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=VALUES(updated_at)');
        $set->execute(['default_trial_days','30',$now]);
        $set->execute([$marker,'1',$now]);
    }catch(Throwable $e){
        error_log('Clinivexa production hardening migration failed: '.$e->getMessage());
    }
}



/**
 * September 2026 workflow upgrade.
 * - Country-aware patient identity documents.
 * - Professional-first schedules shared with Online Booking.
 * - PDF consent field placement metadata.
 * - Spain-gated VeriFactu readiness foundation.
 */
function apply_consent_patient_address_v2(PDO $pdo): void {
    static $done=false; if($done) return; $done=true;
    try {
        if(db_table_exists($pdo,'patients')) foreach([
            ['address',"VARCHAR(255) NULL"],['city',"VARCHAR(120) NULL"],
            ['state_region',"VARCHAR(120) NULL"],['postal_code',"VARCHAR(32) NULL"],
            ['country',"VARCHAR(100) NULL"],
        ] as [$column,$definition]) if(!db_column_exists($pdo,'patients',$column)) $pdo->exec('ALTER TABLE patients ADD COLUMN '.$column.' '.$definition);
    } catch(Throwable $e) { error_log('Patient address migration failed: '.$e->getMessage()); }
}

function apply_consent_doctor_signature_v1(PDO $pdo): void {
    static $done=false; if($done) return; $done=true;
    try {
        if(db_table_exists($pdo,'contract_links')) {
            foreach([
                ['doctor_signature_image',"LONGTEXT NULL"],
                ['doctor_signed_by',"VARCHAR(190) NULL"],
                ['doctor_signed_at',"DATETIME NULL"],
            ] as [$column,$definition]) if(!db_column_exists($pdo,'contract_links',$column)) $pdo->exec('ALTER TABLE contract_links ADD COLUMN '.$column.' '.$definition);
        }
    } catch(Throwable $e) { error_log('Consent doctor signature migration failed: '.$e->getMessage()); }
}

function apply_workflow_upgrade_2026_09(PDO $pdo): void {
    $marker='workflow_upgrade_2026_09_14_v2';
    try{
        $q=$pdo->prepare('SELECT setting_value FROM saas_settings WHERE setting_key=? LIMIT 1');
        $q->execute([$marker]);
        if($q->fetchColumn()!==false) return;

        foreach([
            ['patients','identity_document_country',"VARCHAR(2) NULL AFTER preferred_language"],
            ['patients','identity_document_type',"VARCHAR(60) NULL AFTER identity_document_country"],
            ['patients','identity_document_number',"VARCHAR(120) NULL AFTER identity_document_type"],
            ['contract_links','field_map_json',"LONGTEXT NULL AFTER file_hash"],
            ['contract_signatures','field_map_json',"LONGTEXT NULL AFTER file_hash"],
            ['contract_signatures','merge_snapshot_json',"LONGTEXT NULL AFTER field_map_json"],
            ['clinics','verifactu_mode',"VARCHAR(20) NOT NULL DEFAULT 'off' AFTER invoice_prefix"],
            ['clinics','verifactu_software_id',"VARCHAR(80) NULL AFTER verifactu_mode"],
            ['staff_schedules','professional_id',"INT UNSIGNED NULL AFTER user_id"],
        ] as $column){
            if(!db_column_exists($pdo,$column[0],$column[1])) $pdo->exec('ALTER TABLE '.$column[0].' ADD COLUMN '.$column[1].' '.$column[2]);
        }

        // The schedule belongs to the professional. user_id remains only as a compatibility link.
        try{$pdo->exec('ALTER TABLE staff_schedules MODIFY user_id INT NULL');}catch(Throwable $ignored){}
        $pdo->exec("UPDATE staff_schedules ss SET professional_id=(SELECT MIN(p.id) FROM professionals p WHERE p.clinic_id=ss.clinic_id AND p.user_id=ss.user_id) WHERE ss.professional_id IS NULL AND ss.user_id IS NOT NULL");
        if(db_index_exists($pdo,'staff_schedules','uq_staff_day')) $pdo->exec('ALTER TABLE staff_schedules DROP INDEX uq_staff_day');
        if(!db_index_exists($pdo,'staff_schedules','uq_staff_professional_day')) $pdo->exec('ALTER TABLE staff_schedules ADD UNIQUE KEY uq_staff_professional_day (professional_id,location_id,day_of_week)');
        if(!db_index_exists($pdo,'staff_schedules','idx_staff_professional')) $pdo->exec('ALTER TABLE staff_schedules ADD INDEX idx_staff_professional (clinic_id,professional_id)');

        $pdo->exec("CREATE TABLE IF NOT EXISTS fiscal_invoice_records (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            clinic_id INT UNSIGNED NOT NULL,
            sale_id INT UNSIGNED NOT NULL,
            regime VARCHAR(40) NOT NULL DEFAULT 'verifactu_es',
            record_type VARCHAR(20) NOT NULL DEFAULT 'alta',
            invoice_number VARCHAR(80) NOT NULL,
            payload_json LONGTEXT NOT NULL,
            previous_hash CHAR(64) NULL,
            record_hash CHAR(64) NOT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'prepared',
            external_reference VARCHAR(190) NULL,
            error_message VARCHAR(500) NULL,
            created_at DATETIME NOT NULL,
            sent_at DATETIME NULL,
            accepted_at DATETIME NULL,
            UNIQUE KEY uq_fiscal_sale_regime (sale_id,regime,record_type),
            KEY idx_fiscal_clinic_status (clinic_id,regime,status,created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $now=date('Y-m-d H:i:s');
        $set=$pdo->prepare('INSERT INTO saas_settings(setting_key,setting_value,updated_at) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=VALUES(updated_at)');
        $set->execute([$marker,'1',$now]);
    }catch(Throwable $e){
        error_log('Clinivexa September 2026 workflow migration failed: '.$e->getMessage());
    }
}

/**
 * Country Fiscal Center migration. Safe and idempotent for existing databases.
 * Existing Spain readiness settings are carried forward automatically.
 */
function apply_global_fiscal_hub_2026_09(PDO $pdo): void {
    $marker='global_fiscal_hub_2026_09_14_v1';
    try{
        $q=$pdo->prepare('SELECT setting_value FROM saas_settings WHERE setting_key=? LIMIT 1');
        $q->execute([$marker]);
        if($q->fetchColumn()!==false) return;
        foreach([
            ['clinics','fiscal_mode',"VARCHAR(20) NOT NULL DEFAULT 'off' AFTER verifactu_software_id"],
            ['clinics','fiscal_system_code',"VARCHAR(80) NULL AFTER fiscal_mode"],
            ['clinics','fiscal_provider',"VARCHAR(190) NULL AFTER fiscal_system_code"],
            ['clinics','fiscal_software_id',"VARCHAR(80) NULL AFTER fiscal_provider"],
        ] as $column){
            if(!db_column_exists($pdo,$column[0],$column[1])) $pdo->exec('ALTER TABLE '.$column[0].' ADD COLUMN '.$column[1].' '.$column[2]);
        }
        $rows=$pdo->query('SELECT id,country_code,verifactu_mode,verifactu_software_id,fiscal_mode,fiscal_system_code,fiscal_software_id FROM clinics')->fetchAll();
        $u=$pdo->prepare('UPDATE clinics SET fiscal_mode=?,fiscal_system_code=?,fiscal_software_id=? WHERE id=?');
        foreach($rows as $row){
            $country=valid_country_code((string)($row['country_code']??'OTHER'));
            $profile=fiscal_profile_for_country($country);
            $mode=(string)($row['fiscal_mode']??'off');
            if($country==='ES' && in_array((string)($row['verifactu_mode']??'off'),['prepare','verifactu'],true) && $mode==='off') $mode='prepare';
            if(!in_array($mode,['off','prepare'],true)) $mode='off';
            $software=trim((string)($row['fiscal_software_id']??''));
            if($software==='' && $country==='ES') $software=trim((string)($row['verifactu_software_id']??''));
            if($software==='') $software='CLINIVEXA-'.str_pad((string)$row['id'],6,'0',STR_PAD_LEFT);
            $u->execute([$mode,(string)$profile['code'],$software,(int)$row['id']]);
        }
        $now=date('Y-m-d H:i:s');
        $set=$pdo->prepare('INSERT INTO saas_settings(setting_key,setting_value,updated_at) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=VALUES(updated_at)');
        $set->execute([$marker,'1',$now]);
    }catch(Throwable $e){
        error_log('Clinivexa country fiscal hub migration failed: '.$e->getMessage());
    }
}


function fiscal_connection_encryption_key(): string {
    static $key = null;
    if ($key !== null) return $key;
    $material = @file_get_contents('/etc/clinivexa/fiscal_encryption.key');
    $material = is_string($material) ? trim($material) : '';
    if (!preg_match('/\A[a-f0-9]{64}\z/i', $material)) {
        throw new RuntimeException('Fiscal encryption key is missing or invalid.');
    }
    $key = hash('sha256', $material, true);
    return $key;
}

function fiscal_connection_encrypt(string $plain): string {
    if ($plain === '') return '';
    $nonce = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', fiscal_connection_encryption_key(), OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
    if ($cipher === false) throw new RuntimeException('Could not encrypt fiscal credentials.');
    return 'v2:'.base64_encode($nonce.$tag.$cipher);
}

function fiscal_connection_decrypt(?string $encoded): string {
    if (!$encoded) return '';
    if (str_starts_with($encoded, 'v2:')) {
        $raw = base64_decode(substr($encoded, 3), true);
        if ($raw === false || strlen($raw) < 29) return '';
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', fiscal_connection_encryption_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), '');
        return is_string($plain) ? $plain : '';
    }

    // Legacy AES-CBC reader; successful legacy reads are upgraded on first access.
    global $config;
    $raw = base64_decode($encoded, true);
    if ($raw === false || strlen($raw) < 17) return '';
    $iv = substr($raw, 0, 16);
    $cipher = substr($raw, 16);
    $key = hash('sha256', (string)($config['db_name'] ?? '').'|'.(string)($config['db_user'] ?? '').'|'.(string)($config['app_url'] ?? '').'|'.(string)($config['session_name'] ?? 'clinivexa_session'), true);
    $plain = openssl_decrypt($cipher, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
    return is_string($plain) ? $plain : '';
}

function apply_fiscal_connection_hub_2026_09(PDO $pdo): void {
    $marker='fiscal_connection_hub_2026_09_14_v1';
    try{
        $q=$pdo->prepare('SELECT setting_value FROM saas_settings WHERE setting_key=? LIMIT 1');
        $q->execute([$marker]);
        if($q->fetchColumn()!==false) return;
        $pdo->exec("CREATE TABLE IF NOT EXISTS clinic_fiscal_connections (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            clinic_id INT UNSIGNED NOT NULL,
            country_code VARCHAR(8) NOT NULL,
            provider_code VARCHAR(80) NOT NULL,
            provider_name VARCHAR(190) NOT NULL,
            environment_mode VARCHAR(20) NOT NULL DEFAULT 'sandbox',
            sender_id VARCHAR(120) NULL,
            endpoint_url VARCHAR(255) NULL,
            credentials_encrypted LONGTEXT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'not_configured',
            status_message VARCHAR(255) NULL,
            tested_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uniq_fiscal_connection_clinic (clinic_id),
            KEY idx_fiscal_connection_country (country_code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $now=date('Y-m-d H:i:s');
        $set=$pdo->prepare('INSERT INTO saas_settings(setting_key,setting_value,updated_at) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=VALUES(updated_at)');
        $set->execute([$marker,'1',$now]);
    }catch(Throwable $e){
        error_log('Clinivexa fiscal connection migration failed: '.$e->getMessage());
    }
}


function apply_accounting_tax_center_2026_09(PDO $pdo): void {
    $marker='accounting_tax_center_2026_09_14_v1';
    try{
        $q=$pdo->prepare('SELECT setting_value FROM saas_settings WHERE setting_key=? LIMIT 1');
        $q->execute([$marker]);
        if($q->fetchColumn()!==false) return;
        if(!db_column_exists($pdo,'clinics','fiscal_invoicing_enabled')) $pdo->exec("ALTER TABLE clinics ADD COLUMN fiscal_invoicing_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER fiscal_mode");
        if(!db_column_exists($pdo,'sales','fiscal_invoice_requested')) $pdo->exec("ALTER TABLE sales ADD COLUMN fiscal_invoice_requested TINYINT(1) NOT NULL DEFAULT 0 AFTER status");
        if(!db_column_exists($pdo,'sales','fiscal_status')) $pdo->exec("ALTER TABLE sales ADD COLUMN fiscal_status VARCHAR(40) NULL AFTER fiscal_invoice_requested");
        $pdo->exec("CREATE TABLE IF NOT EXISTS accounting_expenses (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            clinic_id INT UNSIGNED NOT NULL,
            expense_date DATE NOT NULL,
            vendor VARCHAR(190) NOT NULL,
            category VARCHAR(120) NULL,
            description VARCHAR(255) NULL,
            amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            tax_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            currency CHAR(3) NOT NULL,
            payment_method VARCHAR(40) NULL,
            reference VARCHAR(190) NULL,
            document_original_name VARCHAR(255) NULL,
            document_stored_name VARCHAR(255) NULL,
            document_mime VARCHAR(100) NULL,
            file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            KEY idx_accounting_expenses_clinic_date(clinic_id,expense_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS accounting_settings (
            clinic_id INT UNSIGNED NOT NULL PRIMARY KEY,
            accountant_name VARCHAR(190) NULL,
            accountant_email VARCHAR(190) NULL,
            updated_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS accounting_packages (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            clinic_id INT UNSIGNED NOT NULL,
            token CHAR(64) NOT NULL UNIQUE,
            date_from DATE NOT NULL,
            date_to DATE NOT NULL,
            accountant_email VARCHAR(190) NOT NULL,
            expires_at DATETIME NOT NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            downloaded_at DATETIME NULL,
            KEY idx_accounting_package_clinic(clinic_id,created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("UPDATE clinics SET fiscal_invoicing_enabled=1 WHERE fiscal_mode='prepare' AND fiscal_invoicing_enabled=0");
        // Invoice numbering is now country-derived across the clinic. This is an internal
        // Clinivexa prefix (MX, ES, CA, US, etc.), not a government-mandated fiscal code.
        $pdo->exec("UPDATE clinics SET invoice_prefix=CASE WHEN country_code IS NULL OR country_code='' OR country_code='OTHER' THEN 'INV' ELSE UPPER(country_code) END");
        if(db_table_exists($pdo,'locations')) $pdo->exec("UPDATE locations SET invoice_prefix=CASE WHEN country IS NULL OR country='' OR country='OTHER' THEN 'INV' ELSE UPPER(country) END");
        $now=date('Y-m-d H:i:s');
        $set=$pdo->prepare('INSERT INTO saas_settings(setting_key,setting_value,updated_at) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=VALUES(updated_at)');
        $set->execute([$marker,'1',$now]);
    }catch(Throwable $e){
        error_log('Clinivexa accounting/tax migration failed: '.$e->getMessage());
    }
}

function clinic_fiscal_invoicing_enabled(?array $clinic=null): bool {
    $clinic=$clinic?:current_clinic();
    return $clinic ? (bool)($clinic['fiscal_invoicing_enabled'] ?? false) : false;
}

function accounting_settings(PDO $pdo,int $clinicId): array {
    try{$q=$pdo->prepare('SELECT * FROM accounting_settings WHERE clinic_id=? LIMIT 1');$q->execute([$clinicId]);return $q->fetch()?:[];}catch(Throwable $e){return [];}
}

function accounting_package_lookup(PDO $pdo,string $token): array {
    if($token===''||strlen($token)<32) return [];
    try{$q=$pdo->prepare('SELECT ap.*,c.name clinic_name,c.country_code,c.currency,c.tax_label,c.tax_number,c.locale clinic_locale FROM accounting_packages ap JOIN clinics c ON c.id=ap.clinic_id WHERE ap.token=? AND ap.expires_at>=NOW() LIMIT 1');$q->execute([$token]);return $q->fetch()?:[];}catch(Throwable $e){return [];}
}

function send_accounting_package_email(PDO $pdo,int $packageId): string {
    try{
        $q=$pdo->prepare('SELECT ap.*,c.name clinic_name,c.locale clinic_locale FROM accounting_packages ap JOIN clinics c ON c.id=ap.clinic_id WHERE ap.id=? LIMIT 1');$q->execute([$packageId]);$r=$q->fetch();
        if(!$r||!filter_var((string)$r['accountant_email'],FILTER_VALIDATE_EMAIL)) return 'failed';
        $lang=valid_locale((string)($r['clinic_locale']??'en'));
        $url=app_base_url().'/index.php?page=accounting_package&token='.rawurlencode((string)$r['token']).'&lang='.rawurlencode($lang);
        $packageLabel=translate_plain_text('Accounting package',$lang);$periodLabel=translate_plain_text('Period',$lang);$openLabel=translate_plain_text('Open secure accounting package',$lang);
        $subject=(string)$r['clinic_name'].' · '.$packageLabel.' '.(string)$r['date_from'].' → '.(string)$r['date_to'];
        $body='<p style="font-size:16px;line-height:1.7;color:#414a5c">'.htmlspecialchars((string)$r['clinic_name'],ENT_QUOTES,'UTF-8').' '.htmlspecialchars(translate_plain_text('shared an accounting package with you.',$lang),ENT_QUOTES,'UTF-8').'</p>'
            .'<div style="background:#f8f8fc;border:1px solid #e8eaf2;padding:18px 20px;border-radius:14px;margin:22px 0"><strong>'.htmlspecialchars($periodLabel,ENT_QUOTES,'UTF-8').'</strong><div style="margin-top:6px">'.htmlspecialchars((string)$r['date_from'],ENT_QUOTES,'UTF-8').' → '.htmlspecialchars((string)$r['date_to'],ENT_QUOTES,'UTF-8').'</div></div>'
            .'<p style="margin:28px 0"><a href="'.htmlspecialchars($url,ENT_QUOTES,'UTF-8').'" style="display:inline-block;background:#5b3df5;color:#fff;text-decoration:none;padding:14px 22px;border-radius:10px;font-weight:700">'.htmlspecialchars($openLabel,ENT_QUOTES,'UTF-8').'</a></p>'
            .'<p style="font-size:13px;color:#777;line-height:1.7">'.htmlspecialchars(translate_plain_text('The secure package includes income exports, expense exports, invoice views and uploaded expense documents for the selected period. The link expires automatically.',$lang),ENT_QUOTES,'UTF-8').'</p>';
        $html=clinivexa_email_shell($packageLabel,$body,translate_plain_text('Secure accounting documents are ready.',$lang),'billing');
        return send_or_queue_transactional_email($pdo,(string)$r['accountant_email'],$subject,$html,'','accounting-package:'.$packageId,(int)$r['clinic_id']);
    }catch(Throwable $e){email_log('Accounting package email failed',['package_id'=>$packageId,'error'=>$e->getMessage()],true);return 'failed';}
}

function fiscal_provider_catalog(): array {
    return [
        'default' => [
            ['code'=>'custom_api','name'=>'Custom provider API','hint'=>'Use this when the clinic already has its own approved provider or integration partner.','fields'=>['account_label','api_key','api_secret','endpoint_url']],
            ['code'=>'manual_profile','name'=>'Manual fiscal profile only','hint'=>'Save the fiscal profile now and connect a provider later.','fields'=>[]],
        ],
        'MX' => [
            ['code'=>'pac_generic','name'=>'PAC / invoicing provider','hint'=>'Use the clinic’s own PAC account. SAT provides the RFC and tax certificates; the PAC provides the integration credentials used here.','fields'=>['provider_company','account_label','api_key','api_secret']],
            ['code'=>'custom_api','name'=>'Custom PAC / API · Advanced','hint'=>'For a PAC or middleware with custom API details. Only use the fields supplied by that provider.','fields'=>['provider_company','account_label','api_key','api_secret','endpoint_url']],
            ['code'=>'manual_profile','name'=>'Manual fiscal profile · No live connection','hint'=>'Keep the Mexican fiscal profile in Clinivexa without connecting a PAC yet.','fields'=>[]],
        ],
        'ES' => [
            ['code'=>'verifactu_provider','name'=>'VERI*FACTU software provider','hint'=>'Use the clinic’s own Spain fiscal software or certified connector.','fields'=>['account_label','api_key','api_secret','software_id','endpoint_url']],
            ['code'=>'custom_api','name'=>'Custom SIF / API','hint'=>'For a custom Spain connector or intermediary.','fields'=>['account_label','api_key','api_secret','endpoint_url']],
            ['code'=>'manual_profile','name'=>'Manual profile only','hint'=>'Keep the tax profile configured without provider transport yet.','fields'=>[]],
        ],
        'IT' => [
            ['code'=>'sdi_provider','name'=>'SdI / FatturaPA provider','hint'=>'Connect the clinic’s own Italian e-invoicing intermediary.','fields'=>['account_label','api_key','api_secret','sender_id','endpoint_url']],
            ['code'=>'manual_profile','name'=>'Manual profile only','hint'=>'Save the Italian fiscal profile now and connect an intermediary later.','fields'=>[]],
        ],
        'PL' => [
            ['code'=>'ksef_provider','name'=>'KSeF connector','hint'=>'For the clinic’s KSeF-integrated provider or middleware.','fields'=>['account_label','api_key','api_secret','sender_id','endpoint_url']],
            ['code'=>'manual_profile','name'=>'Manual profile only','hint'=>'Save the KSeF profile first and connect later.','fields'=>[]],
        ],
        'SA' => [
            ['code'=>'zatca_provider','name'=>'ZATCA / FATOORA provider','hint'=>'Use the clinic’s own approved Phase 2 integration provider.','fields'=>['account_label','api_key','api_secret','software_id','endpoint_url']],
            ['code'=>'manual_profile','name'=>'Manual profile only','hint'=>'Prepare the FATOORA profile now and connect later.','fields'=>[]],
        ],
        'AU' => [
            ['code'=>'peppol_access_point','name'=>'Peppol access point','hint'=>'For Australian Peppol eInvoicing through the clinic’s own access point.','fields'=>['account_label','api_key','api_secret','sender_id','endpoint_url']],
            ['code'=>'manual_profile','name'=>'Manual profile only','hint'=>'Save the Australian profile without access-point credentials yet.','fields'=>[]],
        ],
        'NZ' => [
            ['code'=>'peppol_access_point','name'=>'Peppol access point','hint'=>'For New Zealand Peppol access point connections.','fields'=>['account_label','api_key','api_secret','sender_id','endpoint_url']],
            ['code'=>'manual_profile','name'=>'Manual profile only','hint'=>'Save the New Zealand profile without transport credentials yet.','fields'=>[]],
        ],
        'SG' => [
            ['code'=>'peppol_access_point','name'=>'Peppol access point','hint'=>'Connect the clinic’s own Peppol access point.','fields'=>['account_label','api_key','api_secret','sender_id','endpoint_url']],
            ['code'=>'manual_profile','name'=>'Manual profile only','hint'=>'Save the Singapore profile first and connect later.','fields'=>[]],
        ],
        'BE' => [
            ['code'=>'peppol_access_point','name'=>'Peppol access point','hint'=>'Use the clinic’s Belgian Peppol access point.','fields'=>['account_label','api_key','api_secret','sender_id','endpoint_url']],
            ['code'=>'manual_profile','name'=>'Manual profile only','hint'=>'Save the Belgian profile and connect later.','fields'=>[]],
        ],
        'NL' => [
            ['code'=>'peppol_access_point','name'=>'Peppol access point','hint'=>'Use the clinic’s Dutch e-invoicing access point.','fields'=>['account_label','api_key','api_secret','sender_id','endpoint_url']],
            ['code'=>'manual_profile','name'=>'Manual profile only','hint'=>'Save the Dutch profile without transport credentials yet.','fields'=>[]],
        ],
        'DE' => [
            ['code'=>'xrechnung_provider','name'=>'XRechnung / e-invoicing provider','hint'=>'For a German e-invoicing provider or intermediary.','fields'=>['account_label','api_key','api_secret','sender_id','endpoint_url']],
            ['code'=>'manual_profile','name'=>'Manual profile only','hint'=>'Save the German profile first and connect later.','fields'=>[]],
        ],
        'FR' => [
            ['code'=>'ppf_pdp_provider','name'=>'PDP / e-invoicing provider','hint'=>'For France’s provider-led e-invoicing preparation.','fields'=>['account_label','api_key','api_secret','sender_id','endpoint_url']],
            ['code'=>'manual_profile','name'=>'Manual profile only','hint'=>'Save the French profile first and connect later.','fields'=>[]],
        ],
        'CL' => [
            ['code'=>'dte_provider','name'=>'DTE provider','hint'=>'For the clinic’s own Chilean DTE provider or middleware.','fields'=>['account_label','api_key','api_secret','software_id','endpoint_url']],
            ['code'=>'manual_profile','name'=>'Manual profile only','hint'=>'Save the Chilean profile first and connect later.','fields'=>[]],
        ],
        'CO' => [
            ['code'=>'dian_provider','name'=>'DIAN provider','hint'=>'For the clinic’s own Colombian e-invoicing provider.','fields'=>['account_label','api_key','api_secret','software_id','endpoint_url']],
            ['code'=>'manual_profile','name'=>'Manual profile only','hint'=>'Save the Colombian profile first and connect later.','fields'=>[]],
        ],
        'BR' => [
            ['code'=>'nfse_provider','name'=>'NFS-e provider','hint'=>'Use the clinic’s municipal NFSe connector or middleware.','fields'=>['account_label','api_key','api_secret','software_id','endpoint_url']],
            ['code'=>'manual_profile','name'=>'Manual profile only','hint'=>'Save the Brazilian profile first and connect later.','fields'=>[]],
        ],
    ];
}

function fiscal_provider_options_for_country(string $countryCode): array {
    $catalog=fiscal_provider_catalog();
    $countryCode=strtoupper($countryCode);
    return $catalog[$countryCode] ?? $catalog['default'];
}

function fiscal_provider_definition(string $countryCode,string $providerCode): ?array {
    foreach(fiscal_provider_options_for_country($countryCode) as $option){
        if((string)($option['code'] ?? '') === $providerCode) return $option;
    }
    return null;
}

function clinic_fiscal_connection(PDO $pdo,int $clinicId): array {
    if(!db_table_exists($pdo,'clinic_fiscal_connections')) return [];
    try{$q=$pdo->prepare('SELECT * FROM clinic_fiscal_connections WHERE clinic_id=? LIMIT 1');$q->execute([$clinicId]);$row=$q->fetch()?:[];}catch(Throwable $e){$row=[];}
    if(!$row) return [];
    $payload=[];
    $encoded=(string)($row['credentials_encrypted'] ?? '');
    if($encoded!==''){
        $json=fiscal_connection_decrypt($encoded);
        $decoded=json_decode($json,true);
        if(is_array($decoded)){
            $payload=$decoded;
            if(!str_starts_with($encoded,'v2:')){
                try{
                    $migrated=fiscal_connection_encrypt($json);
                    $update=$pdo->prepare('UPDATE clinic_fiscal_connections SET credentials_encrypted=?,updated_at=? WHERE clinic_id=? AND credentials_encrypted=?');
                    $update->execute([$migrated,date('Y-m-d H:i:s'),$clinicId,$encoded]);
                }catch(Throwable $e){error_log('Fiscal credential migration failed for clinic '.$clinicId.': '.$e->getMessage());}
            }
        }
    }
    $row['credentials']=$payload;
    return $row;
}

function clinic_fiscal_connection_summary(array $connection,string $countryCode=''): array {
    $requestedCountry=$countryCode!==''?valid_country_code($countryCode):valid_country_code((string)($connection['country_code'] ?? 'OTHER'));
    $storedCountry=valid_country_code((string)($connection['country_code'] ?? 'OTHER'));
    if(!$connection || ($countryCode!=='' && $storedCountry!==$requestedCountry)){
        return ['provider_label'=>'Not configured','provider_code'=>'','environment'=>'sandbox','configured_fields'=>0,'expected_fields'=>0,'status'=>'not_configured','message'=>$connection?'The clinic country changed. Configure a fiscal provider for the new country.':'','tested_at'=>''];
    }
    $providerCode=(string)($connection['provider_code'] ?? '');
    $provider=fiscal_provider_definition($requestedCountry,$providerCode);
    if(!$provider){
        return ['provider_label'=>'Not configured','provider_code'=>'','environment'=>(string)($connection['environment_mode'] ?? 'sandbox'),'configured_fields'=>0,'expected_fields'=>0,'status'=>'not_configured','message'=>'Choose a provider supported by the clinic country.','tested_at'=>''];
    }
    $label=(string)($connection['provider_name'] ?? ($provider['name'] ?? 'Not configured'));
    $fields=(array)($provider['fields'] ?? []);
    $credentials=(array)($connection['credentials'] ?? []);
    $configured=0;
    foreach($fields as $field){ if(trim((string)($credentials[$field] ?? ''))!=='') $configured++; }
    return [
        'provider_label'=>$label,
        'provider_code'=>$providerCode,
        'environment'=>(string)($connection['environment_mode'] ?? 'sandbox'),
        'configured_fields'=>$configured,
        'expected_fields'=>count($fields),
        'status'=>(string)($connection['status'] ?? 'not_configured'),
        'message'=>(string)($connection['status_message'] ?? ''),
        'tested_at'=>(string)($connection['tested_at'] ?? ''),
    ];
}

function save_clinic_fiscal_connection(PDO $pdo,int $clinicId,array $input,string $countryCode): void {
    $providerCode=(string)($input['provider_code'] ?? 'manual_profile');
    $provider=fiscal_provider_definition($countryCode,$providerCode);
    if(!$provider) throw new RuntimeException('Choose a valid fiscal provider option.');
    $fields=['provider_company','account_label','api_key','api_secret','username','password','software_id','sender_id','endpoint_url'];
    $credentials=[];
    $existing=clinic_fiscal_connection($pdo,$clinicId);
    $sameCountry=$existing && valid_country_code((string)($existing['country_code'] ?? 'OTHER'))===valid_country_code($countryCode);
    $existingCreds=$sameCountry?(array)($existing['credentials'] ?? []):[];
    foreach($fields as $field){
        $value=trim((string)($input[$field] ?? ''));
        if($value==='' && in_array($field,['api_key','api_secret','password'],true) && !empty($existingCreds[$field])) $value=(string)$existingCreds[$field];
        $credentials[$field]=$value;
    }
    if($credentials['software_id']==='') $credentials['software_id']='CLINIVEXA-'.str_pad((string)$clinicId,6,'0',STR_PAD_LEFT);
    $required=(array)($provider['fields'] ?? []);
    $missing=[];
    foreach($required as $field){ if(trim((string)($credentials[$field] ?? ''))==='') $missing[]=$field; }
    $environment=(($input['environment_mode']??'sandbox')==='production') ? 'production' : 'sandbox';
    $status=$missing ? 'incomplete' : ($providerCode==='manual_profile' ? 'manual' : 'ready_for_testing');
    $message=$providerCode==='manual_profile' ? 'Fiscal profile saved without provider credentials.' : ($missing ? 'Complete the remaining provider fields to finish setup.' : 'Credentials saved. Run Test setup to validate the clinic-owned connection profile.');
    $payload=json_encode($credentials,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    $encrypted=fiscal_connection_encrypt($payload ?: '{}');
    $now=date('Y-m-d H:i:s');
    if($existing){
        $pdo->prepare('UPDATE clinic_fiscal_connections SET country_code=?,provider_code=?,provider_name=?,environment_mode=?,sender_id=?,endpoint_url=?,credentials_encrypted=?,status=?,status_message=?,updated_at=? WHERE clinic_id=?')->execute([
            $countryCode,(string)$provider['code'],substr((trim((string)($credentials['provider_company']??''))!==''?(string)$credentials['provider_company']:(string)$provider['name']),0,190),$environment,substr((string)($credentials['sender_id'] ?? ''),0,120),substr((string)($credentials['endpoint_url'] ?? ''),0,255),$encrypted,$status,$message,$now,$clinicId
        ]);
    }else{
        $pdo->prepare('INSERT INTO clinic_fiscal_connections(clinic_id,country_code,provider_code,provider_name,environment_mode,sender_id,endpoint_url,credentials_encrypted,status,status_message,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)')->execute([
            $clinicId,$countryCode,(string)$provider['code'],substr((trim((string)($credentials['provider_company']??''))!==''?(string)$credentials['provider_company']:(string)$provider['name']),0,190),$environment,substr((string)($credentials['sender_id'] ?? ''),0,120),substr((string)($credentials['endpoint_url'] ?? ''),0,255),$encrypted,$status,$message,$now,$now
        ]);
    }
    try{
        $pdo->prepare('UPDATE clinics SET fiscal_provider=?, fiscal_software_id=?, updated_at=? WHERE id=?')->execute([substr((trim((string)($credentials['provider_company']??''))!==''?(string)$credentials['provider_company']:(string)$provider['name']),0,190),substr((string)$credentials['software_id'],0,80),$now,$clinicId]);
    }catch(Throwable $e){}
}

function test_clinic_fiscal_connection(PDO $pdo,int $clinicId): array {
    $connection=clinic_fiscal_connection($pdo,$clinicId);
    if(!$connection) throw new RuntimeException('Save the fiscal provider profile first.');
    $country=(string)($connection['country_code'] ?? 'OTHER');
    $provider=fiscal_provider_definition($country,(string)($connection['provider_code'] ?? ''));
    if(!$provider) throw new RuntimeException('Fiscal provider configuration is invalid.');
    $credentials=(array)($connection['credentials'] ?? []);
    $missing=[];
    foreach((array)($provider['fields'] ?? []) as $field){ if(trim((string)($credentials[$field] ?? ''))==='') $missing[]=$field; }
    $status=$missing ? 'incomplete' : ((string)($connection['provider_code'] ?? '')==='manual_profile' ? 'manual' : 'validated_locally');
    $message=$missing ? 'Missing fields: '.implode(', ',$missing).'.' : (((string)($connection['provider_code'] ?? '')==='manual_profile') ? 'Manual fiscal profile only. No provider credentials are expected.' : 'Setup validated locally. Clinic-owned credentials are stored and ready for a real provider connector. No invoice was transmitted.');
    $pdo->prepare('UPDATE clinic_fiscal_connections SET status=?,status_message=?,tested_at=?,updated_at=? WHERE clinic_id=?')->execute([$status,$message,date('Y-m-d H:i:s'),date('Y-m-d H:i:s'),$clinicId]);
    return ['status'=>$status,'message'=>$message];
}

function clinic_fiscal_mode(?array $clinic=null): string {
    $clinic=$clinic?:current_clinic();
    if(!$clinic) return 'off';
    $mode=(string)($clinic['fiscal_mode']??'off');
    if($mode==='off' && strtoupper((string)($clinic['country_code']??''))==='ES' && in_array((string)($clinic['verifactu_mode']??'off'),['prepare','verifactu'],true)) $mode='prepare';
    return in_array($mode,['off','prepare'],true)?$mode:'off';
}

// Backwards-compatible helper used by older Spain-specific code/integrations.
function clinic_verifactu_mode(?array $clinic=null): string {
    $clinic=$clinic?:current_clinic();
    if(!$clinic || strtoupper((string)($clinic['country_code']??''))!=='ES') return 'off';
    return clinic_fiscal_mode($clinic);
}

/**
 * Creates an immutable country-aware fiscal readiness snapshot for an invoice.
 * This record is intentionally local-only. It is NOT certification, clearance,
 * signing or transmission to a tax authority, PAC, access point or provider.
 */
function allocate_checkout_discount(array $items,float $discount): array {
    if(!is_finite($discount)||$discount<0)throw new InvalidArgumentException('Discount must be a non-negative amount.');
    $discount=round($discount,2);$bases=[];$subtotal=0.0;
    foreach($items as $item){
        $key=array_key_exists('subtotal',$item)?'subtotal':'line_subtotal';
        $base=round((float)($item[$key]??0),2);
        if(!is_finite($base)||$base<0)throw new InvalidArgumentException('Invalid invoice line subtotal.');
        $bases[]=$base;$subtotal=round($subtotal+$base,2);
    }
    if($discount>$subtotal+0.001)throw new RuntimeException('Discount cannot exceed the pre-tax subtotal.');
    $remaining=$discount;$allocations=[];
    foreach($bases as $i=>$base){
        $share=($i===count($bases)-1)?$remaining:($subtotal>0?round($discount*$base/$subtotal,2):0.0);
        $share=round(min($base,$remaining,max(0,$share)),2);
        $allocations[$i]=$share;$remaining=round($remaining-$share,2);
    }
    if($remaining>0.001){
        for($i=count($bases)-1;$i>=0&&$remaining>0.001;$i--){
            $extra=round(min($remaining,max(0,$bases[$i]-$allocations[$i])),2);
            $allocations[$i]=round($allocations[$i]+$extra,2);
            $remaining=round($remaining-$extra,2);
        }
    }
    if($remaining>0.001)throw new RuntimeException('Could not allocate the invoice discount.');
    foreach($items as $i=>&$item){
        $item['discount_allocated']=$allocations[$i]??0.0;
        $item['taxable_base_after_discount']=round($bases[$i]-($allocations[$i]??0.0),2);
    }
    unset($item);
    return $items;
}

function prepare_fiscal_readiness_record(PDO $pdo,int $clinicId,int $saleId): int {
    $cq=$pdo->prepare('SELECT id,name,country_code,tax_number,fiscal_mode,fiscal_system_code,fiscal_provider,fiscal_software_id,verifactu_mode,verifactu_software_id FROM clinics WHERE id=? LIMIT 1');
    $cq->execute([$clinicId]);$clinic=$cq->fetch();
    if(!$clinic) throw new RuntimeException('Clinic not found.');
    $country=valid_country_code((string)($clinic['country_code']??'OTHER'));
    $profile=fiscal_profile_for_country($country);
    $mode=clinic_fiscal_mode($clinic);
    if($mode!=='prepare') throw new RuntimeException('Country fiscal preparation is not enabled for this clinic.');
    if(trim((string)$clinic['tax_number'])==='') throw new RuntimeException('Add the clinic '.$profile['tax_id_label'].' before preparing fiscal records.');
    $q=$pdo->prepare("SELECT s.*,CONCAT(p.first_name,' ',p.last_name) patient_name,p.identity_document_type,p.identity_document_number FROM sales s JOIN patients p ON p.id=s.patient_id AND p.clinic_id=s.clinic_id WHERE s.id=? AND s.clinic_id=? LIMIT 1");
    $q->execute([$saleId,$clinicId]);$sale=$q->fetch();if(!$sale)throw new RuntimeException('Invoice not found.');
    $regime=fiscal_profile_regime($country);
    $existing=$pdo->prepare("SELECT id FROM fiscal_invoice_records WHERE sale_id=? AND regime=? AND record_type='alta' LIMIT 1");$existing->execute([$saleId,$regime]);$existingId=(int)$existing->fetchColumn();if($existingId>0)return $existingId;
    $iq=$pdo->prepare('SELECT description,quantity,unit_price,tax_rate,line_subtotal,line_tax,line_total FROM sale_items WHERE sale_id=? ORDER BY id');$iq->execute([$saleId]);$items=allocate_checkout_discount($iq->fetchAll(),(float)$sale['discount_total']);
    $prev=$pdo->prepare("SELECT invoice_number,record_hash FROM fiscal_invoice_records WHERE clinic_id=? AND regime=? ORDER BY id DESC LIMIT 1");$prev->execute([$clinicId,$regime]);$previous=$prev->fetch()?:[];
    $software=trim((string)($clinic['fiscal_software_id']??''));if($software==='')$software=trim((string)($clinic['verifactu_software_id']??''));if($software==='')$software='CLINIVEXA-'.str_pad((string)$clinicId,6,'0',STR_PAD_LEFT);
    $generatedAt=date('Y-m-d\\TH:i:sP');
    $payload=[
        'readiness_record'=>true,
        'schema_status'=>'local-readiness-only',
        'record_type'=>'invoice',
        'country'=>['code'=>$country,'name'=>(string)$profile['country_name'],'profile_code'=>(string)$profile['code'],'system'=>(string)$profile['system'],'authority'=>(string)$profile['authority'],'transport'=>(string)$profile['transport']],
        'issuer'=>['name'=>(string)$clinic['name'],'tax_id_label'=>(string)$profile['tax_id_label'],'tax_id'=>(string)$clinic['tax_number']],
        'recipient'=>['name'=>(string)$sale['patient_name'],'id_type'=>(string)($sale['identity_document_type']??''),'id_number'=>(string)($sale['identity_document_number']??'')],
        'invoice'=>['number'=>(string)$sale['invoice_number'],'issued_at'=>(string)$sale['created_at'],'currency'=>(string)$sale['currency'],'subtotal'=>(string)$sale['subtotal'],'tax_total'=>(string)$sale['tax_total'],'discount_total'=>(string)$sale['discount_total'],'total'=>(string)$sale['total']],
        'items'=>$items,
        'previous_record'=>['invoice_number'=>(string)($previous['invoice_number']??''),'hash'=>(string)($previous['record_hash']??'')],
        'provider'=>['name'=>(string)($clinic['fiscal_provider']??'')],
        'software'=>['name'=>'Clinivexa','version'=>'2026.09','installation_id'=>$software],
        'generated_at'=>$generatedAt,
        'transmission'=>['status'=>'not_sent','note'=>'Local readiness artifact only'],
    ];
    $json=json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION);if($json===false)throw new RuntimeException('Could not serialize the fiscal record.');
    // Internal tamper-evident chain. Country-authority official signatures/hashes stay separate.
    $hash=hash('sha256',(string)($previous['record_hash']??'').'|'.$json);
    $pdo->prepare("INSERT INTO fiscal_invoice_records(clinic_id,sale_id,regime,record_type,invoice_number,payload_json,previous_hash,record_hash,status,created_at) VALUES(?,?,?,?,?,?,?,?, 'prepared',?)")->execute([$clinicId,$saleId,$regime,'alta',(string)$sale['invoice_number'],$json,(string)($previous['record_hash']??'')?:null,$hash,date('Y-m-d H:i:s')]);
    return (int)$pdo->lastInsertId();
}

// Backwards-compatible function name used by the previous Spain-only release.
function prepare_verifactu_readiness_record(PDO $pdo,int $clinicId,int $saleId): int {
    return prepare_fiscal_readiness_record($pdo,$clinicId,$saleId);
}

/**
 * Patient self-service migration: secure appointment management links and reminder delivery logs.
 * Idempotent and safe for existing installations. Configuration files are not modified.
 */
function apply_clinic_calendar_feed_2026_11(PDO $pdo): void {
    $marker='clinic_calendar_feed_2026_11_v1';
    $q=$pdo->prepare('SELECT setting_value FROM saas_settings WHERE setting_key=? LIMIT 1');
    $q->execute([$marker]);
    if($q->fetchColumn()!==false)return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS clinic_calendar_feeds (
        clinic_id INT UNSIGNED NOT NULL PRIMARY KEY,
        token_hash CHAR(64) NOT NULL UNIQUE,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $now=date('Y-m-d H:i:s');
    $set=$pdo->prepare('INSERT INTO saas_settings(setting_key,setting_value,updated_at) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=VALUES(updated_at)');
    $set->execute([$marker,'1',$now]);
}

function apply_patient_self_service_2026_08(PDO $pdo): void {
    $marker='patient_self_service_2026_08_30_v1';
    try{
        $q=$pdo->prepare('SELECT setting_value FROM saas_settings WHERE setting_key=? LIMIT 1');
        $q->execute([$marker]);
        if($q->fetchColumn()!==false) return;
        $pdo->exec("CREATE TABLE IF NOT EXISTS appointment_manage_links (
            appointment_id INT UNSIGNED NOT NULL PRIMARY KEY,
            clinic_id INT UNSIGNED NOT NULL,
            token CHAR(64) NOT NULL UNIQUE,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            KEY idx_manage_clinic(clinic_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS appointment_reminder_log (
            appointment_id INT UNSIGNED NOT NULL,
            reminder_minutes INT NOT NULL,
            sent_at DATETIME NOT NULL,
            PRIMARY KEY(appointment_id,reminder_minutes),
            KEY idx_reminder_sent(sent_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $now=date('Y-m-d H:i:s');
        $set=$pdo->prepare('INSERT INTO saas_settings(setting_key,setting_value,updated_at) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=VALUES(updated_at)');
        $set->execute([$marker,'1',$now]);
    }catch(Throwable $e){
        error_log('Clinivexa patient self-service migration failed: '.$e->getMessage());
    }
}


/**
 * Clinivexa Patient Experience 2.0 migration.
 * Adds smart intake/forms, a secure patient portal, intelligent waitlist,
 * and richer public clinic/service/provider profiles. Idempotent and safe for upgrades.
 */
function apply_patient_experience_2026_08(PDO $pdo): void {
    $marker='patient_experience_2026_08_31_v1';
    try{
        $q=$pdo->prepare('SELECT setting_value FROM saas_settings WHERE setting_key=? LIMIT 1');
        $q->execute([$marker]);
        if($q->fetchColumn()!==false) return;
        foreach([
            ['clinics','description','TEXT NULL AFTER address'],
            ['clinics','website','VARCHAR(500) NULL AFTER description'],
            ['clinics','whatsapp','VARCHAR(60) NULL AFTER website'],
            ['clinics','booking_message','TEXT NULL AFTER whatsapp'],
            ['services','description','TEXT NULL AFTER category'],
            ['professionals','bio','TEXT NULL AFTER specialty'],
        ] as $column){
            if(!db_column_exists($pdo,$column[0],$column[1])) $pdo->exec('ALTER TABLE '.$column[0].' ADD COLUMN '.$column[1].' '.$column[2]);
        }
        $pdo->exec("CREATE TABLE IF NOT EXISTS form_templates (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            clinic_id INT UNSIGNED NOT NULL,
            name VARCHAR(190) NOT NULL,
            form_type VARCHAR(40) NOT NULL DEFAULT 'intake',
            description TEXT NULL,
            service_id INT UNSIGNED NULL,
            fields_json LONGTEXT NOT NULL,
            auto_send_on_booking TINYINT(1) NOT NULL DEFAULT 0,
            require_signature TINYINT(1) NOT NULL DEFAULT 0,
            completion_message VARCHAR(500) NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            KEY idx_form_templates_clinic(clinic_id,active),
            KEY idx_form_templates_service(clinic_id,service_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS form_requests (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            clinic_id INT UNSIGNED NOT NULL,
            template_id BIGINT UNSIGNED NOT NULL,
            patient_id INT UNSIGNED NOT NULL,
            appointment_id INT UNSIGNED NULL,
            token CHAR(64) NOT NULL UNIQUE,
            status VARCHAR(30) NOT NULL DEFAULT 'pending',
            sent_at DATETIME NULL,
            opened_at DATETIME NULL,
            completed_at DATETIME NULL,
            expires_at DATETIME NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY uq_form_request_appointment_template(appointment_id,template_id),
            KEY idx_form_requests_patient(clinic_id,patient_id,status),
            KEY idx_form_requests_appointment(appointment_id,status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS form_submissions (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            request_id BIGINT UNSIGNED NOT NULL UNIQUE,
            clinic_id INT UNSIGNED NOT NULL,
            patient_id INT UNSIGNED NOT NULL,
            responses_json LONGTEXT NOT NULL,
            signer_name VARCHAR(190) NULL,
            ip_address VARCHAR(45) NULL,
            user_agent VARCHAR(500) NULL,
            submitted_at DATETIME NOT NULL,
            KEY idx_form_submissions_patient(clinic_id,patient_id,submitted_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS patient_portal_links (
            patient_id INT UNSIGNED NOT NULL PRIMARY KEY,
            clinic_id INT UNSIGNED NOT NULL,
            token CHAR(64) NOT NULL UNIQUE,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            KEY idx_patient_portal_clinic(clinic_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS waitlist_entries (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            clinic_id INT UNSIGNED NOT NULL,
            patient_id INT UNSIGNED NULL,
            service_id INT UNSIGNED NOT NULL,
            location_id INT UNSIGNED NULL,
            professional_id INT UNSIGNED NULL,
            patient_name VARCHAR(190) NOT NULL,
            email VARCHAR(190) NULL,
            phone VARCHAR(60) NULL,
            preferred_language VARCHAR(10) NOT NULL DEFAULT 'en',
            date_from DATE NOT NULL,
            date_to DATE NOT NULL,
            time_preference VARCHAR(30) NOT NULL DEFAULT 'any',
            notes TEXT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'waiting',
            token CHAR(64) NOT NULL UNIQUE,
            notified_at DATETIME NULL,
            booked_appointment_id INT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            KEY idx_waitlist_match(clinic_id,service_id,location_id,status,date_from,date_to),
            KEY idx_waitlist_patient(clinic_id,patient_id,status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $now=date('Y-m-d H:i:s');
        $set=$pdo->prepare('INSERT INTO saas_settings(setting_key,setting_value,updated_at) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=VALUES(updated_at)');
        $set->execute([$marker,'1',$now]);
    }catch(Throwable $e){
        error_log('Clinivexa patient experience migration failed: '.$e->getMessage());
    }
}

function form_template_fields(array $template): array {
    $raw=json_decode((string)($template['fields_json']??'[]'),true);
    if(!is_array($raw)) return [];
    $allowed=['text','textarea','yes_no','select','checkbox','date','number','email','phone'];
    $out=[];
    foreach($raw as $i=>$field){
        if(!is_array($field)) continue;
        $label=trim((string)($field['label']??'')); if($label==='') continue;
        $type=(string)($field['type']??'text'); if(!in_array($type,$allowed,true))$type='text';
        $key=preg_replace('/[^a-z0-9_]/','',strtolower((string)($field['key']??'')));
        if($key==='')$key='field_'.($i+1);
        $options=array_values(array_filter(array_map('trim',(array)($field['options']??[])),fn($x)=>$x!==''));
        $out[]=['key'=>$key,'label'=>$label,'type'=>$type,'required'=>!empty($field['required']),'options'=>$options,'help'=>trim((string)($field['help']??''))];
    }
    return $out;
}
function validate_patient_form_answers(array $fields,array $submitted): array {
    $answers=[];$missing=[];$invalid=false;
    foreach($fields as $field){
        $key=(string)$field['key'];$type=(string)$field['type'];$raw=$submitted[$key]??'';
        if($type==='checkbox'){
            if($raw===''||$raw===null)$value=[];
            elseif(!is_array($raw)){$invalid=true;$value=[];}
            else{
                $value=[];
                foreach($raw as $item){
                    if(!is_scalar($item)){$invalid=true;continue;}
                    $item=trim((string)$item);
                    if($item===''||!in_array($item,$field['options'],true)){$invalid=true;continue;}
                    if(!in_array($item,$value,true))$value[]=$item;
                }
                if(count($value)>50)$invalid=true;
            }
            if($field['required']&&$value===[])$missing[]=$field['label'];
            $answers[$key]=$value;
            continue;
        }

        if(is_array($raw)||is_object($raw)){$invalid=true;$value='';}
        else $value=is_scalar($raw)?trim((string)$raw):'';

        $maxBytes=$type==='textarea'?10000:1000;
        if(strlen($value)>$maxBytes)$invalid=true;
        if($field['required']&&$value==='')$missing[]=$field['label'];

        if($value!==''){
            if($type==='yes_no'&&!in_array($value,['Yes','No'],true))$invalid=true;
            if($type==='select'&&!in_array($value,$field['options'],true))$invalid=true;
            if($type==='date'){
                $date=DateTime::createFromFormat('!Y-m-d',$value);
                if(!$date||$date->format('Y-m-d')!==$value)$invalid=true;
            }
            if($type==='email'&&!filter_var($value,FILTER_VALIDATE_EMAIL))$invalid=true;
        }
        $answers[$key]=$value;
    }
    return ['answers'=>$answers,'missing'=>$missing,'invalid'=>$invalid];
}

function patient_form_request_url(string $token,string $lang='en'): string {
    return app_base_url().'/index.php?page=form_fill&token='.rawurlencode($token).'&lang='.rawurlencode(valid_locale($lang));
}
function patient_form_request_lookup(PDO $pdo,string $token): ?array {
    $token=trim($token); if(!preg_match('/^[a-f0-9]{64}$/',$token))return null;
    try{
        $q=$pdo->prepare("SELECT fr.*,ft.name template_name,ft.form_type,ft.description template_description,ft.fields_json,ft.require_signature,ft.completion_message,ft.active template_active,p.first_name,p.last_name,p.email,p.phone,p.preferred_language,c.name clinic_name,c.phone clinic_phone,c.email clinic_email,c.website clinic_website,c.whatsapp clinic_whatsapp,c.description clinic_description,c.timezone clinic_timezone,s.name service_name,a.starts_at appointment_starts_at FROM form_requests fr JOIN form_templates ft ON ft.id=fr.template_id AND ft.clinic_id=fr.clinic_id JOIN patients p ON p.id=fr.patient_id AND p.clinic_id=fr.clinic_id JOIN clinics c ON c.id=fr.clinic_id LEFT JOIN appointments a ON a.id=fr.appointment_id AND a.clinic_id=fr.clinic_id LEFT JOIN services s ON s.id=ft.service_id AND s.clinic_id=ft.clinic_id WHERE fr.token=? LIMIT 1");
        $q->execute([$token]);$row=$q->fetch();return $row?:null;
    }catch(Throwable $e){return null;}
}
function patient_portal_token(PDO $pdo,int $patientId): string {
    if($patientId<1)return '';
    try{
        $q=$pdo->prepare('SELECT token FROM patient_portal_links WHERE patient_id=? LIMIT 1');$q->execute([$patientId]);$token=(string)($q->fetchColumn()?:'');if($token!=='')return $token;
        $q=$pdo->prepare('SELECT clinic_id FROM patients WHERE id=? LIMIT 1');$q->execute([$patientId]);$clinicId=(int)$q->fetchColumn();if($clinicId<1)return '';
        $token=bin2hex(random_bytes(32));$now=date('Y-m-d H:i:s');
        $pdo->prepare('INSERT INTO patient_portal_links(patient_id,clinic_id,token,created_at,updated_at) VALUES(?,?,?,?,?)')->execute([$patientId,$clinicId,$token,$now,$now]);return $token;
    }catch(Throwable $e){try{$q=$pdo->prepare('SELECT token FROM patient_portal_links WHERE patient_id=? LIMIT 1');$q->execute([$patientId]);return (string)($q->fetchColumn()?:'');}catch(Throwable $ignored){return '';}}
}
function patient_portal_url(PDO $pdo,int $patientId,string $lang='en'): string {
    $token=patient_portal_token($pdo,$patientId);return $token===''?'':app_base_url().'/index.php?page=patient_portal&token='.rawurlencode($token).'&lang='.rawurlencode(valid_locale($lang));
}
function patient_portal_lookup(PDO $pdo,string $token): ?array {
    $token=trim($token);if(!preg_match('/^[a-f0-9]{64}$/',$token))return null;
    try{$q=$pdo->prepare("SELECT ppl.token,p.*,c.name clinic_name,c.phone clinic_phone,c.email clinic_email,c.address clinic_address,c.website clinic_website,c.whatsapp clinic_whatsapp,c.description clinic_description,c.booking_message,c.timezone clinic_timezone,c.slug clinic_slug FROM patient_portal_links ppl JOIN patients p ON p.id=ppl.patient_id AND p.clinic_id=ppl.clinic_id JOIN clinics c ON c.id=ppl.clinic_id WHERE ppl.token=? AND c.status='active' LIMIT 1");$q->execute([$token]);$r=$q->fetch();return $r?:null;}catch(Throwable $e){return null;}
}
function patient_experience_mail_copy(string $lang): array {
    $copy=[
        'en'=>[
            'hello'=>'Hello %s,','portal_subject'=>'%s · Your secure patient portal','portal_intro'=>'Use your private portal to view appointments, complete forms, review packages and check invoice balances.','portal_button'=>'Open my patient portal','portal_private'=>'Keep this private link secure. It gives access to your patient self-service information for %s.','portal_title'=>'Your patient portal','portal_preheader'=>'Your secure patient portal is ready.','portal_text'=>'Your patient portal: %s',
            'form_intro'=>'%s asked you to complete %s.','form_button'=>'Complete secure form','form_private'=>'This is a private form link intended only for you.','form_title'=>'Form requested','form_preheader'=>'A secure form is ready for you.','form_text'=>'Complete form: %s',
            'wait_subject'=>'%s · An appointment may be available','wait_title'=>'An opening may be available','wait_intro'=>'An opening may now be available for %s. Availability is first-come, first-served.','wait_button'=>'Check available times','wait_preheader'=>'A requested appointment opening may be available.','wait_text'=>'Check availability: %s'
        ],
        'es'=>[
            'hello'=>'Hola %s,','portal_subject'=>'%s · Tu portal seguro del paciente','portal_intro'=>'Usa tu portal privado para ver citas, completar formularios, revisar paquetes y consultar saldos de facturas.','portal_button'=>'Abrir mi portal del paciente','portal_private'=>'Mantén este enlace privado y seguro. Da acceso a tu información de autoservicio del paciente para %s.','portal_title'=>'Tu portal del paciente','portal_preheader'=>'Tu portal seguro del paciente está listo.','portal_text'=>'Tu portal del paciente: %s',
            'form_intro'=>'%s te pidió completar %s.','form_button'=>'Completar formulario seguro','form_private'=>'Este es un enlace privado de formulario destinado únicamente a ti.','form_title'=>'Formulario solicitado','form_preheader'=>'Tienes un formulario seguro listo para completar.','form_text'=>'Completar formulario: %s',
            'wait_subject'=>'%s · Puede haber una cita disponible','wait_title'=>'Puede haber un espacio disponible','wait_intro'=>'Puede haberse liberado un espacio para %s. La disponibilidad se asigna por orden de llegada.','wait_button'=>'Ver horarios disponibles','wait_preheader'=>'Puede haber disponibilidad para la cita que solicitaste.','wait_text'=>'Ver disponibilidad: %s'
        ],
        'fr'=>[
            'hello'=>'Bonjour %s,','portal_subject'=>'%s · Votre portail patient sécurisé','portal_intro'=>'Utilisez votre portail privé pour voir vos rendez-vous, remplir vos formulaires, consulter vos forfaits et vérifier le solde de vos factures.','portal_button'=>'Ouvrir mon portail patient','portal_private'=>'Gardez ce lien privé et sécurisé. Il donne accès à vos informations libre-service patient pour %s.','portal_title'=>'Votre portail patient','portal_preheader'=>'Votre portail patient sécurisé est prêt.','portal_text'=>'Votre portail patient : %s',
            'form_intro'=>'%s vous demande de remplir %s.','form_button'=>'Remplir le formulaire sécurisé','form_private'=>'Ce lien de formulaire est privé et vous est destiné uniquement.','form_title'=>'Formulaire demandé','form_preheader'=>'Un formulaire sécurisé est prêt à être rempli.','form_text'=>'Remplir le formulaire : %s',
            'wait_subject'=>'%s · Un rendez-vous pourrait être disponible','wait_title'=>'Un créneau pourrait être disponible','wait_intro'=>'Un créneau pourrait maintenant être disponible pour %s. Les disponibilités sont attribuées selon le principe du premier arrivé, premier servi.','wait_button'=>'Voir les horaires disponibles','wait_preheader'=>'Un créneau demandé pourrait être disponible.','wait_text'=>'Voir les disponibilités : %s'
        ],
        'it'=>[
            'hello'=>'Ciao %s,','portal_subject'=>'%s · Il tuo portale paziente sicuro','portal_intro'=>'Usa il tuo portale privato per vedere gli appuntamenti, compilare moduli, controllare pacchetti e verificare i saldi delle fatture.','portal_button'=>'Apri il mio portale paziente','portal_private'=>'Mantieni questo link privato e sicuro. Consente di accedere alle tue informazioni self-service per %s.','portal_title'=>'Il tuo portale paziente','portal_preheader'=>'Il tuo portale paziente sicuro è pronto.','portal_text'=>'Il tuo portale paziente: %s',
            'form_intro'=>'%s ti ha chiesto di compilare %s.','form_button'=>'Compila il modulo sicuro','form_private'=>'Questo è un link privato destinato esclusivamente a te.','form_title'=>'Modulo richiesto','form_preheader'=>'Hai un modulo sicuro pronto da compilare.','form_text'=>'Compila il modulo: %s',
            'wait_subject'=>'%s · Potrebbe esserci un appuntamento disponibile','wait_title'=>'Potrebbe esserci un posto disponibile','wait_intro'=>'Potrebbe essersi liberato un posto per %s. La disponibilità è assegnata in ordine di arrivo.','wait_button'=>'Controlla gli orari disponibili','wait_preheader'=>'Potrebbe essere disponibile un orario richiesto.','wait_text'=>'Controlla disponibilità: %s'
        ],
        'el'=>[
            'hello'=>'Γεια σας %s,','portal_subject'=>'%s · Η ασφαλής πύλη ασθενούς σας','portal_intro'=>'Χρησιμοποιήστε την ιδιωτική σας πύλη για να βλέπετε ραντεβού, να συμπληρώνετε φόρμες, να ελέγχετε πακέτα και υπόλοιπα τιμολογίων.','portal_button'=>'Άνοιγμα πύλης ασθενούς','portal_private'=>'Κρατήστε αυτόν τον σύνδεσμο ιδιωτικό και ασφαλή. Παρέχει πρόσβαση στις πληροφορίες αυτοεξυπηρέτησής σας για %s.','portal_title'=>'Η πύλη ασθενούς σας','portal_preheader'=>'Η ασφαλής πύλη ασθενούς σας είναι έτοιμη.','portal_text'=>'Η πύλη ασθενούς σας: %s',
            'form_intro'=>'Η %s σας ζήτησε να συμπληρώσετε το %s.','form_button'=>'Συμπλήρωση ασφαλούς φόρμας','form_private'=>'Αυτός είναι ιδιωτικός σύνδεσμος φόρμας και προορίζεται μόνο για εσάς.','form_title'=>'Ζητήθηκε φόρμα','form_preheader'=>'Μια ασφαλής φόρμα είναι έτοιμη για συμπλήρωση.','form_text'=>'Συμπληρώστε τη φόρμα: %s',
            'wait_subject'=>'%s · Ενδέχεται να υπάρχει διαθέσιμο ραντεβού','wait_title'=>'Ενδέχεται να υπάρχει διαθέσιμη θέση','wait_intro'=>'Ενδέχεται να υπάρχει πλέον διαθέσιμη θέση για %s. Η διαθεσιμότητα δίνεται με σειρά προτεραιότητας.','wait_button'=>'Έλεγχος διαθέσιμων ωρών','wait_preheader'=>'Ενδέχεται να υπάρχει διαθέσιμο το ραντεβού που ζητήσατε.','wait_text'=>'Έλεγχος διαθεσιμότητας: %s'
        ],
        'ar'=>[
            'hello'=>'مرحباً %s،','portal_subject'=>'%s · بوابة المريض الآمنة','portal_intro'=>'استخدم بوابتك الخاصة لعرض المواعيد وإكمال النماذج ومراجعة الباقات والتحقق من أرصدة الفواتير.','portal_button'=>'فتح بوابة المريض','portal_private'=>'احتفظ بهذا الرابط بشكل خاص وآمن. فهو يتيح الوصول إلى معلومات الخدمة الذاتية الخاصة بك لدى %s.','portal_title'=>'بوابة المريض الخاصة بك','portal_preheader'=>'بوابة المريض الآمنة جاهزة.','portal_text'=>'بوابة المريض: %s',
            'form_intro'=>'طلبت منك %s إكمال %s.','form_button'=>'إكمال النموذج الآمن','form_private'=>'هذا رابط نموذج خاص ومخصص لك فقط.','form_title'=>'مطلوب إكمال نموذج','form_preheader'=>'يوجد نموذج آمن جاهز لإكماله.','form_text'=>'إكمال النموذج: %s',
            'wait_subject'=>'%s · قد يتوفر موعد','wait_title'=>'قد يتوفر موعد شاغر','wait_intro'=>'قد يتوفر الآن موعد لخدمة %s. الأوقات المتاحة تُحجز حسب أسبقية الطلب.','wait_button'=>'عرض الأوقات المتاحة','wait_preheader'=>'قد يتوفر موعد كنت قد طلبته.','wait_text'=>'عرض التوفر: %s'
        ],
        'pt'=>[
            'hello'=>'Olá %s,','portal_subject'=>'%s · Seu portal seguro do paciente','portal_intro'=>'Use seu portal privado para ver consultas, preencher formulários, revisar pacotes e conferir saldos de faturas.','portal_button'=>'Abrir meu portal do paciente','portal_private'=>'Mantenha este link privado e seguro. Ele dá acesso às suas informações de autoatendimento para %s.','portal_title'=>'Seu portal do paciente','portal_preheader'=>'Seu portal seguro do paciente está pronto.','portal_text'=>'Seu portal do paciente: %s',
            'form_intro'=>'%s pediu que você preencha %s.','form_button'=>'Preencher formulário seguro','form_private'=>'Este é um link privado de formulário destinado somente a você.','form_title'=>'Formulário solicitado','form_preheader'=>'Há um formulário seguro pronto para você preencher.','form_text'=>'Preencher formulário: %s',
            'wait_subject'=>'%s · Pode haver uma consulta disponível','wait_title'=>'Pode haver um horário disponível','wait_intro'=>'Pode haver agora um horário disponível para %s. A disponibilidade é por ordem de chegada.','wait_button'=>'Ver horários disponíveis','wait_preheader'=>'Um horário solicitado pode estar disponível.','wait_text'=>'Ver disponibilidade: %s'
        ],
    ];
    $lang=valid_locale($lang);
    return $copy[$lang]??$copy['en'];
}

function send_patient_portal_email(PDO $pdo,int $patientId): string {
    try{
        $q=$pdo->prepare('SELECT p.id,p.first_name,p.last_name,p.email,p.preferred_language,c.id clinic_id,c.name clinic_name FROM patients p JOIN clinics c ON c.id=p.clinic_id WHERE p.id=? LIMIT 1');$q->execute([$patientId]);$r=$q->fetch();
        if(!$r||!filter_var((string)$r['email'],FILTER_VALIDATE_EMAIL))return 'failed';
        $lang=valid_locale((string)($r['preferred_language']??'en'));$c=patient_experience_mail_copy($lang);$url=patient_portal_url($pdo,$patientId,$lang);if($url==='')return 'failed';
        $subject=sprintf($c['portal_subject'],(string)$r['clinic_name']);
        $body='<p style="font-size:16px;line-height:1.7;color:#414a5c">'.htmlspecialchars(sprintf($c['hello'],(string)$r['first_name']),ENT_QUOTES,'UTF-8').'</p>'
            .'<p style="font-size:16px;line-height:1.7;color:#414a5c">'.htmlspecialchars($c['portal_intro'],ENT_QUOTES,'UTF-8').'</p>'
            .'<p style="margin:28px 0"><a href="'.htmlspecialchars($url,ENT_QUOTES,'UTF-8').'" style="display:inline-block;background:#5b3df5;color:#fff;text-decoration:none;padding:14px 22px;border-radius:10px;font-weight:700">'.htmlspecialchars($c['portal_button'],ENT_QUOTES,'UTF-8').'</a></p>'
            .'<p style="font-size:13px;color:#777">'.htmlspecialchars(sprintf($c['portal_private'],(string)$r['clinic_name']),ENT_QUOTES,'UTF-8').'</p>';
        $html=clinivexa_email_shell($c['portal_title'],$body,$c['portal_preheader']);
        return send_or_queue_transactional_email($pdo,(string)$r['email'],$subject,$html,sprintf($c['portal_text'],$url),'patient-portal:'.$patientId,(int)$r['clinic_id']);
    }catch(Throwable $e){return 'failed';}
}
function create_form_request(PDO $pdo,int $clinicId,int $templateId,int $patientId,?int $appointmentId=null,?int $createdBy=null,bool $send=true): int {
    try{
        $q=$pdo->prepare('SELECT id,active FROM form_templates WHERE id=? AND clinic_id=? LIMIT 1');$q->execute([$templateId,$clinicId]);$template=$q->fetch();if(!$template||(int)$template['active']!==1)return 0;
        if($appointmentId){$q=$pdo->prepare('SELECT id FROM form_requests WHERE appointment_id=? AND template_id=? LIMIT 1');$q->execute([$appointmentId,$templateId]);$existing=(int)($q->fetchColumn()?:0);if($existing)return $existing;}
        $token=bin2hex(random_bytes(32));$now=date('Y-m-d H:i:s');$expires=date('Y-m-d H:i:s',strtotime('+30 days'));
        $pdo->prepare('INSERT INTO form_requests(clinic_id,template_id,patient_id,appointment_id,token,status,expires_at,created_by,created_at) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$clinicId,$templateId,$patientId,$appointmentId,$token,'pending',$expires,$createdBy,$now]);$id=(int)$pdo->lastInsertId();if($send)send_patient_form_request_email($pdo,$id);return $id;
    }catch(Throwable $e){return 0;}
}
function send_patient_form_request_email(PDO $pdo,int $requestId): string {
    try{
        $q=$pdo->prepare("SELECT fr.id,fr.token,fr.clinic_id,fr.patient_id,ft.name template_name,p.first_name,p.email,p.preferred_language,c.name clinic_name FROM form_requests fr JOIN form_templates ft ON ft.id=fr.template_id JOIN patients p ON p.id=fr.patient_id JOIN clinics c ON c.id=fr.clinic_id WHERE fr.id=? LIMIT 1");$q->execute([$requestId]);$r=$q->fetch();
        if(!$r||!filter_var((string)$r['email'],FILTER_VALIDATE_EMAIL))return 'failed';
        $lang=valid_locale((string)($r['preferred_language']??'en'));$c=patient_experience_mail_copy($lang);$url=patient_form_request_url((string)$r['token'],$lang);$subject=(string)$r['clinic_name'].' · '.(string)$r['template_name'];
        $body='<p style="font-size:16px;line-height:1.7;color:#414a5c">'.htmlspecialchars(sprintf($c['hello'],(string)$r['first_name']),ENT_QUOTES,'UTF-8').'</p>'
            .'<p style="font-size:16px;line-height:1.7;color:#414a5c">'.htmlspecialchars(sprintf($c['form_intro'],(string)$r['clinic_name'],(string)$r['template_name']),ENT_QUOTES,'UTF-8').'</p>'
            .'<p style="margin:28px 0"><a href="'.htmlspecialchars($url,ENT_QUOTES,'UTF-8').'" style="display:inline-block;background:#5b3df5;color:#fff;text-decoration:none;padding:14px 22px;border-radius:10px;font-weight:700">'.htmlspecialchars($c['form_button'],ENT_QUOTES,'UTF-8').'</a></p>'
            .'<p style="font-size:13px;color:#777">'.htmlspecialchars($c['form_private'],ENT_QUOTES,'UTF-8').'</p>';
        $html=clinivexa_email_shell($c['form_title'],$body,$c['form_preheader']);$result=send_or_queue_transactional_email($pdo,(string)$r['email'],$subject,$html,sprintf($c['form_text'],$url),'patient-form:'.$requestId,(int)$r['clinic_id']);
        if(in_array($result,['sent','queued'],true))$pdo->prepare('UPDATE form_requests SET sent_at=COALESCE(sent_at,?) WHERE id=?')->execute([date('Y-m-d H:i:s'),$requestId]);return $result;
    }catch(Throwable $e){return 'failed';}
}
function create_auto_form_requests_for_appointment(PDO $pdo,int $appointmentId): int {
    try{$q=$pdo->prepare('SELECT a.clinic_id,a.patient_id,a.service_id FROM appointments a WHERE a.id=? LIMIT 1');$q->execute([$appointmentId]);$a=$q->fetch();if(!$a)return 0;$q=$pdo->prepare("SELECT id FROM form_templates WHERE clinic_id=? AND active=1 AND auto_send_on_booking=1 AND (service_id IS NULL OR service_id=?) ORDER BY id");$q->execute([(int)$a['clinic_id'],(int)$a['service_id']]);$count=0;foreach($q->fetchAll(PDO::FETCH_COLUMN) as $tid)if(create_form_request($pdo,(int)$a['clinic_id'],(int)$tid,(int)$a['patient_id'],$appointmentId,null,true)>0)$count++;return $count;}catch(Throwable $e){return 0;}
}

function contract_signing_url(string $token,string $lang='en'): string {
    return app_base_url().'/index.php?page=contract_sign&token='.rawurlencode($token).'&lang='.rawurlencode(valid_locale($lang));
}
function contract_invitation_record(PDO $pdo,int $contractId): ?array {
    if($contractId<1)return null;
    try{
        $q=$pdo->prepare("SELECT cl.*,p.first_name patient_first_name,p.last_name patient_last_name,p.email patient_email,p.preferred_language,c.name clinic_name,c.locale clinic_locale,c.phone clinic_phone,c.email clinic_email,(SELECT COUNT(*) FROM contract_signatures cs WHERE cs.contract_link_id=cl.id) signed_count FROM contract_links cl LEFT JOIN patients p ON p.id=cl.patient_id LEFT JOIN clinics c ON c.id=cl.clinic_id WHERE cl.id=? LIMIT 1");
        $q->execute([$contractId]);$r=$q->fetch();return $r?:null;
    }catch(Throwable $e){return null;}
}
function send_contract_invitation_email(PDO $pdo,int $contractId,bool $resend=false): string {
    $r=contract_invitation_record($pdo,$contractId);if(!$r)return 'failed';
    if((int)($r['active']??0)!==1 || (int)($r['signed_count']??0)>0)return 'failed';
    if(!empty($r['expires_at']) && strtotime((string)$r['expires_at'])<time())return 'failed';
    $email=trim((string)($r['recipient_email']??''));
    if(!filter_var($email,FILTER_VALIDATE_EMAIL))$email=trim((string)($r['patient_email']??''));
    if(!filter_var($email,FILTER_VALIDATE_EMAIL))return 'failed';
    $name=trim((string)($r['recipient_name']??''));
    if($name==='')$name=trim((string)($r['patient_first_name']??'').' '.(string)($r['patient_last_name']??''));
    if($name==='')$name='there';
    $lang=valid_locale((string)($r['preferred_language']??$r['clinic_locale']??'en'));
    $copy=[
      'en'=>['subject'=>'%s · Contract ready for signature','title'=>'Contract ready for signature','hello'=>'Hello %s,','intro'=>'%s has sent you a document to review and sign securely online.','document'=>'Document','expires'=>'Signing link expires','button'=>'Review & sign contract','private'=>'This signing link is private and intended only for you. Please do not forward it.','preheader'=>'A secure contract is ready for your review and signature.'],
      'es'=>['subject'=>'%s · Contrato listo para firmar','title'=>'Contrato listo para firmar','hello'=>'Hola %s,','intro'=>'%s te ha enviado un documento para revisar y firmar de forma segura en línea.','document'=>'Documento','expires'=>'El enlace de firma vence','button'=>'Revisar y firmar contrato','private'=>'Este enlace de firma es privado y está destinado únicamente a ti. No lo reenvíes.','preheader'=>'Tienes un contrato seguro listo para revisar y firmar.'],
      'fr'=>['subject'=>'%s · Contrat prêt à signer','title'=>'Contrat prêt à signer','hello'=>'Bonjour %s,','intro'=>'%s vous a envoyé un document à consulter et à signer de façon sécurisée en ligne.','document'=>'Document','expires'=>'Le lien de signature expire','button'=>'Consulter et signer le contrat','private'=>'Ce lien de signature est privé et vous est destiné uniquement. Ne le transférez pas.','preheader'=>'Un contrat sécurisé est prêt à être consulté et signé.'],
      'it'=>['subject'=>'%s · Contratto pronto per la firma','title'=>'Contratto pronto per la firma','hello'=>'Ciao %s,','intro'=>'%s ti ha inviato un documento da rivedere e firmare online in modo sicuro.','document'=>'Documento','expires'=>'Il link per la firma scade','button'=>'Rivedi e firma il contratto','private'=>'Questo link di firma è privato e destinato esclusivamente a te. Non inoltrarlo.','preheader'=>'Un contratto sicuro è pronto per essere rivisto e firmato.'],
      'pt'=>['subject'=>'%s · Contrato pronto para assinatura','title'=>'Contrato pronto para assinatura','hello'=>'Olá %s,','intro'=>'%s enviou um documento para você revisar e assinar com segurança online.','document'=>'Documento','expires'=>'O link de assinatura expira','button'=>'Revisar e assinar contrato','private'=>'Este link de assinatura é privado e destinado somente a você. Não o encaminhe.','preheader'=>'Um contrato seguro está pronto para revisão e assinatura.'],
      'el'=>['subject'=>'%s · Το συμβόλαιο είναι έτοιμο για υπογραφή','title'=>'Το συμβόλαιο είναι έτοιμο για υπογραφή','hello'=>'Γεια σας %s,','intro'=>'Η %s σας έστειλε ένα έγγραφο για ασφαλή ηλεκτρονική ανασκόπηση και υπογραφή.','document'=>'Έγγραφο','expires'=>'Ο σύνδεσμος υπογραφής λήγει','button'=>'Προβολή και υπογραφή συμβολαίου','private'=>'Αυτός ο σύνδεσμος υπογραφής είναι ιδιωτικός και προορίζεται μόνο για εσάς. Μην τον προωθήσετε.','preheader'=>'Ένα ασφαλές συμβόλαιο είναι έτοιμο για ανασκόπηση και υπογραφή.'],
      'ar'=>['subject'=>'%s · العقد جاهز للتوقيع','title'=>'العقد جاهز للتوقيع','hello'=>'مرحباً %s،','intro'=>'أرسلت لك %s مستنداً لمراجعته وتوقيعه بأمان عبر الإنترنت.','document'=>'المستند','expires'=>'تنتهي صلاحية رابط التوقيع','button'=>'مراجعة العقد وتوقيعه','private'=>'رابط التوقيع هذا خاص ومخصص لك فقط. يرجى عدم إعادة توجيهه.','preheader'=>'عقد آمن جاهز للمراجعة والتوقيع.']
    ];
    $t=$copy[$lang]??$copy['en'];$clinic=(string)($r['clinic_name']??'Clinivexa clinic');$url=contract_signing_url((string)$r['token'],$lang);
    $subject=sprintf($t['subject'],$clinic);
    $body='<p style="font-size:16px;line-height:1.7;color:#414a5c">'.htmlspecialchars(sprintf($t['hello'],$name),ENT_QUOTES,'UTF-8').'</p>'
      .'<p style="font-size:16px;line-height:1.7;color:#414a5c">'.htmlspecialchars(sprintf($t['intro'],$clinic),ENT_QUOTES,'UTF-8').'</p>'
      .'<div style="background:#f8f8fc;border:1px solid #e8eaf2;padding:18px 20px;border-radius:14px;margin:22px 0"><div style="font-size:12px;text-transform:uppercase;letter-spacing:.08em;color:#777f91">'.htmlspecialchars($t['document'],ENT_QUOTES,'UTF-8').'</div><div style="font-size:17px;font-weight:800;color:#1d2440;margin-top:6px">'.htmlspecialchars((string)$r['title'],ENT_QUOTES,'UTF-8').'</div>'
      .(!empty($r['expires_at'])?'<div style="font-size:13px;color:#697187;margin-top:9px">'.htmlspecialchars($t['expires'],ENT_QUOTES,'UTF-8').': <strong>'.htmlspecialchars((string)$r['expires_at'],ENT_QUOTES,'UTF-8').'</strong></div>':'').'</div>';
    $custom=trim((string)($r['message']??''));
    if($custom!=='')$body.='<div style="border-left:3px solid #5b3df5;padding:2px 0 2px 16px;margin:22px 0;color:#596176;font-size:14px;line-height:1.7">'.nl2br(htmlspecialchars($custom,ENT_QUOTES,'UTF-8')).'</div>';
    $body.='<p style="margin:28px 0"><a href="'.htmlspecialchars($url,ENT_QUOTES,'UTF-8').'" style="display:inline-block;background:#5b3df5;color:#fff;text-decoration:none;padding:14px 22px;border-radius:10px;font-weight:700">'.htmlspecialchars($t['button'],ENT_QUOTES,'UTF-8').'</a></p>'
      .'<p style="font-size:13px;color:#777;line-height:1.7">'.htmlspecialchars($t['private'],ENT_QUOTES,'UTF-8').'</p>';
    $html=clinivexa_email_shell($t['title'],$body,$t['preheader'],'support');
    $dedupe=$resend?'contract-invite-resend:'.$contractId.':'.date('YmdHis'):'contract-invite:'.$contractId;
    return send_or_queue_transactional_email($pdo,$email,$subject,$html,'',$dedupe,(int)$r['clinic_id']);
}

function waitlist_professional_matches(PDO $pdo,int $clinicId,int $professionalId,int $serviceId,int $locationId=0): bool {
    if($clinicId<1||$professionalId<1||$serviceId<1)return false;
    try{
        $sql="SELECT COUNT(*) FROM professionals p JOIN professional_services ps ON ps.professional_id=p.id AND ps.clinic_id=p.clinic_id WHERE p.id=? AND p.clinic_id=? AND p.active=1 AND ps.service_id=?";
        $args=[$professionalId,$clinicId,$serviceId];
        if($locationId>0){$sql.=" AND EXISTS(SELECT 1 FROM professional_locations pl WHERE pl.professional_id=p.id AND pl.clinic_id=p.clinic_id AND pl.location_id=?)";$args[]=$locationId;}
        $q=$pdo->prepare($sql);$q->execute($args);return (int)$q->fetchColumn()>0;
    }catch(Throwable $e){return false;}
}

function waitlist_public_booking_url(array $clinic,array $entry,string $suggestedDate=''): string {
    $base=app_base_url().'/index.php?page=book_clinic&clinic='.rawurlencode((string)$clinic['slug']);$ts=$suggestedDate!==''?strtotime($suggestedDate):false;$date=$ts!==false?date('Y-m-d',$ts):(string)$entry['date_from'];$params=['lang'=>valid_locale((string)($entry['preferred_language']??'en')),'service_id'=>(int)$entry['service_id'],'location_id'=>(int)($entry['location_id']??0),'professional_id'=>(int)($entry['professional_id']??0),'date'=>$date];return $base.'&'.http_build_query($params);
}
function send_waitlist_opening_email(PDO $pdo,int $entryId,string $suggestedDate=''): string {
    try{
        $q=$pdo->prepare("SELECT w.*,s.name service_name,l.name location_name,p.name professional_name,c.name clinic_name,c.slug FROM waitlist_entries w JOIN services s ON s.id=w.service_id AND s.clinic_id=w.clinic_id LEFT JOIN locations l ON l.id=w.location_id AND l.clinic_id=w.clinic_id LEFT JOIN professionals p ON p.id=w.professional_id AND p.clinic_id=w.clinic_id JOIN clinics c ON c.id=w.clinic_id WHERE w.id=? AND w.status='waiting' AND (w.notified_at IS NULL OR w.notified_at<DATE_SUB(NOW(),INTERVAL 6 HOUR)) LIMIT 1");$q->execute([$entryId]);$r=$q->fetch();
        if(!$r||!filter_var((string)$r['email'],FILTER_VALIDATE_EMAIL))return 'failed';
        $lang=valid_locale((string)($r['preferred_language']??'en'));$c=patient_experience_mail_copy($lang);$url=waitlist_public_booking_url($r,$r,$suggestedDate);$subject=sprintf($c['wait_subject'],(string)$r['clinic_name']);
        $body='<p style="font-size:16px;line-height:1.7;color:#414a5c">'.htmlspecialchars(sprintf($c['hello'],(string)$r['patient_name']),ENT_QUOTES,'UTF-8').'</p>'
            .'<p style="font-size:16px;line-height:1.7;color:#414a5c">'.htmlspecialchars(sprintf($c['wait_intro'],(string)$r['service_name']),ENT_QUOTES,'UTF-8').'</p>'
            .'<p style="margin:28px 0"><a href="'.htmlspecialchars($url,ENT_QUOTES,'UTF-8').'" style="display:inline-block;background:#5b3df5;color:#fff;text-decoration:none;padding:14px 22px;border-radius:10px;font-weight:700">'.htmlspecialchars($c['wait_button'],ENT_QUOTES,'UTF-8').'</a></p>';
        $html=clinivexa_email_shell($c['wait_title'],$body,$c['wait_preheader']);$result=send_or_queue_transactional_email($pdo,(string)$r['email'],$subject,$html,sprintf($c['wait_text'],$url),'waitlist-opening:'.$entryId.':'.($suggestedDate!==''?date('YmdHi',strtotime($suggestedDate)?:time()):date('YmdHi')),(int)$r['clinic_id']);
        if(in_array($result,['sent','queued'],true))$pdo->prepare("UPDATE waitlist_entries SET notified_at=?,updated_at=? WHERE id=? AND clinic_id=? AND status='waiting'")->execute([date('Y-m-d H:i:s'),date('Y-m-d H:i:s'),$entryId,(int)$r['clinic_id']]);return $result;
    }catch(Throwable $e){return 'failed';}
}
function notify_waitlist_matches(PDO $pdo,int $clinicId,int $serviceId,int $locationId,int $professionalId,string $slotDateTime): int {
    if($clinicId<1||$serviceId<1||trim($slotDateTime)==='')return 0;
    $ts=strtotime($slotDateTime);if($ts===false)return 0;$date=date('Y-m-d',$ts);$hour=(int)date('G',$ts);$preference=$hour<12?'morning':($hour<17?'afternoon':'evening');
    try{
        $q=$pdo->prepare("SELECT id FROM waitlist_entries WHERE clinic_id=? AND service_id=? AND status='waiting' AND date_from<=? AND date_to>=? AND (location_id IS NULL OR location_id=0 OR location_id=?) AND (professional_id IS NULL OR professional_id=0 OR professional_id=?) AND (time_preference='any' OR time_preference=?) AND (notified_at IS NULL OR notified_at<DATE_SUB(NOW(),INTERVAL 6 HOUR)) ORDER BY created_at ASC LIMIT 5");
        $q->execute([$clinicId,$serviceId,$date,$date,$locationId,$professionalId,$preference]);$n=0;
        foreach($q->fetchAll(PDO::FETCH_COLUMN) as $id)if(in_array(send_waitlist_opening_email($pdo,(int)$id,$slotDateTime),['sent','queued'],true))$n++;
        return $n;
    }catch(Throwable $e){return 0;}
}
function appointment_calendar_lookup(PDO $pdo,string $token): ?array {
    $token=trim($token);
    if(!preg_match('/^[a-f0-9]{64}$/',$token))return null;
    try{
        $q=$pdo->prepare("SELECT a.id,a.starts_at,a.ends_at,a.status,c.timezone clinic_timezone,
                CONCAT_WS(' ',p.first_name,p.last_name) patient_name
            FROM appointment_calendar_links acl
            JOIN appointments a ON a.id=acl.appointment_id AND a.clinic_id=acl.clinic_id
            JOIN patients p ON p.id=a.patient_id AND p.clinic_id=a.clinic_id
            JOIN clinics c ON c.id=a.clinic_id AND c.status='active'
            WHERE acl.token_hash=? AND acl.revoked_at IS NULL AND acl.expires_at>=NOW()
            LIMIT 1");
        $q->execute([hash('sha256',$token)]);$row=$q->fetch();
        return $row?:null;
    }catch(Throwable $e){return null;}
}
function apply_appointment_calendar_links_2026_11(PDO $pdo): void {
    $marker='appointment_calendar_links_2026_11_v1';
    $q=$pdo->prepare('SELECT setting_value FROM saas_settings WHERE setting_key=? LIMIT 1');
    $q->execute([$marker]);
    if($q->fetchColumn()!==false)return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS appointment_calendar_links (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        appointment_id INT UNSIGNED NOT NULL,
        clinic_id INT UNSIGNED NOT NULL,
        token_hash CHAR(64) NOT NULL UNIQUE,
        created_at DATETIME NOT NULL,
        expires_at DATETIME NOT NULL,
        revoked_at DATETIME NULL,
        KEY idx_appointment_calendar_lookup (appointment_id,clinic_id,expires_at,revoked_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Older calendar URLs reused appointment-management tokens; invalidate those shared tokens.
    if(db_table_exists($pdo,'appointment_manage_links'))$pdo->exec('DELETE FROM appointment_manage_links');
    $now=date('Y-m-d H:i:s');
    $set=$pdo->prepare('INSERT INTO saas_settings(setting_key,setting_value,updated_at) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=VALUES(updated_at)');
    $set->execute([$marker,'1',$now]);
}
function appointment_manage_token(PDO $pdo,int $appointmentId): string {
    if($appointmentId<1 || !db_table_exists($pdo,'appointment_manage_links')) return '';
    try{
        $q=$pdo->prepare('SELECT token FROM appointment_manage_links WHERE appointment_id=? LIMIT 1');
        $q->execute([$appointmentId]);
        $existing=(string)($q->fetchColumn()?:'');
        if($existing!=='') return $existing;
        $q=$pdo->prepare('SELECT clinic_id FROM appointments WHERE id=? LIMIT 1');
        $q->execute([$appointmentId]);
        $clinicId=(int)$q->fetchColumn();
        if($clinicId<1) return '';
        $token=bin2hex(random_bytes(32));$now=date('Y-m-d H:i:s');
        $pdo->prepare('INSERT INTO appointment_manage_links(appointment_id,clinic_id,token,created_at,updated_at) VALUES(?,?,?,?,?)')->execute([$appointmentId,$clinicId,$token,$now,$now]);
        return $token;
    }catch(Throwable $e){
        try{$q=$pdo->prepare('SELECT token FROM appointment_manage_links WHERE appointment_id=? LIMIT 1');$q->execute([$appointmentId]);return (string)($q->fetchColumn()?:'');}catch(Throwable $ignored){return '';}
    }
}
function appointment_manage_url(PDO $pdo,int $appointmentId,string $lang='en'): string {
    $token=appointment_manage_token($pdo,$appointmentId);
    return $token===''?'':app_base_url().'/index.php?page=appointment_manage&token='.rawurlencode($token).'&lang='.rawurlencode(valid_locale($lang));
}
function appointment_calendar_url(PDO $pdo,int $appointmentId,string $lang='en'): string {
    if($appointmentId<1 || !db_table_exists($pdo,'appointment_calendar_links'))return '';
    try{
        $q=$pdo->prepare("SELECT a.clinic_id,a.status,c.status clinic_status FROM appointments a JOIN clinics c ON c.id=a.clinic_id WHERE a.id=? LIMIT 1");
        $q->execute([$appointmentId]);$row=$q->fetch();
        if(!$row||$row['clinic_status']!=='active'||$row['status']==='cancelled')return '';
        $token=bin2hex(random_bytes(32));$now=date('Y-m-d H:i:s');$expires=date('Y-m-d H:i:s',time()+60*86400);
        $pdo->prepare('INSERT INTO appointment_calendar_links(appointment_id,clinic_id,token_hash,created_at,expires_at) VALUES(?,?,?,?,?)')
            ->execute([$appointmentId,(int)$row['clinic_id'],hash('sha256',$token),$now,$expires]);
        return app_base_url().'/index.php?page=appointment_calendar&token='.rawurlencode($token).'&lang='.rawurlencode(valid_locale($lang));
    }catch(Throwable $e){return '';}
}
function appointment_manage_lookup(PDO $pdo,string $token): ?array {
    $token=trim($token);if(!preg_match('/^[a-f0-9]{64}$/',$token)) return null;
    try{
        $q=$pdo->prepare("SELECT aml.token,a.*,p.first_name,p.last_name,p.email patient_email,p.phone patient_phone,p.preferred_language,pr.name professional_name,s.name service_name,s.duration_minutes,l.name location_name,l.address location_address,l.city location_city,l.province location_province,l.postal_code location_postal_code,l.country location_country,c.name clinic_name,c.phone clinic_phone,c.email clinic_email,c.timezone clinic_timezone,c.slug clinic_slug FROM appointment_manage_links aml JOIN appointments a ON a.id=aml.appointment_id AND a.clinic_id=aml.clinic_id JOIN patients p ON p.id=a.patient_id AND p.clinic_id=a.clinic_id JOIN professionals pr ON pr.id=a.professional_id AND pr.clinic_id=a.clinic_id JOIN services s ON s.id=a.service_id AND s.clinic_id=a.clinic_id JOIN clinics c ON c.id=a.clinic_id AND c.status='active' LEFT JOIN locations l ON l.id=a.location_id AND l.clinic_id=a.clinic_id WHERE aml.token=? LIMIT 1");
        $q->execute([$token]);$row=$q->fetch();return $row?:null;
    }catch(Throwable $e){return null;}
}
function appointment_setting(PDO $pdo,int $clinicId,string $name,string $default=''): string {
    $key='clinic_'.$clinicId.'_online_booking_'.$name;
    try{$q=$pdo->prepare('SELECT setting_value FROM saas_settings WHERE setting_key=? LIMIT 1');$q->execute([$key]);$v=$q->fetchColumn();return $v===false||$v===null?$default:(string)$v;}catch(Throwable $e){return $default;}
}
function appointment_reminder_minutes_setting(PDO $pdo,int $clinicId): array {
    $raw=trim(appointment_setting($pdo,$clinicId,'reminders','1440'));
    if($raw===''||$raw==='off') return [];
    $allowed=[2880,1440,120];$out=[];
    foreach(explode(',',$raw) as $v){$n=(int)trim($v);if(in_array($n,$allowed,true))$out[$n]=$n;}
    rsort($out,SORT_NUMERIC);return array_values($out);
}
function appointment_change_deadline_minutes_setting(PDO $pdo,int $clinicId): int {
    $v=(int)appointment_setting($pdo,$clinicId,'change_deadline','0');
    return in_array($v,[0,120,720,1440,2880],true)?$v:0;
}
function queue_due_appointment_reminders(PDO $pdo,int $limit=100): int {
    if(!db_table_exists($pdo,'appointment_reminder_log')||!db_table_exists($pdo,'appointment_manage_links')) return 0;
    $queued=0;$limit=max(1,min(500,$limit));
    try{
        $rows=$pdo->query("SELECT a.id,a.clinic_id,a.starts_at,c.timezone FROM appointments a JOIN clinics c ON c.id=a.clinic_id JOIN patients p ON p.id=a.patient_id WHERE a.status='confirmed' AND p.email<>'' AND a.starts_at>=DATE_SUB(NOW(),INTERVAL 1 DAY) AND a.starts_at<=DATE_ADD(NOW(),INTERVAL 3 DAY) ORDER BY a.starts_at ASC LIMIT ".$limit)->fetchAll();
        foreach($rows as $row){
            $minutes=appointment_reminder_minutes_setting($pdo,(int)$row['clinic_id']);if(!$minutes)continue;
            $tz=new DateTimeZone(valid_timezone((string)($row['timezone']??'UTC')));
            $start=new DateTime((string)$row['starts_at'],$tz);$now=new DateTime('now',$tz);$remaining=(int)floor(($start->getTimestamp()-$now->getTimestamp())/60);
            if($remaining<=0)continue;
            foreach($minutes as $threshold){
                // A 90-minute send window tolerates short cron/server interruptions without sending reminders far too early.
                if($remaining>$threshold || $remaining<max(1,$threshold-90))continue;
                $q=$pdo->prepare('SELECT COUNT(*) FROM appointment_reminder_log WHERE appointment_id=? AND reminder_minutes=?');$q->execute([(int)$row['id'],$threshold]);if((int)$q->fetchColumn()>0)continue;
                $result=queue_patient_appointment_email($pdo,(int)$row['id'],'reminder',$threshold);
                if(in_array($result,['sent','queued'],true)){$pdo->prepare('INSERT IGNORE INTO appointment_reminder_log(appointment_id,reminder_minutes,sent_at) VALUES(?,?,?)')->execute([(int)$row['id'],$threshold,date('Y-m-d H:i:s')]);$queued++;}
            }
        }
    }catch(Throwable $e){email_log('Appointment reminder scan failed',['error'=>$e->getMessage()],true);}
    return $queued;
}

function login_attempt_hash(string $login): string {return hash('sha256',mb_strtolower(trim($login),'UTF-8'));}
function login_rate_limited(PDO $pdo,string $login,string $ip): bool {
    if(!db_table_exists($pdo,'login_attempts')) return false;
    try{
        $hash=login_attempt_hash($login);$ip=substr($ip,0,45);
        $q=$pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE success=0 AND created_at>=DATE_SUB(NOW(),INTERVAL 10 MINUTE) AND login_hash=?");
        $q->execute([$hash]);$accountFailures=(int)$q->fetchColumn();
        $q=$pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE success=0 AND created_at>=DATE_SUB(NOW(),INTERVAL 10 MINUTE) AND ip_address=?");
        $q->execute([$ip]);$ipFailures=(int)$q->fetchColumn();
        return $accountFailures>=8 || $ipFailures>=25;
    }catch(Throwable $e){return false;}
}
function record_login_attempt(PDO $pdo,string $login,string $ip,bool $success): void {
    if(!db_table_exists($pdo,'login_attempts')) return;
    try{
        $hash=login_attempt_hash($login);$ip=substr($ip,0,45);
        if($success){$q=$pdo->prepare('DELETE FROM login_attempts WHERE login_hash=? AND success=0');$q->execute([$hash]);}
        $pdo->prepare('INSERT INTO login_attempts(login_hash,ip_address,success,created_at) VALUES(?,?,?,?)')->execute([$hash,$ip,$success?1:0,date('Y-m-d H:i:s')]);
        if(random_int(1,20)===1)$pdo->exec("DELETE FROM login_attempts WHERE created_at<DATE_SUB(NOW(),INTERVAL 7 DAY)");
    }catch(Throwable $e){}
}
function booking_lock_name(int $clinicId,int $professionalId,string $date): string {
    return substr('cx:book:'.$clinicId.':'.$professionalId.':'.preg_replace('/[^0-9-]/','',$date),0,64);
}
function acquire_booking_lock(PDO $pdo,int $clinicId,int $professionalId,string $date,int $seconds=5): bool {
    try{$q=$pdo->prepare('SELECT GET_LOCK(?,?)');$q->execute([booking_lock_name($clinicId,$professionalId,$date),$seconds]);return (int)$q->fetchColumn()===1;}catch(Throwable $e){return false;}
}
function release_booking_lock(PDO $pdo,int $clinicId,int $professionalId,string $date): void {
    try{$q=$pdo->prepare('SELECT RELEASE_LOCK(?)');$q->execute([booking_lock_name($clinicId,$professionalId,$date)]);}catch(Throwable $e){}
}

function room_booking_lock_name(int $clinicId,int $roomId,string $date): string {
    return substr('cx:room:'.$clinicId.':'.$roomId.':'.preg_replace('/[^0-9-]/','',$date),0,64);
}
function acquire_room_booking_lock(PDO $pdo,int $clinicId,int $roomId,string $date,int $seconds=5): bool {
    try{$q=$pdo->prepare('SELECT GET_LOCK(?,?)');$q->execute([room_booking_lock_name($clinicId,$roomId,$date),$seconds]);return (int)$q->fetchColumn()===1;}catch(Throwable $e){return false;}
}
function release_room_booking_lock(PDO $pdo,int $clinicId,int $roomId,string $date): void {
    try{$q=$pdo->prepare('SELECT RELEASE_LOCK(?)');$q->execute([room_booking_lock_name($clinicId,$roomId,$date)]);}catch(Throwable $e){}
}
function queue_patient_appointment_email(PDO $pdo,int $appointmentId,string $event='requested',int $reminderMinutes=0): string {
    try{
        $q=$pdo->prepare("SELECT a.id,a.starts_at,a.ends_at,a.status,p.id patient_id,p.first_name,p.last_name,p.email,p.preferred_language,pr.name professional_name,s.name service_name,l.name location_name,l.address location_address,c.id clinic_id,c.name clinic_name,c.phone clinic_phone,c.email clinic_email,c.timezone FROM appointments a JOIN patients p ON p.id=a.patient_id JOIN professionals pr ON pr.id=a.professional_id JOIN services s ON s.id=a.service_id JOIN clinics c ON c.id=a.clinic_id LEFT JOIN locations l ON l.id=a.location_id WHERE a.id=? LIMIT 1");
        $q->execute([$appointmentId]);$r=$q->fetch();
        if(!$r||!filter_var((string)$r['email'],FILTER_VALIDATE_EMAIL))return 'skipped';
        $lang=valid_locale((string)($r['preferred_language']??'en'));
        $copy=[
            'en'=>['requested'=>['Appointment request received','We received your appointment request. The clinic will review and confirm it.'],'confirmed'=>['Appointment confirmed','Your appointment has been confirmed.'],'cancelled'=>['Appointment cancelled','Your appointment has been cancelled.'],'rescheduled'=>['Appointment change requested','Your new appointment time was sent to the clinic for confirmation.'],'reminder'=>['Appointment reminder','This is a reminder for your upcoming appointment.']],
            'es'=>['requested'=>['Solicitud de cita recibida','Recibimos tu solicitud de cita. La clínica la revisará y confirmará.'],'confirmed'=>['Cita confirmada','Tu cita ha sido confirmada.'],'cancelled'=>['Cita cancelada','Tu cita ha sido cancelada.'],'rescheduled'=>['Cambio de cita solicitado','Tu nuevo horario fue enviado a la clínica para confirmación.'],'reminder'=>['Recordatorio de cita','Este es un recordatorio de tu próxima cita.']],
            'fr'=>['requested'=>['Demande de rendez-vous reçue','Nous avons reçu votre demande de rendez-vous. La clinique la vérifiera et la confirmera.'],'confirmed'=>['Rendez-vous confirmé','Votre rendez-vous a été confirmé.'],'cancelled'=>['Rendez-vous annulé','Votre rendez-vous a été annulé.'],'rescheduled'=>['Modification de rendez-vous demandée','Votre nouvelle heure a été envoyée à la clinique pour confirmation.'],'reminder'=>['Rappel de rendez-vous','Ceci est un rappel pour votre prochain rendez-vous.']],
            'it'=>['requested'=>['Richiesta di appuntamento ricevuta','Abbiamo ricevuto la tua richiesta. La clinica la esaminerà e la confermerà.'],'confirmed'=>['Appuntamento confermato','Il tuo appuntamento è stato confermato.'],'cancelled'=>['Appuntamento annullato','Il tuo appuntamento è stato annullato.'],'rescheduled'=>['Modifica appuntamento richiesta','Il nuovo orario è stato inviato alla clinica per la conferma.'],'reminder'=>['Promemoria appuntamento','Questo è un promemoria per il tuo prossimo appuntamento.']],
            'el'=>['requested'=>['Λήφθηκε αίτημα ραντεβού','Λάβαμε το αίτημά σας. Η κλινική θα το ελέγξει και θα το επιβεβαιώσει.'],'confirmed'=>['Το ραντεβού επιβεβαιώθηκε','Το ραντεβού σας έχει επιβεβαιωθεί.'],'cancelled'=>['Το ραντεβού ακυρώθηκε','Το ραντεβού σας ακυρώθηκε.'],'rescheduled'=>['Ζητήθηκε αλλαγή ραντεβού','Η νέα ώρα στάλθηκε στην κλινική για επιβεβαίωση.'],'reminder'=>['Υπενθύμιση ραντεβού','Αυτή είναι μια υπενθύμιση για το επερχόμενο ραντεβού σας.']],
            'ar'=>['requested'=>['تم استلام طلب الموعد','استلمنا طلب موعدك. ستراجعه العيادة وتؤكده.'],'confirmed'=>['تم تأكيد الموعد','تم تأكيد موعدك.'],'cancelled'=>['تم إلغاء الموعد','تم إلغاء موعدك.'],'rescheduled'=>['تم طلب تغيير الموعد','تم إرسال الموعد الجديد إلى العيادة للتأكيد.'],'reminder'=>['تذكير بالموعد','هذا تذكير بموعدك القادم.']],
            'pt'=>['requested'=>['Solicitação de consulta recebida','Recebemos sua solicitação. A clínica irá revisá-la e confirmá-la.'],'confirmed'=>['Consulta confirmada','Sua consulta foi confirmada.'],'cancelled'=>['Consulta cancelada','Sua consulta foi cancelada.'],'rescheduled'=>['Alteração de consulta solicitada','O novo horário foi enviado à clínica para confirmação.'],'reminder'=>['Lembrete de consulta','Este é um lembrete da sua próxima consulta.']],
        ];
        $event=in_array($event,['requested','confirmed','cancelled','rescheduled','reminder'],true)?$event:'requested';$t=$copy[$lang][$event]??$copy['en'][$event];
        $tz=valid_timezone((string)($r['timezone']??'UTC'));$dt=new DateTime((string)$r['starts_at'],new DateTimeZone($tz));
        $details='<div style="background:#f6f5ff;border:1px solid #e7e3ff;padding:18px;border-radius:14px;margin:22px 0">'
            .'<strong style="font-size:17px;color:#1d2440">'.htmlspecialchars((string)$r['clinic_name'],ENT_QUOTES,'UTF-8').'</strong>'
            .'<div style="margin-top:10px;color:#535d71;line-height:1.8">'.htmlspecialchars((string)$r['service_name'],ENT_QUOTES,'UTF-8').'<br>'.htmlspecialchars((string)$r['professional_name'],ENT_QUOTES,'UTF-8').'<br>'.htmlspecialchars($dt->format('F j, Y · g:i A'),ENT_QUOTES,'UTF-8')
            .(!empty($r['location_name'])?'<br>'.htmlspecialchars((string)$r['location_name'],ENT_QUOTES,'UTF-8'):'').'</div></div>';
        $body='<p style="font-size:16px;line-height:1.7;color:#4f586b">'.htmlspecialchars($t[1],ENT_QUOTES,'UTF-8').'</p>'.$details;
        $manage=appointment_manage_url($pdo,$appointmentId,$lang);$calendar=appointment_calendar_url($pdo,$appointmentId,$lang);$portal=patient_portal_url($pdo,(int)$r['patient_id'],$lang);
        if($event!=='cancelled'&&$manage!==''){
            $labels=['en'=>['Manage appointment','Add to calendar','Patient portal'],'es'=>['Administrar cita','Agregar al calendario','Portal del paciente'],'fr'=>['Gérer le rendez-vous','Ajouter au calendrier','Portail patient'],'it'=>['Gestisci appuntamento','Aggiungi al calendario','Portale paziente'],'el'=>['Διαχείριση ραντεβού','Προσθήκη στο ημερολόγιο','Πύλη ασθενούς'],'ar'=>['إدارة الموعد','إضافة إلى التقويم','بوابة المريض'],'pt'=>['Gerenciar consulta','Adicionar ao calendário','Portal do paciente']];$lb=$labels[$lang]??$labels['en'];
            $body.='<p style="margin:24px 0"><a href="'.htmlspecialchars($manage,ENT_QUOTES,'UTF-8').'" style="display:inline-block;background:#5b3df5;color:#fff;text-decoration:none;padding:13px 18px;border-radius:10px;font-weight:800;margin-right:8px">'.htmlspecialchars($lb[0],ENT_QUOTES,'UTF-8').'</a>'
                .($calendar!==''?'<a href="'.htmlspecialchars($calendar,ENT_QUOTES,'UTF-8').'" style="display:inline-block;background:#eef0ff;color:#3c2cc5;text-decoration:none;padding:13px 18px;border-radius:10px;font-weight:800;margin-right:8px">'.htmlspecialchars($lb[1],ENT_QUOTES,'UTF-8').'</a>':'').($portal!==''?'<a href="'.htmlspecialchars($portal,ENT_QUOTES,'UTF-8').'" style="display:inline-block;background:#eef0ff;color:#3c2cc5;text-decoration:none;padding:13px 18px;border-radius:10px;font-weight:800">'.htmlspecialchars($lb[2],ENT_QUOTES,'UTF-8').'</a>':'').'</p>';
        }
        if(!empty($r['clinic_phone'])||!empty($r['clinic_email']))$body.='<p style="font-size:14px;color:#687086">'.htmlspecialchars(trim((string)$r['clinic_phone'].' · '.(string)$r['clinic_email'],' ·'),ENT_QUOTES,'UTF-8').'</p>';
        $html=clinivexa_email_shell($t[0],$body,$t[1]);
        $dedupe='patient-appointment:'.$appointmentId.':'.$event.($event==='reminder'?':'.$reminderMinutes:'');
        return send_or_queue_transactional_email($pdo,(string)$r['email'],$t[0],$html,'',$dedupe,(int)$r['clinic_id'],null);
    }catch(Throwable $e){email_log('Patient appointment email failed',['appointment_id'=>$appointmentId,'event'=>$event,'error'=>$e->getMessage()],true);return 'failed';}
}

function create_password_reset(PDO $pdo,string $email,string $ip): void {
    if(!db_table_exists($pdo,'password_reset_tokens')) return;
    $q=$pdo->prepare('SELECT id,name,email,language FROM users WHERE LOWER(email)=LOWER(?) AND active=1 LIMIT 1');$q->execute([trim($email)]);$u=$q->fetch();
    if(!$u)return;
    // Avoid email-reset abuse without revealing whether an account exists.
    $ip=substr($ip,0,45);
    $q=$pdo->prepare("SELECT COUNT(*) FROM password_reset_tokens WHERE user_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 5 MINUTE)");$q->execute([$u['id']]);if((int)$q->fetchColumn()>0)return;
    $q=$pdo->prepare("SELECT COUNT(*) FROM password_reset_tokens WHERE ip_address=? AND created_at>=DATE_SUB(NOW(),INTERVAL 1 HOUR)");$q->execute([$ip]);if((int)$q->fetchColumn()>=10)return;
    $token=bin2hex(random_bytes(32));$hash=hash('sha256',$token);$now=date('Y-m-d H:i:s');$expires=date('Y-m-d H:i:s',time()+3600);
    $pdo->prepare('UPDATE password_reset_tokens SET used_at=? WHERE user_id=? AND used_at IS NULL')->execute([$now,$u['id']]);
    $pdo->prepare('INSERT INTO password_reset_tokens(user_id,token_hash,expires_at,ip_address,created_at) VALUES(?,?,?,?,?)')->execute([$u['id'],$hash,$expires,substr($ip,0,45),$now]);
    $url=app_base_url().'/index.php?page=reset_password&token='.rawurlencode($token).'&lang='.rawurlencode(valid_locale((string)($u['language']??'en')));
    $lang=valid_locale((string)($u['language']??'en'));
    $copy=[
      'en'=>['Reset your Clinivexa password','We received a request to reset your password. This link expires in 60 minutes.','Reset password'],
      'es'=>['Restablece tu contraseña de Clinivexa','Recibimos una solicitud para restablecer tu contraseña. Este enlace vence en 60 minutos.','Restablecer contraseña'],
      'fr'=>['Réinitialisez votre mot de passe Clinivexa','Nous avons reçu une demande de réinitialisation. Ce lien expire dans 60 minutes.','Réinitialiser le mot de passe'],
      'it'=>['Reimposta la password Clinivexa','Abbiamo ricevuto una richiesta di reimpostazione. Questo link scade tra 60 minuti.','Reimposta password'],
      'el'=>['Επαναφορά κωδικού Clinivexa','Λάβαμε αίτημα επαναφοράς κωδικού. Ο σύνδεσμος λήγει σε 60 λεπτά.','Επαναφορά κωδικού'],
      'ar'=>['إعادة تعيين كلمة مرور Clinivexa','تلقينا طلبًا لإعادة تعيين كلمة المرور. تنتهي صلاحية الرابط خلال 60 دقيقة.','إعادة تعيين كلمة المرور'],
      'pt'=>['Redefina sua senha do Clinivexa','Recebemos uma solicitação para redefinir sua senha. Este link expira em 60 minutos.','Redefinir senha']
    ];$t=$copy[$lang]??$copy['en'];
    $body='<p style="font-size:16px;line-height:1.7;color:#4f586b">'.htmlspecialchars($t[1],ENT_QUOTES,'UTF-8').'</p><p style="margin:24px 0"><a href="'.htmlspecialchars($url,ENT_QUOTES,'UTF-8').'" style="display:inline-block;background:#5b3df5;color:#fff;text-decoration:none;padding:14px 22px;border-radius:10px;font-weight:800">'.htmlspecialchars($t[2],ENT_QUOTES,'UTF-8').'</a></p>';
    $html=clinivexa_email_shell($t[0],$body,$t[1]);
    send_or_queue_transactional_email($pdo,(string)$u['email'],$t[0],$html,'','password-reset:'.$u['id'].':'.$hash,null,(int)$u['id']);
}

function e(?string $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function url(string $page, array $params = []): string { return 'index.php?' . http_build_query(['page'=>$page] + $params); }
function redirect(string $page, array $params = []): never { header('Location: ' . url($page,$params)); exit; }
function csrf_token(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function verify_csrf(): void {
    $expected = $_SESSION['csrf'] ?? null;
    $submitted = $_POST['csrf'] ?? null;
    if (!is_string($expected) || !is_string($submitted) || $expected === '' || !hash_equals($expected, $submitted)) {
        http_response_code(419);
        exit('Invalid CSRF token.');
    }
}
function auth_user(): ?array { return $_SESSION['user'] ?? null; }
function require_auth(): void { if (!auth_user()) redirect('login'); }
function is_super_admin(): bool { return (auth_user()['role'] ?? '') === 'super_admin'; }
function is_owner(): bool { return in_array((auth_user()['role'] ?? ''), ['owner','admin'], true); }
function is_admin(): bool { return in_array((auth_user()['role'] ?? ''), ['super_admin','owner','admin'], true); }

/**
 * Clinivexa v4 role-based access control.
 * Permissions are enforced on menus, direct page URLs and POST actions.
 */
function role_permissions(): array {
    return [
        'super_admin' => ['*'],
        'owner' => ['*'],
        'admin' => ['*'],
        'manager' => [
            'dashboard.view','appointments.view','appointments.manage','booking_links.view','booking_links.manage','contracts.view','contracts.manage','patients.view','patients.manage',
            'clinical.view','clinical.manage','professionals.view','professionals.manage',
            'services.view','services.manage','sales.view','sales.manage','payments.manage',
            'refunds.manage','packages.view','packages.manage','financial.view','accounting.view','accounting.manage','locations.view','locations.manage','rooms.view','rooms.manage','schedules.view','schedules.manage','forms.view','forms.manage','forms.assign','waitlist.view','waitlist.manage','notifications.view','audit.view'
        ],
        'receptionist' => [
            'dashboard.view','appointments.view','appointments.manage','booking_links.view','booking_links.manage','contracts.view','contracts.manage','patients.view','patients.manage',
            'professionals.view','services.view','sales.view','sales.manage','payments.manage',
            'packages.view','packages.assign','locations.view','rooms.view','schedules.view','forms.view','forms.assign','waitlist.view','waitlist.manage','notifications.view'
        ],
        'professional' => [
            'dashboard.view','appointments.view','appointments.status','booking_links.view','patients.view',
            'clinical.view','clinical.manage','professionals.view','services.view','locations.view','rooms.view','schedules.view','forms.view','forms.manage','forms.assign','waitlist.view','notifications.view'
        ],
        'accountant' => [
            'dashboard.view','services.view','sales.view','payments.manage',
            'refunds.manage','packages.view','financial.view','accounting.view','accounting.manage','locations.view','notifications.view'
        ],
        'inventory' => [
            'dashboard.view','services.view','packages.view','locations.view','rooms.view','notifications.view'
        ],
        'marketing' => [
            'dashboard.view','services.view','packages.view','locations.view','notifications.view'
        ],
        'auditor' => [
            'dashboard.view','appointments.view','patients.view','clinical.view','professionals.view',
            'services.view','sales.view','packages.view','financial.view','accounting.view','locations.view','rooms.view','schedules.view','forms.view','waitlist.view','notifications.view','audit.view'
        ],
    ];
}
function has_permission(string $permission): bool {
    // Explicitly deny unmapped pages/actions, even for roles that otherwise have wildcard access.
    if ($permission === '__deny__') return false;
    if ($permission === 'account.self') return auth_user() !== null;
    $role = (string)(auth_user()['role'] ?? '');
    // Clinic wildcard roles must never inherit platform administration access.
    if (str_starts_with($permission, 'saas.')) return $role === 'super_admin';
    $all = role_permissions();
    $permissions = $all[$role] ?? [];
    return in_array('*', $permissions, true) || in_array($permission, $permissions, true);
}
function require_permission(string $permission): void {
    if (!has_permission($permission)) {
        audit('access_denied','permission',null,$permission);
        http_response_code(403);
        render_header('access_denied');
        echo '<div class="card"><h1>Access denied</h1><p>Your role does not have permission to perform this action.</p><p><strong>Required permission:</strong> '.e($permission).'</p><a class="btn" href="'.url('dashboard').'">Return to dashboard</a></div>';
        render_footer();
        exit;
    }
}
function page_permission(string $page): string {
    $map = [
        'dashboard'=>'dashboard.view',
        'appointments'=>'appointments.view','appointment_form'=>'appointments.manage','online_booking'=>'booking_links.view','booking_links'=>'booking_links.view','booking_link_form'=>'booking_links.manage','contracts'=>'contracts.view','contract_form'=>'contracts.manage','contract_view'=>'contracts.view',
        'patients'=>'patients.view','patient_form'=>'patients.manage','patient_clinical'=>'clinical.view',
        'forms'=>'forms.view','form_template_form'=>'forms.manage','form_request'=>'forms.assign','form_submission'=>'forms.view','waitlist'=>'waitlist.view',
        'consultations'=>'clinical.view','consultation_form'=>'clinical.manage','consent_form'=>'clinical.manage',
        'professionals'=>'professionals.view','professional_form'=>'professionals.manage',
        'services'=>'services.view','service_form'=>'services.manage',
        'sales'=>'sales.view','checkout'=>'sales.manage','sale_view'=>'sales.view','receipt'=>'sales.view',
        'packages'=>'packages.view','financial'=>'financial.view','accounting'=>'accounting.view','fiscal_invoicing'=>'clinic.settings','locations'=>'locations.view','location_form'=>'locations.manage','rooms'=>'rooms.view','room_form'=>'rooms.manage','staff_schedule'=>'schedules.view','notifications'=>'notifications.view','audit'=>'audit.view',
        'users'=>'users.manage','user_form'=>'users.manage',
        'my_account'=>'account.self','clinic_settings'=>'clinic.settings','subscription'=>'clinic.settings',
        'saas_dashboard'=>'saas.manage','saas_clinics'=>'saas.manage','saas_clinic'=>'saas.manage','saas_plans'=>'saas.manage','saas_plan_form'=>'saas.manage',
        'saas_subscriptions'=>'saas.manage','saas_subscription_edit'=>'saas.manage','saas_billing'=>'saas.manage','saas_settings'=>'saas.manage'
    ];
    return $map[$page] ?? '__deny__';
}
function action_permission(string $action): string {
    $map = [
        'save_patient'=>'patients.manage','delete_patient'=>'patients.delete',
        'save_professional'=>'professionals.manage','save_service'=>'services.manage',
        'save_appointment'=>'appointments.manage','revoke_appointment_calendar_links'=>'appointments.manage','update_status'=>'appointments.status','save_online_booking_settings'=>'booking_links.manage','create_clinic_calendar_feed'=>'booking_links.manage','revoke_clinic_calendar_feed'=>'booking_links.manage','save_booking_link'=>'booking_links.manage','toggle_booking_link'=>'booking_links.manage','delete_booking_link'=>'booking_links.manage','save_contract_link'=>'contracts.manage','send_contract_invitation'=>'contracts.manage','toggle_contract_link'=>'contracts.manage','delete_contract_link'=>'contracts.manage',
        'save_medical_profile'=>'clinical.manage','save_consultation'=>'clinical.manage',
        'save_consent'=>'clinical.manage','upload_photo'=>'clinical.manage',
        'save_form_template'=>'forms.manage','delete_form_template'=>'forms.manage','create_form_request'=>'forms.assign','resend_form_request'=>'forms.assign','send_patient_portal'=>'patients.manage','revoke_patient_portal'=>'patients.manage','save_waitlist_entry'=>'waitlist.manage','notify_waitlist_entry'=>'waitlist.manage','delete_waitlist_entry'=>'waitlist.manage',
        'create_sale'=>'sales.manage','prepare_fiscal_record'=>'sales.manage','prepare_verifactu_record'=>'sales.manage','add_payment'=>'payments.manage','refund_payment'=>'refunds.manage',
        'save_expense'=>'accounting.manage','delete_expense'=>'accounting.manage','save_accounting_settings'=>'accounting.manage','send_accounting_package'=>'accounting.manage','toggle_fiscal_invoicing'=>'clinic.settings','save_package'=>'packages.manage','assign_package'=>'packages.assign','redeem_package'=>'packages.assign',
        'save_location'=>'locations.manage','delete_location'=>'locations.manage','save_room'=>'rooms.manage','delete_room'=>'rooms.manage','save_schedule'=>'schedules.manage','mark_notification'=>'notifications.view','mark_all_notifications_read'=>'notifications.view','save_user'=>'users.manage','change_my_password'=>'account.self','save_language'=>'account.self','mfa_begin'=>'account.self','mfa_confirm'=>'account.self','mfa_disable'=>'account.self','mfa_regenerate_recovery'=>'account.self','save_clinic_settings'=>'clinic.settings','save_fiscal_connection'=>'clinic.settings','test_fiscal_connection'=>'clinic.settings',
        'save_booking_blackout'=>'booking_links.manage','delete_booking_blackout'=>'booking_links.manage',
        'save_platform_currency'=>'saas.manage','save_saas_settings'=>'saas.manage','save_plan'=>'saas.manage','delete_plan'=>'saas.manage','save_clinic'=>'saas.manage','create_clinic_owner'=>'saas.manage','resend_clinic_onboarding'=>'saas.manage','save_subscription'=>'saas.manage','record_saas_payment'=>'saas.manage',
        'create_saas_checkout'=>'clinic.settings','open_saas_billing_portal'=>'clinic.settings'
    ];
    return $map[$action] ?? '__deny__';
}
function clinic_id(): int { return (int)(auth_user()['clinic_id'] ?? 0); }
function current_clinic(): ?array {
    if (is_super_admin() || clinic_id() < 1) return null;
    static $clinic; if ($clinic === null) { $q=db()->prepare('SELECT c.*,p.name plan_name,p.max_users,p.storage_mb,p.monthly_price,p.annual_price,p.max_locations FROM clinics c LEFT JOIN plans p ON p.id=c.plan_id WHERE c.id=?'); $q->execute([clinic_id()]); $clinic=$q->fetch() ?: false; }
    return $clinic ?: null;
}
function active_user_count(int $clinicId): int { $q=db()->prepare('SELECT COUNT(*) FROM users WHERE clinic_id=? AND active=1');$q->execute([$clinicId]);return (int)$q->fetchColumn(); }
function storage_used_bytes(int $clinicId): int {
    $pdo=db();$total=0;
    $q=$pdo->prepare('SELECT COALESCE(SUM(file_size),0) FROM patient_photos WHERE clinic_id=?');$q->execute([$clinicId]);$total+=(int)$q->fetchColumn();
    // Contract PDFs are part of the clinic storage quota too. Older installs may not
    // have this module yet, so fail closed to the already-known photo total.
    try{$q=$pdo->prepare('SELECT COALESCE(SUM(file_size),0) FROM contract_links WHERE clinic_id=?');$q->execute([$clinicId]);$total+=(int)$q->fetchColumn();}catch(Throwable $e){}
    try{$q=$pdo->prepare('SELECT COALESCE(SUM(file_size),0) FROM accounting_expenses WHERE clinic_id=?');$q->execute([$clinicId]);$total+=(int)$q->fetchColumn();}catch(Throwable $e){}
    return $total;
}
function subscription_allows_access(array $clinic): bool {
    if(($clinic['status']??'')!=='active') return false;
    $status=(string)($clinic['subscription_status']??'');
    if($status==='active') return true;
    if($status==='trial'){
        $trialEnd=$clinic['trial_ends_at']??null;
        return !$trialEnd || strtotime((string)$trialEnd.' 23:59:59')>=time();
    }
    if($status==='past_due'){
        $grace=max(0,(int)platform_setting('grace_period_days','7'));
        $periodEnd=$clinic['current_period_end']??null;
        return $periodEnd ? strtotime((string)$periodEnd.' +'.$grace.' days 23:59:59')>=time() : false;
    }
    return false;
}
function enforce_subscription(): void { $c=current_clinic(); if (!$c || subscription_allows_access($c)) return; http_response_code(402); render_header('subscription_blocked'); echo '<div class="card"><h1>Subscription required</h1><p>This clinic account is suspended or its subscription has expired. Contact the clinic owner or Clinivexa support.</p></div>'; render_footer(); exit; }
function flash(string $type, string $message): void { $_SESSION['flash'] = compact('type','message'); }
function take_flash(): ?array { $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f; }
function audit(string $action, string $entityType='', ?int $entityId=null, string $details=''): void {
    $pdo=db();$cid=clinic_id() ?: null;
    try{
        $pdo->prepare('INSERT INTO audit_logs (clinic_id,user_id,action,entity_type,entity_id,details,created_at) VALUES (?,?,?,?,?,?,?)')
          ->execute([$cid,auth_user()['id'] ?? null,$action,$entityType,$entityId,$details,date('Y-m-d H:i:s')]);
    }catch(PDOException $e){
        // Backward compatibility until the v10 migration is imported.
        $pdo->prepare('INSERT INTO audit_logs (user_id,action,entity_type,entity_id,details,created_at) VALUES (?,?,?,?,?,?)')
          ->execute([auth_user()['id'] ?? null,$action,$entityType,$entityId,$details,date('Y-m-d H:i:s')]);
    }
}
function status_badge(string $status): string {
    $labels = ['pending'=>'Pending','confirmed'=>'Confirmed','arrived'=>'Arrived','in_consultation'=>'In consultation','completed'=>'Completed','cancelled'=>'Cancelled','no_show'=>'No-show'];
    return '<span class="badge badge-' . e($status) . '">' . e($labels[$status] ?? ucfirst($status)) . '</span>';
}
function money(float $value, ?string $currency=null): string { return format_money($value,$currency); }


function app_base_url(): string {
    global $config;
    $configured=rtrim((string)($config['app_url']??''),'/');
    if($configured!=='') return $configured;
    $scheme=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')?'https':'http';
    $host=$_SERVER['HTTP_HOST']??'localhost';
    $dir=rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME']??'/')),'/');
    return $scheme.'://'.$host.$dir;
}

function email_delivery_mode(): string {
    global $config;
    $mode=strtolower(trim((string)($config['postmark_mode']??'')));
    if(!in_array($mode,['test','server','off'],true)){
        $mode=trim((string)($config['postmark_server_token']??''))!==''?'server':'off';
    }
    return $mode;
}
function email_is_test_mode(): bool { return email_delivery_mode()==='test'; }
function email_set_last_error(string $message): void { $GLOBALS['clinivexa_email_last_error']=$message; }
function email_last_error(): string { return (string)($GLOBALS['clinivexa_email_last_error']??''); }
function email_log(string $message,array $context=[],bool $force=false): void {
    global $config;
    if(!$force && empty($config['mail_debug'])) return;
    $dir=__DIR__.DIRECTORY_SEPARATOR.'storage';
    if(!is_dir($dir)) @mkdir($dir,0775,true);
    // Never write API tokens or secrets to this file.
    unset($context['token'],$context['authorization'],$context['secret']);
    $line='['.date('Y-m-d H:i:s').'] '.$message;
    if($context) $line.=' '.json_encode($context,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
    @file_put_contents($dir.DIRECTORY_SEPARATOR.'email.log',$line.PHP_EOL,FILE_APPEND|LOCK_EX);
}
function transactional_reply_to_for_html(string $html): string {
    $category='support';
    if(preg_match('/<!--\s*CX-REPLY-TO:(contact|support|billing)\s*-->/i',$html,$m)) $category=strtolower((string)$m[1]);
    $defaults=['contact'=>'contact@clinivexa.com','support'=>'support@clinivexa.com','billing'=>'billing@clinivexa.com'];
    $key=$category.'_email';
    $replyTo=trim(platform_setting($key,$defaults[$category]??'support@clinivexa.com'));
    if(!filter_var($replyTo,FILTER_VALIDATE_EMAIL)) $replyTo=$defaults[$category]??'support@clinivexa.com';
    return $replyTo;
}
function send_transactional_email(string $to,string $subject,string $html,string $text=''): bool {
    global $config;
    email_set_last_error('');
    if(!filter_var($to,FILTER_VALIDATE_EMAIL)){
        email_set_last_error('Invalid recipient email address.');
        email_log('Invalid recipient',['to'=>$to],true);
        return false;
    }
    $mode=email_delivery_mode();
    if($mode==='off'){
        email_set_last_error('Email delivery is disabled.');
        email_log('Email delivery is disabled',[],true);
        return false;
    }
    $from=trim((string)($config['mail_from']??''));
    $fromName=trim((string)($config['mail_from_name']??'Clinivexa')) ?: 'Clinivexa';
    $stream=trim((string)($config['postmark_message_stream']??'outbound')) ?: 'outbound';
    $replyTo=transactional_reply_to_for_html($html);
    $text=$text!==''?$text:trim(preg_replace('/\s+/',' ',strip_tags(str_replace(['<br>','<br/>','<br />'],"\n",$html))));

    if($mode==='test'){
        // Official Postmark API test token. It validates the request but never delivers.
        $token='POSTMARK_API_TEST';
        if($from==='' || !filter_var($from,FILTER_VALIDATE_EMAIL)) $from='no-reply@example.com';
    }else{
        $token=trim((string)($config['postmark_server_token']??''));
        if($token==='' || $from==='' || !filter_var($from,FILTER_VALIDATE_EMAIL)){
            email_set_last_error('Postmark server mode is missing a token or valid From address.');
            email_log('Postmark server mode is missing token or valid From address',['mode'=>$mode,'from'=>$from],true);
            return false;
        }
    }
    if(!extension_loaded('curl')){
        email_set_last_error('PHP cURL extension is not enabled.');
        email_log('PHP cURL extension is not enabled',[],true);
        return false;
    }

    $payload=json_encode([
        'From'=>$fromName.' <'.$from.'>',
        'To'=>$to,
        'Subject'=>$subject,
        'HtmlBody'=>$html,
        'TextBody'=>$text,
        'ReplyTo'=>$replyTo,
        'MessageStream'=>$stream
    ],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
    if($payload===false){
        email_set_last_error('Could not encode the Postmark payload.');
        email_log('Could not encode Postmark payload',[],true);
        return false;
    }

    $ch=curl_init('https://api.postmarkapp.com/email');
    curl_setopt_array($ch,[
        CURLOPT_POST=>true,
        CURLOPT_POSTFIELDS=>$payload,
        CURLOPT_RETURNTRANSFER=>true,
        CURLOPT_CONNECTTIMEOUT=>10,
        CURLOPT_TIMEOUT=>25,
        CURLOPT_HTTPHEADER=>[
            'Accept: application/json',
            'Content-Type: application/json',
            'X-Postmark-Server-Token: '.$token
        ]
    ]);
    $raw=curl_exec($ch);
    $curlError=curl_error($ch);
    $status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if($raw===false){
        email_set_last_error('Postmark connection failed: '.$curlError);
        email_log('Postmark connection failed',['curl_error'=>$curlError],true);
        return false;
    }
    $result=json_decode((string)$raw,true);
    $errorCode=is_array($result)?(int)($result['ErrorCode']??-1):-1;
    $ok=$status>=200 && $status<300 && ($errorCode===0 || $mode==='test');
    if(!$ok){
        $message=is_array($result)?(string)($result['Message']??'Unknown Postmark error'):'Invalid Postmark response';
        email_set_last_error('Postmark '.$errorCode.': '.$message);
        email_log('Postmark rejected email',[
            'mode'=>$mode,'http_status'=>$status,'error_code'=>$errorCode,
            'message'=>$message,'from'=>$from,'to'=>$to
        ],true);
    }else{
        email_log($mode==='test'?'Postmark test request accepted':'Postmark email accepted',[
            'mode'=>$mode,'http_status'=>$status,'to'=>$to,
            'message_id'=>is_array($result)?(string)($result['MessageID']??''):''
        ]);
    }
    return $ok;
}

function clinivexa_email_shell(string $title,string $bodyHtml,string $preheader='',string $replyCategory='support'): string {
    $safeTitle=htmlspecialchars($title,ENT_QUOTES,'UTF-8');
    $safePre=htmlspecialchars($preheader!==''?$preheader:$title,ENT_QUOTES,'UTF-8');
    $replyCategory=in_array($replyCategory,['contact','support','billing'],true)?$replyCategory:'support';
    $defaults=['contact'=>'contact@clinivexa.com','support'=>'support@clinivexa.com','billing'=>'billing@clinivexa.com'];
    $replyEmail=trim(platform_setting($replyCategory.'_email',$defaults[$replyCategory]));
    if(!filter_var($replyEmail,FILTER_VALIDATE_EMAIL)) $replyEmail=$defaults[$replyCategory];
    $replyLabel=$replyCategory==='billing'?'billing team':($replyCategory==='contact'?'Clinivexa team':'support team');
    $year=date('Y');
    return '<!--CX-REPLY-TO:'.$replyCategory.'--><!doctype html><html><body style="margin:0;padding:0;background:#f4f5fa;font-family:Arial,Helvetica,sans-serif;color:#172033">'
      .'<div style="display:none;max-height:0;overflow:hidden;opacity:0">'.$safePre.'</div>'
      .'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f4f5fa;padding:34px 12px"><tr><td align="center">'
      .'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:640px;background:#ffffff;border-radius:18px;overflow:hidden;box-shadow:0 12px 35px rgba(34,39,70,.08)">'
      .'<tr><td style="padding:28px 34px;background:linear-gradient(135deg,#171c33,#5b3df5);color:#fff"><table role="presentation" cellspacing="0" cellpadding="0"><tr><td style="width:44px;height:44px;border-radius:12px;background:#ffffff;color:#5b3df5;text-align:center;font-weight:900;font-size:17px">CX</td><td style="padding-left:13px"><div style="font-size:20px;font-weight:800">Clinivexa</div><div style="font-size:12px;color:#d9d5ff">The operating system for modern clinics</div></td></tr></table></td></tr>'
      .'<tr><td style="padding:34px"><h1 style="margin:0 0 18px;font-size:28px;line-height:1.2;color:#171c33">'.$safeTitle.'</h1>'.$bodyHtml.'</td></tr>'
      .'<tr><td style="padding:22px 34px;background:#f8f8fc;border-top:1px solid #eceef5;font-size:12px;line-height:1.6;color:#7a8192">This is an automated transactional email from Clinivexa. Replies are routed to our '.$replyLabel.' at <a href="mailto:'.htmlspecialchars($replyEmail,ENT_QUOTES,'UTF-8').'" style="color:#5b3df5;text-decoration:none">'.htmlspecialchars($replyEmail,ENT_QUOTES,'UTF-8').'</a>.<br>&copy; '.$year.' Clinivexa · <a href="'.htmlspecialchars(app_base_url(),ENT_QUOTES,'UTF-8').'" style="color:#5b3df5;text-decoration:none">clinivexa.com</a></td></tr>'
      .'</table></td></tr></table></body></html>';
}

function email_queue_table_available(PDO $pdo): bool {
    static $available=null;
    if($available!==null) return $available;
    try{$pdo->query('SELECT id FROM email_queue LIMIT 1');$available=true;}catch(Throwable $e){$available=false;}
    return $available;
}
function email_queue_retry_delay(int $attempts): int {
    $delays=[300,900,3600,10800,21600,43200,86400];
    return $delays[min(max($attempts-1,0),count($delays)-1)];
}
function queue_transactional_email(PDO $pdo,string $to,string $subject,string $html,string $text='',string $dedupeKey='',?int $clinicId=null,?int $userId=null,string $lastError='',int $attempts=0): bool {
    if(!filter_var($to,FILTER_VALIDATE_EMAIL)) return false;
    if(!email_queue_table_available($pdo)){
        email_log('Email queue table is not installed. Run tools/install_email_queue.php.',['to'=>$to],true);
        return false;
    }
    $now=date('Y-m-d H:i:s');
    $next=date('Y-m-d H:i:s',time()+email_queue_retry_delay(max(1,$attempts)));
    $key=trim($dedupeKey)!==''?substr(trim($dedupeKey),0,190):null;
    $error=$lastError!==''?substr($lastError,0,500):null;
    try{
        $q=$pdo->prepare("INSERT INTO email_queue(clinic_id,user_id,dedupe_key,recipient,subject,html_body,text_body,status,attempts,next_attempt_at,last_error,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE recipient=IF(status='sent',recipient,VALUES(recipient)),subject=IF(status='sent',subject,VALUES(subject)),html_body=IF(status='sent',html_body,VALUES(html_body)),text_body=IF(status='sent',text_body,VALUES(text_body)),attempts=IF(status='sent',attempts,VALUES(attempts)),next_attempt_at=IF(status='sent',next_attempt_at,VALUES(next_attempt_at)),last_error=IF(status='sent',last_error,VALUES(last_error)),updated_at=IF(status='sent',updated_at,VALUES(updated_at)),status=IF(status='sent','sent','pending'),id=LAST_INSERT_ID(id)");
        $q->execute([$clinicId,$userId,$key,$to,$subject,$html,$text!==''?$text:null,'pending',max(0,$attempts),$next,$error,$now,$now]);
        email_log('Transactional email queued',['to'=>$to,'dedupe_key'=>$key]);
        return true;
    }catch(Throwable $e){
        email_log('Could not queue transactional email',['to'=>$to,'error'=>$e->getMessage()],true);
        return false;
    }
}
function send_or_queue_transactional_email(PDO $pdo,string $to,string $subject,string $html,string $text='',string $dedupeKey='',?int $clinicId=null,?int $userId=null): string {
    if(send_transactional_email($to,$subject,$html,$text)) return 'sent';
    $error=email_last_error();
    if(queue_transactional_email($pdo,$to,$subject,$html,$text,$dedupeKey,$clinicId,$userId,$error,1)) return 'queued';
    return 'failed';
}
function process_email_queue(PDO $pdo,int $limit=20): array {
    $summary=['processed'=>0,'sent'=>0,'retry'=>0,'failed'=>0];
    if(!email_queue_table_available($pdo)) return $summary;
    $limit=max(1,min(100,$limit));
    try{$pdo->exec("UPDATE email_queue SET status='retry',updated_at=NOW() WHERE status='processing' AND updated_at < DATE_SUB(NOW(), INTERVAL 20 MINUTE)");}catch(Throwable $e){}
    $rows=$pdo->query("SELECT * FROM email_queue WHERE status IN ('pending','retry') AND next_attempt_at<=NOW() ORDER BY id ASC LIMIT ".$limit)->fetchAll();
    foreach($rows as $row){
        $claim=$pdo->prepare("UPDATE email_queue SET status='processing',updated_at=? WHERE id=? AND status IN ('pending','retry')");
        $claim->execute([date('Y-m-d H:i:s'),$row['id']]);
        if($claim->rowCount()!==1) continue;
        $summary['processed']++;
        if(!empty($row['user_id'])){
            $uq=$pdo->prepare('SELECT active FROM users WHERE id=? LIMIT 1');$uq->execute([(int)$row['user_id']]);$active=$uq->fetchColumn();
            if($active===false || !(int)$active){$now=date('Y-m-d H:i:s');$pdo->prepare("UPDATE email_queue SET status='cancelled',last_error='Recipient account is no longer active.',updated_at=? WHERE id=?")->execute([$now,$row['id']]);continue;}
        }
        $ok=send_transactional_email((string)$row['recipient'],(string)$row['subject'],(string)$row['html_body'],(string)($row['text_body']??''));
        $now=date('Y-m-d H:i:s');
        if($ok){
            $pdo->prepare("UPDATE email_queue SET status='sent',sent_at=?,last_error=NULL,updated_at=? WHERE id=?")->execute([$now,$now,$row['id']]);
            $summary['sent']++;
            continue;
        }
        $attempts=(int)$row['attempts']+1;
        $last=substr(email_last_error()?:'Delivery failed.',0,500);
        if($attempts>=12){
            $pdo->prepare("UPDATE email_queue SET status='failed',attempts=?,last_error=?,updated_at=? WHERE id=?")->execute([$attempts,$last,$now,$row['id']]);
            $summary['failed']++;
        }else{
            $next=date('Y-m-d H:i:s',time()+email_queue_retry_delay($attempts));
            $pdo->prepare("UPDATE email_queue SET status='retry',attempts=?,next_attempt_at=?,last_error=?,updated_at=? WHERE id=?")->execute([$attempts,$next,$last,$now,$row['id']]);
            $summary['retry']++;
        }
    }
    return $summary;
}

function cancel_queued_clinic_onboarding(PDO $pdo,int $clinicId,string $exceptKey=''): void {
    if(!email_queue_table_available($pdo)) return;
    try{
        if($exceptKey!==''){
            $q=$pdo->prepare("UPDATE email_queue SET status='cancelled',last_error='Superseded by a newer Clinivexa setup message.',updated_at=? WHERE clinic_id=? AND dedupe_key LIKE 'clinic-onboarding:%' AND dedupe_key<>? AND status IN ('pending','retry','processing','failed')");
            $q->execute([date('Y-m-d H:i:s'),$clinicId,$exceptKey]);
        }else{
            $q=$pdo->prepare("UPDATE email_queue SET status='cancelled',last_error='Stripe setup completed; onboarding link no longer needed.',updated_at=? WHERE clinic_id=? AND dedupe_key LIKE 'clinic-onboarding:%' AND status IN ('pending','retry','processing','failed')");
            $q->execute([date('Y-m-d H:i:s'),$clinicId]);
        }
    }catch(Throwable $e){email_log('Could not cancel superseded onboarding email',['clinic_id'=>$clinicId,'error'=>$e->getMessage()],true);}
}

function send_clinic_onboarding_email(PDO $pdo,int $clinicId,string $paymentUrl): string {
    $q=$pdo->prepare("SELECT c.name,c.currency,c.locale,c.billing_cycle,p.name plan_name,p.monthly_price,p.annual_price,u.id owner_id,u.name owner_name,u.username owner_username,u.email owner_email,u.language owner_language FROM clinics c LEFT JOIN plans p ON p.id=c.plan_id LEFT JOIN users u ON u.clinic_id=c.id AND u.role='owner' WHERE c.id=? ORDER BY u.id LIMIT 1");
    $q->execute([$clinicId]);$r=$q->fetch();
    if(!$r||!filter_var((string)$r['owner_email'],FILTER_VALIDATE_EMAIL)||$paymentUrl==='')return 'failed';
    $lang=valid_locale((string)($r['owner_language']??$r['locale']??'en'));
    $copy=[
      'en'=>['subject'=>'Complete your Clinivexa setup','hello'=>'Welcome to Clinivexa','intro'=>'Your clinic workspace has been created. Complete secure Stripe Checkout to activate your 30-day free trial.','button'=>'Continue secure setup','note'=>'Stripe securely saves your payment method. Your subscription begins with a 30-day free trial and then renews automatically on the billing cycle you selected.','login'=>'Your Clinivexa username'],
      'es'=>['subject'=>'Completa la configuración de Clinivexa','hello'=>'Bienvenido a Clinivexa','intro'=>'El espacio de trabajo de tu clínica fue creado. Completa el Checkout seguro de Stripe para activar tu prueba gratuita de 30 días.','button'=>'Continuar configuración segura','note'=>'Stripe guarda de forma segura tu método de pago. La suscripción comienza con una prueba gratuita de 30 días y después se renueva automáticamente según el ciclo elegido.','login'=>'Tu usuario de Clinivexa'],
      'fr'=>['subject'=>'Terminez la configuration de Clinivexa','hello'=>'Bienvenue sur Clinivexa','intro'=>'L’espace de travail de votre clinique a été créé. Terminez le paiement sécurisé Stripe pour activer votre essai gratuit de 30 jours.','button'=>'Continuer la configuration sécurisée','note'=>'Stripe enregistre votre moyen de paiement de façon sécurisée. Votre abonnement commence par un essai gratuit de 30 jours, puis se renouvelle automatiquement selon le cycle choisi.','login'=>'Votre nom d’utilisateur Clinivexa'],
      'it'=>['subject'=>'Completa la configurazione di Clinivexa','hello'=>'Benvenuto in Clinivexa','intro'=>'Lo spazio di lavoro della clinica è stato creato. Completa il Checkout sicuro di Stripe per attivare la prova gratuita di 30 giorni.','button'=>'Continua la configurazione sicura','note'=>'Stripe salva in modo sicuro il metodo di pagamento. L’abbonamento inizia con una prova gratuita di 30 giorni e poi si rinnova automaticamente secondo il ciclo scelto.','login'=>'Il tuo nome utente Clinivexa'],
      'el'=>['subject'=>'Ολοκληρώστε τη ρύθμιση του Clinivexa','hello'=>'Καλώς ήρθατε στο Clinivexa','intro'=>'Ο χώρος εργασίας της κλινικής σας δημιουργήθηκε. Ολοκληρώστε το ασφαλές Stripe Checkout για να ενεργοποιήσετε τη δωρεάν δοκιμή 30 ημερών.','button'=>'Συνέχεια ασφαλούς ρύθμισης','note'=>'Η Stripe αποθηκεύει με ασφάλεια τη μέθοδο πληρωμής σας. Η συνδρομή ξεκινά με δωρεάν δοκιμή 30 ημερών και στη συνέχεια ανανεώνεται αυτόματα.','login'=>'Το όνομα χρήστη Clinivexa'],
      'ar'=>['subject'=>'أكمل إعداد Clinivexa','hello'=>'مرحبًا بك في Clinivexa','intro'=>'تم إنشاء مساحة عمل عيادتك. أكمل عملية Stripe الآمنة لتفعيل التجربة المجانية لمدة 30 يومًا.','button'=>'متابعة الإعداد الآمن','note'=>'يحفظ Stripe وسيلة الدفع بشكل آمن. يبدأ الاشتراك بتجربة مجانية لمدة 30 يومًا ثم يتجدد تلقائيًا حسب دورة الفوترة التي اخترتها.','login'=>'اسم مستخدم Clinivexa'],
      'pt'=>['subject'=>'Conclua a configuração do Clinivexa','hello'=>'Bem-vindo ao Clinivexa','intro'=>'O espaço de trabalho da sua clínica foi criado. Conclua o Checkout seguro da Stripe para ativar o teste gratuito de 30 dias.','button'=>'Continuar configuração segura','note'=>'A Stripe guarda o método de pagamento com segurança. A assinatura começa com um teste gratuito de 30 dias e depois renova automaticamente conforme o ciclo escolhido.','login'=>'Seu usuário Clinivexa']
    ];
    $t=$copy[$lang]??$copy['en'];
    $cycle=(string)($r['billing_cycle']??'monthly');$price=$cycle==='annual'?(float)$r['annual_price']:(float)$r['monthly_price'];$currency='USD';
    $body='<p style="font-size:16px;line-height:1.7;color:#4f586b;margin:0 0 20px">'.htmlspecialchars($t['intro'],ENT_QUOTES,'UTF-8').'</p>'
      .'<div style="background:#f6f5ff;border:1px solid #e7e3ff;padding:18px;border-radius:14px;margin:22px 0"><div style="font-size:17px;font-weight:800;color:#1d2440">'.htmlspecialchars((string)$r['name'],ENT_QUOTES,'UTF-8').'</div><div style="margin-top:7px;color:#697187;font-size:14px">'.htmlspecialchars((string)$r['plan_name'],ENT_QUOTES,'UTF-8').' · '.htmlspecialchars(translate_plain_text(ucfirst($cycle),$lang),ENT_QUOTES,'UTF-8').' · '.htmlspecialchars(format_money($price,$currency),ENT_QUOTES,'UTF-8').'</div><div style="margin-top:9px;font-size:14px">'.htmlspecialchars($t['login'],ENT_QUOTES,'UTF-8').': <strong>'.htmlspecialchars((string)$r['owner_username'],ENT_QUOTES,'UTF-8').'</strong></div></div>'
      .'<p style="margin:24px 0"><a href="'.htmlspecialchars($paymentUrl,ENT_QUOTES,'UTF-8').'" style="display:inline-block;background:#5b3df5;color:#fff;text-decoration:none;padding:14px 22px;border-radius:10px;font-weight:800">'.htmlspecialchars($t['button'],ENT_QUOTES,'UTF-8').'</a></p>'
      .'<p style="font-size:14px;line-height:1.7;color:#687086">'.htmlspecialchars($t['note'],ENT_QUOTES,'UTF-8').'</p>';
    $html=clinivexa_email_shell($t['hello'],$body,$t['intro']);
    $key='clinic-onboarding:'.$clinicId.':'.sha1($paymentUrl);
    cancel_queued_clinic_onboarding($pdo,$clinicId,$key);
    return send_or_queue_transactional_email($pdo,(string)$r['owner_email'],$t['subject'],$html,'',$key,$clinicId,(int)$r['owner_id']);
}

function send_clinic_trial_ready_email(PDO $pdo,int $clinicId,string $subscriptionId=''): string {
    $q=$pdo->prepare("SELECT c.name,c.locale,c.billing_cycle,c.subscription_status,c.trial_ends_at,c.current_period_end,c.stripe_subscription_id,p.name plan_name,u.id owner_id,u.name owner_name,u.username owner_username,u.email owner_email,u.language owner_language FROM clinics c LEFT JOIN plans p ON p.id=c.plan_id LEFT JOIN users u ON u.clinic_id=c.id AND u.role='owner' WHERE c.id=? ORDER BY u.id LIMIT 1");
    $q->execute([$clinicId]);$r=$q->fetch();
    if(!$r||!filter_var((string)$r['owner_email'],FILTER_VALIDATE_EMAIL))return 'failed';
    $lang=valid_locale((string)($r['owner_language']??$r['locale']??'en'));
    $copy=[
      'en'=>['subject'=>'Your Clinivexa account is ready','title'=>'Your clinic is ready','intro'=>'Your Stripe setup is complete and your Clinivexa workspace is ready to use.','button'=>'Open Clinivexa','trial'=>'Free trial ends','renewal'=>'Next billing date','login'=>'Username','security'=>'For your security, Clinivexa never emails passwords.'],
      'es'=>['subject'=>'Tu cuenta de Clinivexa está lista','title'=>'Tu clínica está lista','intro'=>'La configuración de Stripe está completa y tu espacio de trabajo de Clinivexa ya está listo para usarse.','button'=>'Abrir Clinivexa','trial'=>'La prueba gratuita termina','renewal'=>'Próxima fecha de cobro','login'=>'Usuario','security'=>'Por tu seguridad, Clinivexa nunca envía contraseñas por correo.'],
      'fr'=>['subject'=>'Votre compte Clinivexa est prêt','title'=>'Votre clinique est prête','intro'=>'Votre configuration Stripe est terminée et votre espace Clinivexa est prêt à être utilisé.','button'=>'Ouvrir Clinivexa','trial'=>'Fin de l’essai gratuit','renewal'=>'Prochaine date de facturation','login'=>'Nom d’utilisateur','security'=>'Pour votre sécurité, Clinivexa n’envoie jamais de mot de passe par courriel.'],
      'it'=>['subject'=>'Il tuo account Clinivexa è pronto','title'=>'La tua clinica è pronta','intro'=>'La configurazione Stripe è completa e lo spazio Clinivexa è pronto per essere utilizzato.','button'=>'Apri Clinivexa','trial'=>'Fine prova gratuita','renewal'=>'Prossima data di fatturazione','login'=>'Nome utente','security'=>'Per la tua sicurezza, Clinivexa non invia mai password via email.'],
      'el'=>['subject'=>'Ο λογαριασμός Clinivexa είναι έτοιμος','title'=>'Η κλινική σας είναι έτοιμη','intro'=>'Η ρύθμιση Stripe ολοκληρώθηκε και ο χώρος Clinivexa είναι έτοιμος για χρήση.','button'=>'Άνοιγμα Clinivexa','trial'=>'Λήξη δωρεάν δοκιμής','renewal'=>'Επόμενη ημερομηνία χρέωσης','login'=>'Όνομα χρήστη','security'=>'Για την ασφάλειά σας, το Clinivexa δεν στέλνει ποτέ κωδικούς πρόσβασης μέσω email.'],
      'ar'=>['subject'=>'حساب Clinivexa جاهز','title'=>'عيادتك جاهزة','intro'=>'اكتمل إعداد Stripe وأصبحت مساحة Clinivexa جاهزة للاستخدام.','button'=>'فتح Clinivexa','trial'=>'تنتهي التجربة المجانية','renewal'=>'تاريخ الفوترة التالي','login'=>'اسم المستخدم','security'=>'لحمايتك، لا يرسل Clinivexa كلمات المرور عبر البريد الإلكتروني.'],
      'pt'=>['subject'=>'Sua conta Clinivexa está pronta','title'=>'Sua clínica está pronta','intro'=>'A configuração da Stripe foi concluída e seu espaço Clinivexa está pronto para uso.','button'=>'Abrir Clinivexa','trial'=>'Fim do teste gratuito','renewal'=>'Próxima data de cobrança','login'=>'Usuário','security'=>'Para sua segurança, a Clinivexa nunca envia senhas por email.']
    ];
    $t=$copy[$lang]??$copy['en'];
    $dateLabel=(string)($r['subscription_status']??'')==='trial'?$t['trial']:$t['renewal'];
    $dateValue=(string)($r['subscription_status']??'')==='trial'?(string)($r['trial_ends_at']??''):(string)($r['current_period_end']??'');
    $loginUrl=app_base_url().'/index.php?page=login';
    $body='<p style="font-size:16px;line-height:1.7;color:#4f586b;margin:0 0 20px">'.htmlspecialchars($t['intro'],ENT_QUOTES,'UTF-8').'</p>'
      .'<div style="background:#f6f5ff;border:1px solid #e7e3ff;padding:18px;border-radius:14px;margin:22px 0"><div style="font-size:17px;font-weight:800;color:#1d2440">'.htmlspecialchars((string)$r['name'],ENT_QUOTES,'UTF-8').'</div><div style="margin-top:7px;color:#697187;font-size:14px">'.htmlspecialchars((string)$r['plan_name'],ENT_QUOTES,'UTF-8').' · '.htmlspecialchars(translate_plain_text(ucfirst((string)$r['billing_cycle']),$lang),ENT_QUOTES,'UTF-8').'</div><div style="margin-top:9px;font-size:14px">'.htmlspecialchars($t['login'],ENT_QUOTES,'UTF-8').': <strong>'.htmlspecialchars((string)$r['owner_username'],ENT_QUOTES,'UTF-8').'</strong></div>'.($dateValue!==''?'<div style="margin-top:6px;font-size:14px">'.htmlspecialchars($dateLabel,ENT_QUOTES,'UTF-8').': <strong>'.htmlspecialchars($dateValue,ENT_QUOTES,'UTF-8').'</strong></div>':'').'</div>'
      .'<p style="margin:24px 0"><a href="'.htmlspecialchars($loginUrl,ENT_QUOTES,'UTF-8').'" style="display:inline-block;background:#5b3df5;color:#fff;text-decoration:none;padding:14px 22px;border-radius:10px;font-weight:800">'.htmlspecialchars($t['button'],ENT_QUOTES,'UTF-8').'</a></p>'
      .'<p style="font-size:13px;line-height:1.7;color:#7a8192">'.htmlspecialchars($t['security'],ENT_QUOTES,'UTF-8').'</p>';
    $html=clinivexa_email_shell($t['title'],$body,$t['intro']);
    cancel_queued_clinic_onboarding($pdo,$clinicId);
    $sid=$subscriptionId!==''?$subscriptionId:(string)($r['stripe_subscription_id']??'current');
    $key='clinic-ready:'.$clinicId.':'.substr(preg_replace('/[^A-Za-z0-9_-]/','',$sid)?:'current',0,120);
    return send_or_queue_transactional_email($pdo,(string)$r['owner_email'],$t['subject'],$html,'',$key,$clinicId,(int)$r['owner_id']);
}

function send_user_account_created_email(PDO $pdo,int $userId): string {
    $q=$pdo->prepare("SELECT u.id,u.name,u.username,u.email,u.role,u.language,u.active,c.id clinic_id,c.name clinic_name,c.locale clinic_locale FROM users u LEFT JOIN clinics c ON c.id=u.clinic_id WHERE u.id=? LIMIT 1");
    $q->execute([$userId]);$r=$q->fetch();
    if(!$r || !(int)$r['active'] || !filter_var((string)$r['email'],FILTER_VALIDATE_EMAIL) || !(int)$r['clinic_id']) return 'failed';
    $lang=valid_locale((string)($r['language']??$r['clinic_locale']??'en'));
    $copy=[
      'en'=>['subject'=>'Your Clinivexa account has been created','title'=>'Welcome to Clinivexa','intro'=>'Your clinic administrator created a Clinivexa account for you.','button'=>'Log in to Clinivexa','login'=>'Username','role'=>'Role','password'=>'Use the temporary password provided by your clinic administrator. You will be asked to change it after signing in.','security'=>'Clinivexa never sends passwords by email.'],
      'es'=>['subject'=>'Tu cuenta de Clinivexa fue creada','title'=>'Bienvenido a Clinivexa','intro'=>'El administrador de tu clínica creó una cuenta de Clinivexa para ti.','button'=>'Iniciar sesión en Clinivexa','login'=>'Usuario','role'=>'Rol','password'=>'Usa la contraseña temporal que te proporcionó el administrador de tu clínica. Se te pedirá cambiarla después de iniciar sesión.','security'=>'Clinivexa nunca envía contraseñas por correo.'],
      'fr'=>['subject'=>'Votre compte Clinivexa a été créé','title'=>'Bienvenue sur Clinivexa','intro'=>'L’administrateur de votre clinique a créé un compte Clinivexa pour vous.','button'=>'Se connecter à Clinivexa','login'=>'Nom d’utilisateur','role'=>'Rôle','password'=>'Utilisez le mot de passe temporaire fourni par l’administrateur de votre clinique. Vous devrez le modifier après la connexion.','security'=>'Clinivexa n’envoie jamais de mots de passe par courriel.'],
      'it'=>['subject'=>'Il tuo account Clinivexa è stato creato','title'=>'Benvenuto in Clinivexa','intro'=>'L’amministratore della clinica ha creato un account Clinivexa per te.','button'=>'Accedi a Clinivexa','login'=>'Nome utente','role'=>'Ruolo','password'=>'Usa la password temporanea fornita dall’amministratore della clinica. Ti verrà chiesto di cambiarla dopo l’accesso.','security'=>'Clinivexa non invia mai password via email.'],
      'el'=>['subject'=>'Ο λογαριασμός Clinivexa δημιουργήθηκε','title'=>'Καλώς ήρθατε στο Clinivexa','intro'=>'Ο διαχειριστής της κλινικής σας δημιούργησε λογαριασμό Clinivexa.','button'=>'Σύνδεση στο Clinivexa','login'=>'Όνομα χρήστη','role'=>'Ρόλος','password'=>'Χρησιμοποιήστε τον προσωρινό κωδικό που σας έδωσε ο διαχειριστής της κλινικής. Θα σας ζητηθεί να τον αλλάξετε μετά τη σύνδεση.','security'=>'Το Clinivexa δεν στέλνει ποτέ κωδικούς πρόσβασης μέσω email.'],
      'ar'=>['subject'=>'تم إنشاء حساب Clinivexa الخاص بك','title'=>'مرحبًا بك في Clinivexa','intro'=>'أنشأ مسؤول العيادة حساب Clinivexa لك.','button'=>'تسجيل الدخول إلى Clinivexa','login'=>'اسم المستخدم','role'=>'الدور','password'=>'استخدم كلمة المرور المؤقتة التي قدمها مسؤول العيادة. سيُطلب منك تغييرها بعد تسجيل الدخول.','security'=>'لا يرسل Clinivexa كلمات المرور عبر البريد الإلكتروني.'],
      'pt'=>['subject'=>'Sua conta Clinivexa foi criada','title'=>'Bem-vindo ao Clinivexa','intro'=>'O administrador da sua clínica criou uma conta Clinivexa para você.','button'=>'Entrar no Clinivexa','login'=>'Usuário','role'=>'Função','password'=>'Use a senha temporária fornecida pelo administrador da clínica. Você deverá alterá-la após entrar.','security'=>'A Clinivexa nunca envia senhas por email.']
    ];
    $t=$copy[$lang]??$copy['en'];$loginUrl=app_base_url().'/index.php?page=login';
    $body='<p style="font-size:16px;line-height:1.7;color:#4f586b;margin:0 0 20px">'.htmlspecialchars($t['intro'],ENT_QUOTES,'UTF-8').'</p>'
      .'<div style="background:#f6f5ff;border:1px solid #e7e3ff;padding:18px;border-radius:14px;margin:22px 0"><div style="font-size:17px;font-weight:800;color:#1d2440">'.htmlspecialchars((string)$r['clinic_name'],ENT_QUOTES,'UTF-8').'</div><div style="margin-top:9px;font-size:14px">'.htmlspecialchars($t['login'],ENT_QUOTES,'UTF-8').': <strong>'.htmlspecialchars((string)$r['username'],ENT_QUOTES,'UTF-8').'</strong></div><div style="margin-top:6px;font-size:14px">'.htmlspecialchars($t['role'],ENT_QUOTES,'UTF-8').': <strong>'.htmlspecialchars(ucwords(str_replace('_',' ',(string)$r['role'])),ENT_QUOTES,'UTF-8').'</strong></div></div>'
      .'<p style="font-size:14px;line-height:1.7;color:#687086">'.htmlspecialchars($t['password'],ENT_QUOTES,'UTF-8').'</p>'
      .'<p style="margin:24px 0"><a href="'.htmlspecialchars($loginUrl,ENT_QUOTES,'UTF-8').'" style="display:inline-block;background:#5b3df5;color:#fff;text-decoration:none;padding:14px 22px;border-radius:10px;font-weight:800">'.htmlspecialchars($t['button'],ENT_QUOTES,'UTF-8').'</a></p>'
      .'<p style="font-size:13px;line-height:1.7;color:#7a8192">'.htmlspecialchars($t['security'],ENT_QUOTES,'UTF-8').'</p>';
    $html=clinivexa_email_shell($t['title'],$body,$t['intro']);
    return send_or_queue_transactional_email($pdo,(string)$r['email'],$t['subject'],$html,'','user-account-created:'.$userId,(int)$r['clinic_id'],$userId);
}

function stripe_configured(): bool { global $config; return trim((string)($config['stripe_secret_key']??''))!==''; }
function stripe_connect_configured(): bool {
    global $config;
    return stripe_configured() && trim((string)($config['stripe_connect_client_id']??''))!=='';
}
function stripe_connect_return_uri(): string {
    global $config;
    $configured=trim((string)($config['stripe_connect_redirect_uri']??''));
    return $configured!=='' ? $configured : app_base_url().'/index.php?page=stripe_connect_callback';
}
function stripe_api_request(string $method,string $path,array $params=[],?string $connectedAccountId=null): array {
    global $config;
    if(!stripe_configured()) throw new RuntimeException('Stripe is not configured. Add your Stripe platform secret key in the private production configuration.');
    if(!extension_loaded('curl')) throw new RuntimeException('PHP cURL is not enabled. Install/enable the PHP cURL extension.');
    $url='https://api.stripe.com/v1/'.ltrim($path,'/');
    $headers=['Authorization: Bearer '.$config['stripe_secret_key']];
    if($connectedAccountId!==null && $connectedAccountId!=='')$headers[]='Stripe-Account: '.$connectedAccountId;
    $ch=curl_init();
    $opts=[CURLOPT_URL=>$url,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>30,CURLOPT_HTTPHEADER=>$headers];
    $method=strtoupper($method);
    if($method==='POST'){$opts[CURLOPT_POST]=true;$opts[CURLOPT_POSTFIELDS]=http_build_query($params);}
    elseif($method!=='GET'){$opts[CURLOPT_CUSTOMREQUEST]=$method;if($params)$opts[CURLOPT_POSTFIELDS]=http_build_query($params);}
    elseif($params){$opts[CURLOPT_URL]=$url.'?'.http_build_query($params);}
    curl_setopt_array($ch,$opts);$raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$err=curl_error($ch);curl_close($ch);
    if($raw===false) throw new RuntimeException('Stripe connection failed: '.$err);
    $data=json_decode($raw,true);if(!is_array($data))throw new RuntimeException('Stripe returned an invalid response.');
    if($status<200||$status>=300)throw new RuntimeException((string)($data['error']['message']??'Stripe request failed.'));
    return $data;
}

function platform_stripe_configured(): bool { return stripe_configured(); }
function saas_payment_request(PDO $pdo,int $id): array {
    $q=$pdo->prepare('SELECT r.*,c.name clinic_name,c.email clinic_email,p.name plan_name FROM saas_payment_requests r JOIN clinics c ON c.id=r.clinic_id LEFT JOIN plans p ON p.id=r.plan_id WHERE r.id=? LIMIT 1');$q->execute([$id]);return $q->fetch()?:[];
}
function latest_saas_payment_request(PDO $pdo,int $clinicId): array {
    try{$q=$pdo->prepare('SELECT * FROM saas_payment_requests WHERE clinic_id=? ORDER BY id DESC LIMIT 1');$q->execute([$clinicId]);return $q->fetch()?:[];}catch(Throwable $e){return [];}
}
function create_saas_subscription_checkout(PDO $pdo,int $clinicId,string $cycle,int $createdBy=0,int $trialDays=0,string $promotionCode=''): array {
    if(!platform_stripe_configured())throw new RuntimeException('Clinivexa Stripe is not configured. Add your platform Stripe secret key in the private production configuration.');
    if(!in_array($cycle,['monthly','annual'],true))$cycle='monthly';$trialDays=max(0,min(730,$trialDays));
    $q=$pdo->prepare("SELECT c.*,p.name plan_name,p.monthly_price,p.annual_price,(SELECT u.email FROM users u WHERE u.clinic_id=c.id AND u.role='owner' ORDER BY u.id LIMIT 1) owner_email FROM clinics c JOIN plans p ON p.id=c.plan_id WHERE c.id=?");$q->execute([$clinicId]);$clinic=$q->fetch();if(!$clinic)throw new RuntimeException('Clinic or subscription plan not found.');
    if(!empty($clinic['stripe_subscription_id'])){
        try{$existing=stripe_api_request('GET','subscriptions/'.rawurlencode((string)$clinic['stripe_subscription_id']));if(in_array((string)($existing['status']??''),['active','trialing','past_due','unpaid','incomplete'],true))throw new RuntimeException('This clinic already has a Stripe subscription. Use Manage billing to update the payment method or cancel the subscription.');}
        catch(RuntimeException $e){if(str_contains($e->getMessage(),'already has a Stripe subscription'))throw $e;}
    }
    $amount=$cycle==='annual'?(float)$clinic['annual_price']:(float)$clinic['monthly_price'];if($amount<=0)throw new RuntimeException('This plan has no payable Stripe price.');
    $promotionCode=trim($promotionCode);$promotionId='';
    if($promotionCode!==''){
        if(mb_strlen($promotionCode)>100)throw new RuntimeException('The promotion code is too long.');
        $promotionList=stripe_api_request('GET','promotion_codes',['code'=>$promotionCode,'active'=>'true','limit'=>'1']);
        $promotion=$promotionList['data'][0]??null;
        if(!is_array($promotion)||empty($promotion['id']))throw new RuntimeException('That promotion code is invalid or inactive. In Stripe, create an active Promotion Code from your Coupon and enter its customer-facing code.');
        $promotionId=(string)$promotion['id'];
    }
    // Clinivexa SaaS plans are priced in USD. The clinic profile currency remains its operational/patient-billing currency.
    $currency='usd';$checkoutLang=current_language();$stripeLocale=in_array($checkoutLang,['en','es','fr','it','pt'],true)?$checkoutLang:'auto';$now=date('Y-m-d H:i:s');
    $pdo->prepare('INSERT INTO saas_payment_requests(clinic_id,plan_id,billing_cycle,amount,currency,status,created_by,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$clinicId,$clinic['plan_id'],$cycle,$amount,strtoupper($currency),'pending',$createdBy?:null,$now,$now]);$rid=(int)$pdo->lastInsertId();
    try{
        global $config;
        $params=['mode'=>'subscription','success_url'=>app_base_url().'/index.php?page=saas_payment_success&session_id={CHECKOUT_SESSION_ID}&lang='.rawurlencode($checkoutLang),'cancel_url'=>app_base_url().'/index.php?page=saas_payment_cancel&request_id='.$rid.'&lang='.rawurlencode($checkoutLang),'locale'=>$stripeLocale,'client_reference_id'=>(string)$rid,'payment_method_collection'=>'always','billing_address_collection'=>'required','metadata[clinivexa_type]'=>'saas_subscription','metadata[clinivexa_request_id]'=>(string)$rid,'metadata[clinic_id]'=>(string)$clinicId,'metadata[plan_id]'=>(string)$clinic['plan_id'],'metadata[billing_cycle]'=>$cycle,'subscription_data[metadata][clinivexa_type]'=>'saas_subscription','subscription_data[metadata][clinic_id]'=>(string)$clinicId,'subscription_data[metadata][plan_id]'=>(string)$clinic['plan_id'],'subscription_data[metadata][billing_cycle]'=>$cycle,'line_items[0][quantity]'=>'1','line_items[0][price_data][currency]'=>$currency,'line_items[0][price_data][unit_amount]'=>(string)round($amount*100),'line_items[0][price_data][recurring][interval]'=>$cycle==='annual'?'year':'month','line_items[0][price_data][product_data][name]'=>'Clinivexa · '.$clinic['plan_name'].' plan'];
        if($promotionId!=='')$params['discounts[0][promotion_code]']=$promotionId;else $params['allow_promotion_codes']='true';
        if(!array_key_exists('stripe_adaptive_pricing',$config)||!empty($config['stripe_adaptive_pricing']))$params['adaptive_pricing[enabled]']='true';
        if($trialDays>0){$params['subscription_data[trial_period_days]']=(string)$trialDays;$params['subscription_data[trial_settings][end_behavior][missing_payment_method]']='cancel';}
        if(!empty($config['stripe_require_terms']))$params['consent_collection[terms_of_service]']='required';
        if(!empty($clinic['stripe_customer_id']))$params['customer']=$clinic['stripe_customer_id'];else{$customerEmail=(string)($clinic['owner_email']??$clinic['email']??'');if($customerEmail!==''&&filter_var($customerEmail,FILTER_VALIDATE_EMAIL))$params['customer_email']=$customerEmail;}
        try{$session=stripe_api_request('POST','checkout/sessions',$params);}catch(Throwable $stripeError){
            // Older Stripe API versions/accounts may reject the per-session Adaptive Pricing flag. Retry safely in USD.
            if(stripos($stripeError->getMessage(),'adaptive')!==false || stripos($stripeError->getMessage(),'pricing')!==false){unset($params['adaptive_pricing[enabled]']);$session=stripe_api_request('POST','checkout/sessions',$params);}else throw $stripeError;
        }
        $pdo->prepare('UPDATE saas_payment_requests SET stripe_session_id=?,payment_url=?,stripe_customer_id=?,stripe_subscription_id=?,expires_at=?,updated_at=? WHERE id=?')->execute([$session['id']??null,$session['url']??null,$session['customer']??null,$session['subscription']??null,isset($session['expires_at'])?date('Y-m-d H:i:s',(int)$session['expires_at']):null,$now,$rid]);
        audit('saas_stripe_checkout_created','clinic',$clinicId,money($amount,strtoupper($currency)).' · '.$cycle.' recurring'.($trialDays?' · '.$trialDays.'-day trial':'').($promotionId!==''?' · promotion code applied':''));return saas_payment_request($pdo,$rid);
    }catch(Throwable $e){$pdo->prepare("UPDATE saas_payment_requests SET status='failed',failure_message=?,updated_at=? WHERE id=?")->execute([$e->getMessage(),$now,$rid]);throw $e;}
}
function stripe_subscription_period_end(array $subscription): ?string {
    $ts=(int)($subscription['current_period_end']??0);if(!$ts&&isset($subscription['items']['data'][0]['current_period_end']))$ts=(int)$subscription['items']['data'][0]['current_period_end'];return $ts?date('Y-m-d',$ts):null;
}
function stripe_subscription_trial_end(array $subscription): ?string { $ts=(int)($subscription['trial_end']??0); return $ts?date('Y-m-d',$ts):null; }
function complete_saas_subscription_from_session(PDO $pdo,array $session): bool {
    if(($session['metadata']['clinivexa_type']??'')!=='saas_subscription')return false;
    $rid=(int)($session['metadata']['clinivexa_request_id']??$session['client_reference_id']??0);if($rid<1)return false;
    $pdo->beginTransaction();
    try{
        $q=$pdo->prepare('SELECT * FROM saas_payment_requests WHERE id=? FOR UPDATE');$q->execute([$rid]);$req=$q->fetch();
        if(!$req){$pdo->rollBack();return false;}
        $clinicId=(int)$req['clinic_id'];
        if(in_array((string)$req['status'],['paid','trialing','active'],true)){
            $knownSubscription=(string)($req['stripe_subscription_id']??'');
            $pdo->commit();
            try{send_clinic_trial_ready_email($pdo,$clinicId,$knownSubscription);}catch(Throwable $mailError){email_log('Could not prepare trial-ready email',['clinic_id'=>$clinicId,'error'=>$mailError->getMessage()],true);}
            return true;
        }
        if(($session['status']??'')!=='complete'){$pdo->rollBack();return false;}
        $subscriptionId=is_string($session['subscription']??null)?$session['subscription']:(string)($session['subscription']['id']??'');
        $customerId=is_string($session['customer']??null)?$session['customer']:(string)($session['customer']['id']??'');
        if($subscriptionId==='')throw new RuntimeException('Stripe subscription ID is missing.');
        $sub=stripe_api_request('GET','subscriptions/'.rawurlencode($subscriptionId));
        $periodEnd=stripe_subscription_period_end($sub);$trialEnd=stripe_subscription_trial_end($sub);$stripeStatus=(string)($sub['status']??'');
        $accessStatus=$stripeStatus==='trialing'?'trial':'active';$requestStatus=$stripeStatus==='trialing'?'trialing':'active';$now=date('Y-m-d H:i:s');
        $pdo->prepare('UPDATE clinics SET stripe_customer_id=?,stripe_subscription_id=?,billing_cycle=?,subscription_status=?,trial_ends_at=?,current_period_end=?,cancel_at_period_end=?,updated_at=? WHERE id=?')->execute([$customerId?:null,$subscriptionId,$req['billing_cycle'],$accessStatus,$trialEnd,$periodEnd,!empty($sub['cancel_at_period_end'])?1:0,$now,$clinicId]);
        $pdo->prepare("UPDATE saas_payment_requests SET status=?,stripe_customer_id=?,stripe_subscription_id=?,updated_at=? WHERE id=?")->execute([$requestStatus,$customerId?:null,$subscriptionId,$now,$rid]);
        // Billing revenue is recorded from Stripe invoice webhooks so the first charge and every renewal use the same source of truth.
        $pdo->commit();
        try{send_clinic_trial_ready_email($pdo,$clinicId,$subscriptionId);}catch(Throwable $mailError){email_log('Could not prepare trial-ready email',['clinic_id'=>$clinicId,'error'=>$mailError->getMessage()],true);}
        return true;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function sync_platform_subscription(PDO $pdo,string $subscriptionId,string $eventStatus=''): void {
    if($subscriptionId==='')return;$sub=stripe_api_request('GET','subscriptions/'.rawurlencode($subscriptionId));$q=$pdo->prepare('SELECT id FROM clinics WHERE stripe_subscription_id=? LIMIT 1');$q->execute([$subscriptionId]);$cid=(int)$q->fetchColumn();if(!$cid)return;
    $stripeStatus=(string)($sub['status']??$eventStatus);$status=match($stripeStatus){'trialing'=>'trial','active'=>'active','past_due','unpaid','incomplete'=>'past_due','canceled'=>'cancelled',default=>'active'};$pdo->prepare('UPDATE clinics SET subscription_status=?,trial_ends_at=?,current_period_end=?,cancel_at_period_end=?,updated_at=? WHERE id=?')->execute([$status,stripe_subscription_trial_end($sub),stripe_subscription_period_end($sub),!empty($sub['cancel_at_period_end'])?1:0,date('Y-m-d H:i:s'),$cid]);
}
function stripe_invoice_subscription_id(array $invoice): string {
    $sub=$invoice['subscription']??'';if(is_string($sub)&&$sub!=='')return $sub;if(is_array($sub)&&!empty($sub['id']))return (string)$sub['id'];
    $parent=$invoice['parent']['subscription_details']['subscription']??'';if(is_string($parent))return $parent;if(is_array($parent)&&!empty($parent['id']))return (string)$parent['id'];return '';
}
function record_saas_invoice_event(PDO $pdo,array $invoice,bool $paid): void {
    $invoiceId=(string)($invoice['id']??'');if($invoiceId==='')return;$subscriptionId=stripe_invoice_subscription_id($invoice);$customerId=is_string($invoice['customer']??null)?(string)$invoice['customer']:(string)($invoice['customer']['id']??'');
    $q=$pdo->prepare('SELECT id FROM clinics WHERE (stripe_subscription_id=? AND ?<>"") OR (stripe_customer_id=? AND ?<>"") ORDER BY stripe_subscription_id=? DESC LIMIT 1');$q->execute([$subscriptionId,$subscriptionId,$customerId,$customerId,$subscriptionId]);$clinicId=(int)$q->fetchColumn();if($clinicId<1)return;
    $amountCents=(int)($paid?($invoice['amount_paid']??0):($invoice['amount_due']??0));$amount=max(0,$amountCents/100);$currency=strtoupper((string)($invoice['currency']??platform_currency()));$now=date('Y-m-d H:i:s');$newStatus=$paid?'paid':'failed';$shouldNotify=false;
    $existing=$pdo->prepare('SELECT id,status FROM saas_transactions WHERE reference=? ORDER BY id DESC LIMIT 1');$existing->execute([$invoiceId]);$tx=$existing->fetch();
    if(!$tx){
        $pdo->prepare('INSERT INTO saas_transactions(clinic_id,type,status,amount,currency,reference,description,paid_at,created_at) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$clinicId,'payment',$newStatus,$amount,$currency,$invoiceId,$paid?'Stripe subscription payment':'Stripe subscription payment failed',$paid?$now:null,$now]);$shouldNotify=true;
    }elseif((string)$tx['status']==='paid'&&!$paid){
        // Stripe webhook delivery order is not guaranteed. Never downgrade an invoice that is already recorded as paid.
        return;
    }elseif((string)$tx['status']!==$newStatus){
        $pdo->prepare('UPDATE saas_transactions SET status=?,amount=?,currency=?,description=?,paid_at=? WHERE id=?')->execute([$newStatus,$amount,$currency,$paid?'Stripe subscription payment':'Stripe subscription payment failed',$paid?$now:null,(int)$tx['id']]);$shouldNotify=true;
    }
    if($subscriptionId!=='')sync_platform_subscription($pdo,$subscriptionId,$paid?'active':'past_due');elseif(!$paid)$pdo->prepare("UPDATE clinics SET subscription_status='past_due',updated_at=? WHERE id=?")->execute([$now,$clinicId]);
    if($shouldNotify){try{send_saas_invoice_email($pdo,$clinicId,$invoice,$paid);}catch(Throwable $mailError){email_log('Could not prepare SaaS billing email',['clinic_id'=>$clinicId,'invoice_id'=>$invoiceId,'paid'=>$paid,'error'=>$mailError->getMessage()],true);}}
}

function saas_billing_recipient(PDO $pdo,int $clinicId): ?array {
    $q=$pdo->prepare("SELECT c.id,c.name,c.locale,c.billing_cycle,c.subscription_status,c.current_period_end,c.trial_ends_at,c.stripe_subscription_id,p.name plan_name,u.id owner_id,u.name owner_name,u.email owner_email,u.language owner_language FROM clinics c LEFT JOIN plans p ON p.id=c.plan_id LEFT JOIN users u ON u.clinic_id=c.id AND u.role='owner' AND u.active=1 WHERE c.id=? ORDER BY u.id LIMIT 1");
    $q->execute([$clinicId]);$r=$q->fetch();
    if(!$r||!filter_var((string)($r['owner_email']??''),FILTER_VALIDATE_EMAIL)) return null;
    return $r;
}
function stripe_invoice_period_end(array $invoice): ?string {
    $lines=$invoice['lines']['data']??[];
    if(is_array($lines)) foreach($lines as $line){$ts=(int)($line['period']['end']??0);if($ts>0)return date('Y-m-d',$ts);}
    $ts=(int)($invoice['period_end']??0);return $ts>0?date('Y-m-d',$ts):null;
}
function send_saas_invoice_email(PDO $pdo,int $clinicId,array $invoice,bool $paid): string {
    $r=saas_billing_recipient($pdo,$clinicId);if(!$r)return 'failed';
    $lang=valid_locale((string)($r['owner_language']??$r['locale']??'en'));
    $copy=[
      'en'=>[
        'paid_subject'=>'Payment received — Clinivexa','paid_title'=>'Payment received','paid_intro'=>'Thank you. Your Clinivexa subscription payment was processed successfully.',
        'failed_subject'=>'Action required — Clinivexa payment failed','failed_title'=>'Payment unsuccessful','failed_intro'=>'Stripe could not complete your Clinivexa subscription payment. Please review your billing details to avoid an interruption in service.',
        'clinic'=>'Clinic','plan'=>'Plan','amount'=>'Amount','invoice'=>'Invoice','billing_date'=>'Billing date','next'=>'Next billing date','button_invoice'=>'View Stripe invoice','button_manage'=>'Manage billing','help'=>'Questions about this charge? Reply to this email and our billing team will help.'
      ],
      'es'=>[
        'paid_subject'=>'Pago recibido — Clinivexa','paid_title'=>'Pago recibido','paid_intro'=>'Gracias. El pago de tu suscripción de Clinivexa se procesó correctamente.',
        'failed_subject'=>'Acción requerida — Falló el pago de Clinivexa','failed_title'=>'No se pudo procesar el pago','failed_intro'=>'Stripe no pudo completar el pago de tu suscripción de Clinivexa. Revisa tus datos de facturación para evitar una interrupción del servicio.',
        'clinic'=>'Clínica','plan'=>'Plan','amount'=>'Importe','invoice'=>'Factura','billing_date'=>'Fecha de facturación','next'=>'Próxima fecha de cobro','button_invoice'=>'Ver factura de Stripe','button_manage'=>'Administrar facturación','help'=>'¿Tienes preguntas sobre este cargo? Responde a este correo y nuestro equipo de facturación te ayudará.'
      ],
      'fr'=>[
        'paid_subject'=>'Paiement reçu — Clinivexa','paid_title'=>'Paiement reçu','paid_intro'=>'Merci. Le paiement de votre abonnement Clinivexa a été traité avec succès.',
        'failed_subject'=>'Action requise — Échec du paiement Clinivexa','failed_title'=>'Paiement non effectué','failed_intro'=>'Stripe n’a pas pu traiter le paiement de votre abonnement Clinivexa. Vérifiez vos informations de facturation afin d’éviter une interruption de service.',
        'clinic'=>'Clinique','plan'=>'Forfait','amount'=>'Montant','invoice'=>'Facture','billing_date'=>'Date de facturation','next'=>'Prochaine date de facturation','button_invoice'=>'Voir la facture Stripe','button_manage'=>'Gérer la facturation','help'=>'Une question sur ce paiement? Répondez à ce courriel et notre équipe de facturation vous aidera.'
      ]
    ];
    $t=$copy[$lang]??$copy['en'];
    $amountCents=(int)($paid?($invoice['amount_paid']??0):($invoice['amount_due']??0));
    $currency=strtoupper((string)($invoice['currency']??'USD'));$amount=max(0,$amountCents/100);
    $invoiceNumber=trim((string)($invoice['number']??'')) ?: (string)($invoice['id']??'');
    $created=(int)($invoice['created']??0);$billingDate=$created>0?date('Y-m-d',$created):date('Y-m-d');
    $next=(string)($r['current_period_end']??'');if($next==='')$next=(string)(stripe_invoice_period_end($invoice)??'');
    $hosted=trim((string)($invoice['hosted_invoice_url']??''));
    $manage=app_base_url().'/index.php?page=subscription';
    $url=filter_var($hosted,FILTER_VALIDATE_URL)?$hosted:$manage;
    $button=$paid&&filter_var($hosted,FILTER_VALIDATE_URL)?$t['button_invoice']:$t['button_manage'];
    $rows=[
      [$t['clinic'],(string)$r['name']],[$t['plan'],(string)($r['plan_name']??'Clinivexa')],[$t['amount'],format_money($amount,$currency)],[$t['invoice'],$invoiceNumber],[$t['billing_date'],$billingDate]
    ];
    if($next!=='')$rows[]=[$t['next'],$next];
    $details='';foreach($rows as [$label,$value]){$details.='<tr><td style="padding:8px 0;color:#737b8d;font-size:13px">'.htmlspecialchars($label,ENT_QUOTES,'UTF-8').'</td><td align="right" style="padding:8px 0;color:#1d2440;font-size:13px;font-weight:700">'.htmlspecialchars($value,ENT_QUOTES,'UTF-8').'</td></tr>';}
    $intro=$paid?$t['paid_intro']:$t['failed_intro'];$title=$paid?$t['paid_title']:$t['failed_title'];$subject=$paid?$t['paid_subject']:$t['failed_subject'];
    $body='<p style="font-size:16px;line-height:1.7;color:#4f586b;margin:0 0 20px">'.htmlspecialchars($intro,ENT_QUOTES,'UTF-8').'</p>'
      .'<div style="background:#f8f8fc;border:1px solid #e8eaf2;padding:18px 20px;border-radius:14px;margin:22px 0"><table role="presentation" width="100%" cellspacing="0" cellpadding="0">'.$details.'</table></div>'
      .'<p style="margin:24px 0"><a href="'.htmlspecialchars($url,ENT_QUOTES,'UTF-8').'" style="display:inline-block;background:#5b3df5;color:#fff;text-decoration:none;padding:14px 22px;border-radius:10px;font-weight:800">'.htmlspecialchars($button,ENT_QUOTES,'UTF-8').'</a></p>'
      .'<p style="font-size:13px;line-height:1.7;color:#7a8192">'.htmlspecialchars($t['help'],ENT_QUOTES,'UTF-8').'</p>';
    $html=clinivexa_email_shell($title,$body,$intro,'billing');
    $invoiceId=preg_replace('/[^A-Za-z0-9_-]/','',(string)($invoice['id']??''))?:sha1($invoiceNumber.'|'.$amount.'|'.$billingDate);
    return send_or_queue_transactional_email($pdo,(string)$r['owner_email'],$subject,$html,'','saas-billing-'.($paid?'paid':'failed').':'.$invoiceId,$clinicId,(int)$r['owner_id']);
}
function send_saas_subscription_change_email(PDO $pdo,string $subscriptionId,string $kind='updated'): string {
    if($subscriptionId==='')return 'failed';$q=$pdo->prepare('SELECT id FROM clinics WHERE stripe_subscription_id=? LIMIT 1');$q->execute([$subscriptionId]);$clinicId=(int)$q->fetchColumn();if($clinicId<1)return 'failed';
    $r=saas_billing_recipient($pdo,$clinicId);if(!$r)return 'failed';$lang=valid_locale((string)($r['owner_language']??$r['locale']??'en'));
    $copy=[
      'en'=>[
        'cancelled'=>['Your Clinivexa subscription was cancelled','Subscription cancelled','Your Clinivexa subscription has been cancelled. Your workspace access will follow the billing status shown in your account.'],
        'cancellation_scheduled'=>['Clinivexa cancellation scheduled','Cancellation scheduled','Your Clinivexa subscription is set to cancel at the end of the current billing period.'],
        'cancellation_reversed'=>['Clinivexa subscription will continue','Cancellation removed','The scheduled cancellation was removed. Your Clinivexa subscription will continue to renew normally.'],
        'plan_changed'=>['Your Clinivexa subscription was updated','Subscription updated','Your Clinivexa subscription configuration was changed. Review your billing page for the current plan and billing details.'],
        'status_changed'=>['Clinivexa subscription status updated','Subscription status updated','The status of your Clinivexa subscription changed. Review your billing page for the latest details.']
      ],
      'es'=>[
        'cancelled'=>['Tu suscripción de Clinivexa fue cancelada','Suscripción cancelada','Tu suscripción de Clinivexa fue cancelada. El acceso a tu espacio seguirá el estado de facturación que aparece en tu cuenta.'],
        'cancellation_scheduled'=>['Cancelación de Clinivexa programada','Cancelación programada','Tu suscripción de Clinivexa se cancelará al final del periodo de facturación actual.'],
        'cancellation_reversed'=>['Tu suscripción de Clinivexa continuará','Cancelación eliminada','Se eliminó la cancelación programada. Tu suscripción de Clinivexa continuará renovándose normalmente.'],
        'plan_changed'=>['Tu suscripción de Clinivexa fue actualizada','Suscripción actualizada','Se modificó la configuración de tu suscripción de Clinivexa. Revisa la página de facturación para ver el plan y los datos actuales.'],
        'status_changed'=>['Estado de suscripción de Clinivexa actualizado','Estado de suscripción actualizado','Cambió el estado de tu suscripción de Clinivexa. Revisa la página de facturación para ver los detalles más recientes.']
      ],
      'fr'=>[
        'cancelled'=>['Votre abonnement Clinivexa a été annulé','Abonnement annulé','Votre abonnement Clinivexa a été annulé. L’accès à votre espace suivra l’état de facturation indiqué dans votre compte.'],
        'cancellation_scheduled'=>['Annulation Clinivexa programmée','Annulation programmée','Votre abonnement Clinivexa sera annulé à la fin de la période de facturation en cours.'],
        'cancellation_reversed'=>['Votre abonnement Clinivexa continuera','Annulation retirée','L’annulation programmée a été retirée. Votre abonnement Clinivexa continuera à se renouveler normalement.'],
        'plan_changed'=>['Votre abonnement Clinivexa a été mis à jour','Abonnement mis à jour','La configuration de votre abonnement Clinivexa a été modifiée. Consultez la page de facturation pour voir le forfait et les détails actuels.'],
        'status_changed'=>['État de l’abonnement Clinivexa mis à jour','État de l’abonnement mis à jour','L’état de votre abonnement Clinivexa a changé. Consultez la page de facturation pour les derniers détails.']
      ]
    ];
    $set=$copy[$lang]??$copy['en'];$c=$set[$kind]??$set['status_changed'];[$subject,$title,$intro]=$c;
    $billingUrl=app_base_url().'/index.php?page=subscription';$billingEmail=trim(platform_setting('billing_email','billing@clinivexa.com'));
    $body='<p style="font-size:16px;line-height:1.7;color:#4f586b;margin:0 0 20px">'.htmlspecialchars($intro,ENT_QUOTES,'UTF-8').'</p>'
      .'<div style="background:#f8f8fc;border:1px solid #e8eaf2;padding:18px 20px;border-radius:14px;margin:22px 0"><div style="font-size:16px;font-weight:800;color:#1d2440">'.htmlspecialchars((string)$r['name'],ENT_QUOTES,'UTF-8').'</div><div style="margin-top:7px;color:#697187;font-size:14px">'.htmlspecialchars((string)($r['plan_name']??'Clinivexa'),ENT_QUOTES,'UTF-8').' · '.htmlspecialchars(ucfirst((string)($r['billing_cycle']??'monthly')),ENT_QUOTES,'UTF-8').'</div>'.(!empty($r['current_period_end'])?'<div style="margin-top:7px;color:#697187;font-size:14px">Current period ends: <strong>'.htmlspecialchars((string)$r['current_period_end'],ENT_QUOTES,'UTF-8').'</strong></div>':'').'</div>'
      .'<p style="margin:24px 0"><a href="'.htmlspecialchars($billingUrl,ENT_QUOTES,'UTF-8').'" style="display:inline-block;background:#5b3df5;color:#fff;text-decoration:none;padding:14px 22px;border-radius:10px;font-weight:800">Manage billing</a></p>'
      .'<p style="font-size:13px;line-height:1.7;color:#7a8192">Billing questions? Reply to this email or contact '.htmlspecialchars($billingEmail,ENT_QUOTES,'UTF-8').'.</p>';
    $html=clinivexa_email_shell($title,$body,$intro,'billing');
    $key='saas-subscription-'.$kind.':'.$clinicId.':'.substr(preg_replace('/[^A-Za-z0-9_-]/','',$subscriptionId)?:'subscription',0,120).':'.date('YmdHi');
    return send_or_queue_transactional_email($pdo,(string)$r['owner_email'],$subject,$html,'',$key,$clinicId,(int)$r['owner_id']);
}


function send_saas_trial_ending_email(PDO $pdo,string $subscriptionId): string {
    if($subscriptionId==='')return 'failed';
    $q=$pdo->prepare('SELECT id FROM clinics WHERE stripe_subscription_id=? LIMIT 1');$q->execute([$subscriptionId]);$clinicId=(int)$q->fetchColumn();if($clinicId<1)return 'failed';
    $r=saas_billing_recipient($pdo,$clinicId);if(!$r)return 'failed';
    $trialEnd=trim((string)($r['trial_ends_at']??''));if($trialEnd==='')return 'failed';
    $lang=valid_locale((string)($r['owner_language']??$r['locale']??'en'));
    $copy=[
      'en'=>['subject'=>'Your Clinivexa trial ends soon','title'=>'Your free trial is ending soon','intro'=>'Your 30-day Clinivexa free trial is almost over. Your subscription will continue automatically using the payment method saved with Stripe unless you cancel before the trial ends.','clinic'=>'Clinic','plan'=>'Plan','cycle'=>'Billing cycle','end'=>'Trial ends','button'=>'Manage billing','help'=>'Need help with your subscription? Reply to this email and our billing team will help.'],
      'es'=>['subject'=>'Tu prueba de Clinivexa termina pronto','title'=>'Tu prueba gratuita está por terminar','intro'=>'Tu prueba gratuita de 30 días de Clinivexa está por terminar. Tu suscripción continuará automáticamente usando el método de pago guardado en Stripe, a menos que canceles antes de que finalice la prueba.','clinic'=>'Clínica','plan'=>'Plan','cycle'=>'Ciclo de facturación','end'=>'La prueba termina','button'=>'Administrar facturación','help'=>'¿Necesitas ayuda con tu suscripción? Responde a este correo y nuestro equipo de facturación te ayudará.'],
      'fr'=>['subject'=>'Votre essai Clinivexa se termine bientôt','title'=>'Votre essai gratuit se termine bientôt','intro'=>'Votre essai gratuit de 30 jours Clinivexa arrive bientôt à échéance. Votre abonnement se poursuivra automatiquement avec le moyen de paiement enregistré auprès de Stripe, sauf si vous annulez avant la fin de l’essai.','clinic'=>'Clinique','plan'=>'Forfait','cycle'=>'Cycle de facturation','end'=>'Fin de l’essai','button'=>'Gérer la facturation','help'=>'Besoin d’aide avec votre abonnement? Répondez à ce courriel et notre équipe de facturation vous aidera.']
    ];
    $t=$copy[$lang]??$copy['en'];$billingUrl=app_base_url().'/index.php?page=subscription';
    $cycle=ucfirst((string)($r['billing_cycle']??'monthly'));
    $body='<p style="font-size:16px;line-height:1.7;color:#4f586b;margin:0 0 20px">'.htmlspecialchars($t['intro'],ENT_QUOTES,'UTF-8').'</p>'
      .'<div style="background:#f8f8fc;border:1px solid #e8eaf2;padding:18px 20px;border-radius:14px;margin:22px 0"><table role="presentation" width="100%" cellspacing="0" cellpadding="0">'
      .'<tr><td style="padding:8px 0;color:#737b8d;font-size:13px">'.htmlspecialchars($t['clinic'],ENT_QUOTES,'UTF-8').'</td><td align="right" style="padding:8px 0;color:#1d2440;font-size:13px;font-weight:700">'.htmlspecialchars((string)$r['name'],ENT_QUOTES,'UTF-8').'</td></tr>'
      .'<tr><td style="padding:8px 0;color:#737b8d;font-size:13px">'.htmlspecialchars($t['plan'],ENT_QUOTES,'UTF-8').'</td><td align="right" style="padding:8px 0;color:#1d2440;font-size:13px;font-weight:700">'.htmlspecialchars((string)($r['plan_name']??'Clinivexa'),ENT_QUOTES,'UTF-8').'</td></tr>'
      .'<tr><td style="padding:8px 0;color:#737b8d;font-size:13px">'.htmlspecialchars($t['cycle'],ENT_QUOTES,'UTF-8').'</td><td align="right" style="padding:8px 0;color:#1d2440;font-size:13px;font-weight:700">'.htmlspecialchars($cycle,ENT_QUOTES,'UTF-8').'</td></tr>'
      .'<tr><td style="padding:8px 0;color:#737b8d;font-size:13px">'.htmlspecialchars($t['end'],ENT_QUOTES,'UTF-8').'</td><td align="right" style="padding:8px 0;color:#1d2440;font-size:13px;font-weight:700">'.htmlspecialchars($trialEnd,ENT_QUOTES,'UTF-8').'</td></tr>'
      .'</table></div>'
      .'<p style="margin:24px 0"><a href="'.htmlspecialchars($billingUrl,ENT_QUOTES,'UTF-8').'" style="display:inline-block;background:#5b3df5;color:#fff;text-decoration:none;padding:14px 22px;border-radius:10px;font-weight:800">'.htmlspecialchars($t['button'],ENT_QUOTES,'UTF-8').'</a></p>'
      .'<p style="font-size:13px;line-height:1.7;color:#7a8192">'.htmlspecialchars($t['help'],ENT_QUOTES,'UTF-8').'</p>';
    $html=clinivexa_email_shell($t['title'],$body,$t['intro'],'billing');
    $safeSub=substr(preg_replace('/[^A-Za-z0-9_-]/','',$subscriptionId)?:'subscription',0,120);
    $key='saas-trial-ending:'.$clinicId.':'.$safeSub.':'.preg_replace('/[^0-9]/','',$trialEnd);
    $marker='mail_trial_'.sha1($subscriptionId.'|'.$trialEnd);
    try{$mq=$pdo->prepare('SELECT setting_value FROM saas_settings WHERE setting_key=? LIMIT 1');$mq->execute([$marker]);if($mq->fetchColumn()!==false)return 'sent';}catch(Throwable $e){}
    $result=send_or_queue_transactional_email($pdo,(string)$r['owner_email'],$t['subject'],$html,'',$key,$clinicId,(int)$r['owner_id']);
    if(in_array($result,['sent','queued'],true))try{$pdo->prepare('INSERT INTO saas_settings(setting_key,setting_value,updated_at) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=VALUES(updated_at)')->execute([$marker,$result,date('Y-m-d H:i:s')]);}catch(Throwable $e){}
    return $result;
}

function create_saas_billing_portal(PDO $pdo,int $clinicId): string {
    if(!platform_stripe_configured())throw new RuntimeException('Clinivexa Stripe is not configured.');$q=$pdo->prepare('SELECT stripe_customer_id FROM clinics WHERE id=?');$q->execute([$clinicId]);$customer=(string)$q->fetchColumn();if($customer==='')throw new RuntimeException('This clinic does not have a Stripe billing customer yet.');
    $session=stripe_api_request('POST','billing_portal/sessions',['customer'=>$customer,'return_url'=>app_base_url().'/index.php?page=subscription']);$url=(string)($session['url']??'');if($url==='')throw new RuntimeException('Stripe did not return a billing portal URL.');return $url;
}


function stripe_connect_oauth_token(string $code): array {
    global $config;
    if(!stripe_connect_configured())throw new RuntimeException('Stripe Connect is not configured.');
    if(!extension_loaded('curl'))throw new RuntimeException('PHP cURL is not enabled.');
    $params=['grant_type'=>'authorization_code','code'=>$code,'client_secret'=>(string)$config['stripe_secret_key']];
    $ch=curl_init('https://connect.stripe.com/oauth/token');
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($params),CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>30]);
    $raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$err=curl_error($ch);curl_close($ch);
    if($raw===false)throw new RuntimeException('Stripe Connect failed: '.$err);
    $data=json_decode($raw,true);if(!is_array($data))throw new RuntimeException('Stripe Connect returned an invalid response.');
    if($status<200||$status>=300)throw new RuntimeException((string)($data['error_description']??$data['error']??'Stripe Connect authorization failed.'));
    return $data;
}
function stripe_connect_deauthorize(string $accountId): void {
    global $config;
    if(!stripe_connect_configured())throw new RuntimeException('Stripe Connect is not configured.');
    if(!extension_loaded('curl'))throw new RuntimeException('PHP cURL is not enabled.');
    $params=['client_id'=>(string)$config['stripe_connect_client_id'],'stripe_user_id'=>$accountId];
    $ch=curl_init('https://connect.stripe.com/oauth/deauthorize');
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($params),CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>30,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$config['stripe_secret_key']]]);
    $raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$err=curl_error($ch);curl_close($ch);
    if($raw===false)throw new RuntimeException('Stripe disconnect failed: '.$err);
    $data=json_decode($raw,true);if($status<200||$status>=300)throw new RuntimeException((string)($data['error_description']??$data['error']??'Stripe disconnect failed.'));
}
function clinic_stripe_connection(PDO $pdo,?int $clinicId=null): array {
    $clinicId=$clinicId??clinic_id();
    if($clinicId<1)return [];
    // SELECT * keeps the Payments page compatible with older XAMPP databases that
    // have not imported every international column yet. Missing optional values
    // are filled with safe defaults below instead of causing a fatal SQL error.
    $q=$pdo->prepare('SELECT * FROM clinics WHERE id=?');
    $q->execute([$clinicId]);$c=$q->fetch()?:[];
    if(!$c)return [];
    $country=(string)($c['country_code']??'');
    $currency=(string)($c['currency']??'');
    if(($country===''||$currency==='') && db_column_exists($pdo,'locations','clinic_id')){
        try{
            $parts=[];
            if(db_column_exists($pdo,'locations','country'))$parts[]='country';
            if(db_column_exists($pdo,'locations','currency'))$parts[]='currency';
            if($parts){
                $lq=$pdo->prepare('SELECT '.implode(',',$parts).' FROM locations WHERE clinic_id=? ORDER BY active DESC,id ASC LIMIT 1');
                $lq->execute([$clinicId]);$loc=$lq->fetch()?:[];
                if($country===''&&!empty($loc['country']))$country=(string)$loc['country'];
                if($currency===''&&!empty($loc['currency']))$currency=(string)$loc['currency'];
            }
        }catch(Throwable $e){}
    }
    $c['country_code']=valid_country_code($country!==''?$country:platform_setting('default_country','CA'));
    $c['currency']=valid_currency($currency!==''?$currency:platform_currency());
    foreach(['stripe_connected_account_id','stripe_connected_email','stripe_connected_at','stripe_status_checked_at'] as $k)if(!array_key_exists($k,$c))$c[$k]=null;
    foreach(['stripe_connect_livemode','stripe_charges_enabled','stripe_payouts_enabled','stripe_details_submitted'] as $k)if(!array_key_exists($k,$c))$c[$k]=0;
    return $c;
}
function clinic_stripe_ready(PDO $pdo,?int $clinicId=null): bool {
    $c=clinic_stripe_connection($pdo,$clinicId);
    return !empty($c['stripe_connected_account_id']) && (int)($c['stripe_charges_enabled']??0)===1;
}
function stripe_refresh_connected_account(PDO $pdo,int $clinicId): array {
    $c=clinic_stripe_connection($pdo,$clinicId);$accountId=(string)($c['stripe_connected_account_id']??'');
    if($accountId==='')return $c;
    $account=stripe_api_request('GET','accounts/'.rawurlencode($accountId));
    $email=(string)($account['email']??$c['stripe_connected_email']??'');$now=date('Y-m-d H:i:s');
    $pdo->prepare('UPDATE clinics SET stripe_connected_email=?,stripe_charges_enabled=?,stripe_payouts_enabled=?,stripe_details_submitted=?,stripe_status_checked_at=?,updated_at=? WHERE id=?')->execute([$email,(!empty($account['charges_enabled'])?1:0),(!empty($account['payouts_enabled'])?1:0),(!empty($account['details_submitted'])?1:0),$now,$now,$clinicId]);
    return clinic_stripe_connection($pdo,$clinicId);
}
function stripe_connect_authorize_url(array $clinic): string {
    global $config;
    if(!stripe_connect_configured())throw new RuntimeException('Stripe Connect is not configured. Add stripe_connect_client_id in the private production configuration.');
    $state=bin2hex(random_bytes(24));
    $_SESSION['stripe_connect_oauth']=['state'=>$state,'clinic_id'=>(int)$clinic['id'],'created_at'=>time()];
    $params=['response_type'=>'code','client_id'=>(string)$config['stripe_connect_client_id'],'scope'=>'read_write','redirect_uri'=>stripe_connect_return_uri(),'state'=>$state,'stripe_user[business_name]'=>(string)$clinic['name'],'stripe_user[product_description]'=>'Medical and clinic services paid by patients through Clinivexa'];
    if(!empty($clinic['email'])&&filter_var($clinic['email'],FILTER_VALIDATE_EMAIL))$params['stripe_user[email]']=$clinic['email'];
    $country=strtoupper((string)($clinic['country_code']??''));if(preg_match('/^[A-Z]{2}$/',$country))$params['stripe_user[country]']=$country;
    $currency=strtolower((string)($clinic['currency']??''));if(preg_match('/^[a-z]{3}$/',$currency))$params['stripe_user[currency]']=$currency;
    return 'https://connect.stripe.com/oauth/authorize?'.http_build_query($params,'','&',PHP_QUERY_RFC3986);
}
function online_payment_request(PDO $pdo,int $id): array {
    $q=$pdo->prepare('SELECT opr.*,s.invoice_number,s.total,CONCAT(p.first_name,\' \',p.last_name) patient,p.email patient_email FROM online_payment_requests opr JOIN sales s ON s.id=opr.sale_id JOIN patients p ON p.id=s.patient_id WHERE opr.id=?');
    $q->execute([$id]);return $q->fetch()?:[];
}
function online_payment_request_by_session(PDO $pdo,string $sessionId): array {
    $q=$pdo->prepare('SELECT opr.*,s.invoice_number,s.total FROM online_payment_requests opr JOIN sales s ON s.id=opr.sale_id WHERE opr.stripe_session_id=? LIMIT 1');
    $q->execute([$sessionId]);return $q->fetch()?:[];
}
function create_stripe_payment_request(PDO $pdo,int $saleId,float $amount,int $createdBy): array {
    $q=$pdo->prepare("SELECT s.*,CONCAT(p.first_name,' ',p.last_name) patient,p.email patient_email FROM sales s JOIN patients p ON p.id=s.patient_id WHERE s.id=? AND s.clinic_id=?");$q->execute([$saleId,clinic_id()]);$sale=$q->fetch();
    if(!$sale)throw new RuntimeException('Sale not found.');
    $connection=clinic_stripe_connection($pdo,clinic_id());$accountId=(string)($connection['stripe_connected_account_id']??'');
    if($accountId===''||(int)($connection['stripe_charges_enabled']??0)!==1)throw new RuntimeException('This clinic has not connected a Stripe account that is ready to accept card payments. Go to Clinic settings → Payments.');
    $tot=sale_totals($pdo,$saleId);$balance=(float)($tot['balance']??0);if($amount<=0||$amount>$balance+0.001)throw new RuntimeException('Online payment amount is invalid.');
    $currency=strtolower(valid_currency((string)($sale['currency']??clinic_currency())));$now=date('Y-m-d H:i:s');
    $pdo->prepare('INSERT INTO online_payment_requests(clinic_id,sale_id,amount,currency,status,stripe_account_id,created_by,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?)')->execute([clinic_id(),$saleId,$amount,strtoupper($currency),'pending',$accountId,$createdBy,$now,$now]);$rid=(int)$pdo->lastInsertId();
    try{
        $params=[
            'mode'=>'payment','payment_method_types[0]'=>'card',
            'success_url'=>app_base_url().'/index.php?page=payment_success&session_id={CHECKOUT_SESSION_ID}&lang='.rawurlencode(current_language()),
            'cancel_url'=>app_base_url().'/index.php?page=payment_cancel&request_id='.$rid.'&lang='.rawurlencode(current_language()),
            'client_reference_id'=>(string)$rid,
            'metadata[clinivexa_request_id]'=>(string)$rid,'metadata[sale_id]'=>(string)$saleId,'metadata[clinic_id]'=>(string)clinic_id(),
            'locale'=>in_array(current_language(),['en','es','fr','it','pt'],true)?current_language():'auto',
            'line_items[0][quantity]'=>'1','line_items[0][price_data][currency]'=>$currency,'line_items[0][price_data][unit_amount]'=>(string)round($amount*100),
            'line_items[0][price_data][product_data][name]'=>'Invoice '.$sale['invoice_number'],'line_items[0][price_data][product_data][description]'=>'Payment for '.$sale['patient'],
        ];
        if(!empty($sale['patient_email'])&&filter_var($sale['patient_email'],FILTER_VALIDATE_EMAIL))$params['customer_email']=$sale['patient_email'];
        $session=stripe_api_request('POST','checkout/sessions',$params,$accountId);
        $pdo->prepare('UPDATE online_payment_requests SET stripe_session_id=?,payment_url=?,expires_at=?,updated_at=? WHERE id=?')->execute([$session['id']??null,$session['url']??null,isset($session['expires_at'])?date('Y-m-d H:i:s',(int)$session['expires_at']):null,$now,$rid]);
        audit('online_payment_link_created','sale',$saleId,money($amount).' · '.$accountId);
        return online_payment_request($pdo,$rid);
    }catch(Throwable $e){$pdo->prepare("UPDATE online_payment_requests SET status='failed',failure_message=?,updated_at=? WHERE id=?")->execute([$e->getMessage(),$now,$rid]);throw $e;}
}
function complete_online_payment_from_session(PDO $pdo,array $session,?string $eventAccountId=null): bool {
    $rid=(int)($session['metadata']['clinivexa_request_id']??$session['client_reference_id']??0);if($rid<1)return false;
    $pdo->beginTransaction();
    try{
        $q=$pdo->prepare('SELECT * FROM online_payment_requests WHERE id=? FOR UPDATE');$q->execute([$rid]);$req=$q->fetch();if(!$req){$pdo->rollBack();return false;}
        $expectedAccount=(string)($req['stripe_account_id']??'');
        if($eventAccountId!==null&&$expectedAccount!==''&&!hash_equals($expectedAccount,$eventAccountId))throw new RuntimeException('Stripe connected account does not match Clinivexa payment request.');
        if(in_array((string)$req['status'],['paid','trialing','active'],true)){$pdo->commit();return true;}
        if(($session['payment_status']??'')!=='paid'){$pdo->rollBack();return false;}
        $received=((int)($session['amount_total']??0))/100;if(abs($received-(float)$req['amount'])>0.01)throw new RuntimeException('Stripe amount does not match Clinivexa request.');
        if(strtoupper((string)($session['currency']??''))!==strtoupper((string)$req['currency']))throw new RuntimeException('Stripe currency does not match Clinivexa request.');
        $reference=(string)($session['payment_intent']??$session['id']??'');$now=date('Y-m-d H:i:s');
        $pdo->prepare('INSERT INTO payments(clinic_id,sale_id,amount,method,reference,notes,status,received_by,stripe_account_id,created_at) VALUES(?,?,?,?,?,?,?,?,?,?)')->execute([$req['clinic_id'],$req['sale_id'],$req['amount'],'online_card',$reference,'Paid directly to the clinic through its connected Stripe account','completed',null,$expectedAccount,$now]);
        $q=$pdo->prepare("SELECT s.total,COALESCE((SELECT SUM(amount) FROM payments WHERE sale_id=s.id AND status='completed'),0)-COALESCE((SELECT SUM(r.amount) FROM refunds r JOIN payments p ON p.id=r.payment_id WHERE p.sale_id=s.id),0) paid FROM sales s WHERE s.id=?");$q->execute([$req['sale_id']]);$sale=$q->fetch();$status=((float)$sale['paid']+0.001>=(float)$sale['total'])?'paid':'partial';
        $pdo->prepare('UPDATE sales SET status=?,updated_at=? WHERE id=?')->execute([$status,$now,$req['sale_id']]);
        $pdo->prepare("UPDATE online_payment_requests SET status='paid',stripe_payment_intent=?,paid_at=?,updated_at=? WHERE id=?")->execute([$reference,$now,$now,$rid]);
        $pdo->commit();return true;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function stripe_retrieve_session(string $sessionId,?string $connectedAccountId=null): array { return stripe_api_request('GET','checkout/sessions/'.rawurlencode($sessionId),[],$connectedAccountId); }
function verify_stripe_signature(string $payload,string $header,string $secret,int $tolerance=300): bool {
    if($secret===''||$header==='')return false;$timestamp=0;$sigs=[];
    foreach(explode(',',$header) as $part){[$k,$v]=array_pad(explode('=',trim($part),2),2,'');if($k==='t')$timestamp=(int)$v;if($k==='v1')$sigs[]=$v;}
    if(!$timestamp||abs(time()-$timestamp)>$tolerance)return false;$expected=hash_hmac('sha256',$timestamp.'.'.$payload,$secret);
    foreach($sigs as $sig)if(hash_equals($expected,$sig))return true;return false;
}
