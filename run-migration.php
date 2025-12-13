<?php
/**
 * Web-accessible Migration Runner
 *
 * Access via: https://your-domain.com/run-migration.php
 *
 * DELETE THIS FILE AFTER RUNNING MIGRATIONS!
 */

declare(strict_types=1);

header('Content-Type: text/plain; charset=utf-8');

// Simple security - remove or change this key
$secretKey = 'run-migrate-2024';

if (($_GET['key'] ?? '') !== $secretKey) {
    http_response_code(403);
    echo "Access denied. Use: ?key={$secretKey}";
    exit;
}

echo "=== Database Migration Runner ===\n\n";

// Load config
$config = require __DIR__ . '/config/config.php';
if (file_exists(__DIR__ . '/config/config.local.php')) {
    $localConfig = require __DIR__ . '/config/config.local.php';
    $config = array_replace_recursive($config, $localConfig);
}

// Database connection
$dbPath = $config['database']['path'];
$dbDir = dirname($dbPath);

if (!is_dir($dbDir)) {
    mkdir($dbDir, 0755, true);
}

try {
    $db = new PDO('sqlite:' . $dbPath);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->exec('PRAGMA foreign_keys = ON');
    echo "✓ Database connected: {$dbPath}\n\n";
} catch (PDOException $e) {
    echo "✗ Database connection failed: " . $e->getMessage() . "\n";
    exit(1);
}

// Create migrations tracking table if not exists
$db->exec("
    CREATE TABLE IF NOT EXISTS migrations (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        filename TEXT NOT NULL UNIQUE,
        executed_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )
");

// Get already executed migrations
$stmt = $db->query("SELECT filename FROM migrations");
$executed = $stmt->fetchAll(PDO::FETCH_COLUMN);

echo "Already executed migrations:\n";
if (empty($executed)) {
    echo "  (none)\n";
} else {
    foreach ($executed as $f) {
        echo "  - {$f}\n";
    }
}
echo "\n";

// Get migration files
$migrationsDir = __DIR__ . '/database/migrations';
if (!is_dir($migrationsDir)) {
    echo "✗ No migrations directory found at: {$migrationsDir}\n";
    exit(0);
}

$files = glob($migrationsDir . '/*.sql');
sort($files);

$pending = [];
foreach ($files as $file) {
    $filename = basename($file);
    if (!in_array($filename, $executed)) {
        $pending[] = $file;
    }
}

if (empty($pending)) {
    echo "✓ No pending migrations. Database is up to date!\n";
    exit(0);
}

echo "Pending migrations: " . count($pending) . "\n\n";

foreach ($pending as $file) {
    $filename = basename($file);
    echo "Running: {$filename}...\n";

    try {
        $sql = file_get_contents($file);

        // Execute migration
        $db->exec($sql);

        // Record migration
        $stmt = $db->prepare("INSERT INTO migrations (filename) VALUES (:filename)");
        $stmt->execute(['filename' => $filename]);

        echo "  ✓ Success\n\n";
    } catch (PDOException $e) {
        echo "  ✗ Error: " . $e->getMessage() . "\n";
        exit(1);
    }
}

echo "=================================\n";
echo "✓ All migrations completed!\n\n";
echo "⚠️  IMPORTANT: Delete this file (run-migration.php) from your server!\n";
