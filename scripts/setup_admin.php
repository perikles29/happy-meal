<?php

declare(strict_types=1);

/**
 * Setup Admin User
 *
 * Run this script once to create the first admin user:
 * php scripts/setup_admin.php
 */

require __DIR__ . '/../vendor/autoload.php';

$config = require __DIR__ . '/../config/config.php';
if (file_exists(__DIR__ . '/../config/config.local.php')) {
    $localConfig = require __DIR__ . '/../config/config.local.php';
    $config = array_replace_recursive($config, $localConfig);
}

$dbPath = $config['database']['path'];

// Check if database exists
if (!file_exists($dbPath)) {
    echo "Database not found. Please run the application first to create it.\n";
    exit(1);
}

$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Check for existing admin
$existing = $db->query("SELECT COUNT(*) FROM admins")->fetchColumn();

if ($existing > 0) {
    echo "Admin user(s) already exist.\n";
    echo "Do you want to create another admin? (y/n): ";
    $answer = trim(fgets(STDIN));
    if (strtolower($answer) !== 'y') {
        exit(0);
    }
}

echo "\n=== Create Admin User ===\n\n";

// Get input
echo "Email: ";
$email = trim(fgets(STDIN));

echo "Name: ";
$name = trim(fgets(STDIN));

echo "Password: ";
// Hide password input on Unix systems
if (PHP_OS_FAMILY !== 'Windows') {
    system('stty -echo');
}
$password = trim(fgets(STDIN));
if (PHP_OS_FAMILY !== 'Windows') {
    system('stty echo');
}
echo "\n";

if (strlen($password) < 8) {
    echo "Error: Password must be at least 8 characters.\n";
    exit(1);
}

echo "Role (super_admin/admin/editor) [admin]: ";
$role = trim(fgets(STDIN)) ?: 'admin';

if (!in_array($role, ['super_admin', 'admin', 'editor'])) {
    echo "Error: Invalid role.\n";
    exit(1);
}

// Create admin
$stmt = $db->prepare("
    INSERT INTO admins (email, password_hash, name, role)
    VALUES (:email, :password_hash, :name, :role)
");

try {
    $stmt->execute([
        'email' => $email,
        'password_hash' => password_hash($password, PASSWORD_ARGON2ID),
        'name' => $name,
        'role' => $role,
    ]);

    echo "\nAdmin user created successfully!\n";
    echo "Login at: /admin/\n";
} catch (PDOException $e) {
    if (strpos($e->getMessage(), 'UNIQUE constraint') !== false) {
        echo "Error: Email already exists.\n";
    } else {
        echo "Error: " . $e->getMessage() . "\n";
    }
    exit(1);
}
