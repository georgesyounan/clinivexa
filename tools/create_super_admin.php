<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$config = require dirname(__DIR__) . '/app/config.php';

function ask(string $label): string {
    $value = readline($label);
    return trim($value === false ? '' : $value);
}

function ask_password(string $label): string {
    fwrite(STDOUT, $label);
    if (DIRECTORY_SEPARATOR === '/' && function_exists('shell_exec')) {
        @shell_exec('stty -echo');
        $value = trim((string)fgets(STDIN));
        @shell_exec('stty echo');
        fwrite(STDOUT, PHP_EOL);
        return $value;
    }
    return trim((string)fgets(STDIN));
}

if ($config['db_pass'] === '' || str_starts_with((string)$config['db_pass'], 'CHANGE_ME_')) {
    fwrite(STDERR, "Set the real MariaDB password in app/config.local.php first.\n");
    exit(1);
}

$name = ask('Full name: ');
$username = strtolower(ask('Username: '));
$email = strtolower(ask('Email: '));
$password = ask_password('Password (12+ characters): ');
$confirm = ask_password('Confirm password: ');

if ($name === '' || !preg_match('/^[a-z0-9._-]{3,100}$/', $username)) {
    fwrite(STDERR, "Enter a name and a username using 3-100 letters, numbers, dots, underscores, or hyphens.\n");
    exit(1);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Enter a valid email address.\n");
    exit(1);
}
if (strlen($password) < 12 || $password !== $confirm) {
    fwrite(STDERR, "Passwords must match and contain at least 12 characters.\n");
    exit(1);
}

$dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $config['db_host'], $config['db_port'], $config['db_name'], $config['db_charset']);
try {
    $pdo = new PDO($dsn, $config['db_user'], $config['db_pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $check = $pdo->prepare('SELECT id FROM users WHERE username=? OR email=? LIMIT 1');
    $check->execute([$username, $email]);
    if ($check->fetchColumn()) {
        fwrite(STDERR, "That username or email already exists.\n");
        exit(1);
    }
    $stmt = $pdo->prepare('INSERT INTO users(clinic_id,name,username,email,password,role,language,active,must_change_password,created_at) VALUES(NULL,?,?,?,?,\'super_admin\',\'en\',1,0,?)');
    $stmt->execute([$name, $username, $email, password_hash($password, PASSWORD_DEFAULT), date('Y-m-d H:i:s')]);
    fwrite(STDOUT, "Clinivexa Super Admin created successfully.\n");
} catch (Throwable $e) {
    fwrite(STDERR, "Could not create Super Admin. Check the database import and app/config.local.php.\n");
    exit(1);
}
