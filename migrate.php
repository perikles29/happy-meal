<?php
/**
 * Database Migration Runner
 *
 * Run all pending migrations from database/migrations/
 * Usage: php migrate.php
 */

declare(strict_types=1);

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

$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('PRAGMA foreign_keys = ON');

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

// Get migration files
$migrationsDir = __DIR__ . '/database/migrations';
if (!is_dir($migrationsDir)) {
    echo "No migrations directory found at: {$migrationsDir}\n";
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
    echo "✓ No pending migrations.\n";
    exit(0);
}

echo "Found " . count($pending) . " pending migration(s):\n\n";

foreach ($pending as $file) {
    $filename = basename($file);
    echo "Running: {$filename}... ";

    try {
        $sql = file_get_contents($file);

        // Execute migration
        $db->exec($sql);

        // Record migration
        $stmt = $db->prepare("INSERT INTO migrations (filename) VALUES (:filename)");
        $stmt->execute(['filename' => $filename]);

        echo "✓ Done\n";
    } catch (PDOException $e) {
        echo "✗ Error: " . $e->getMessage() . "\n";
        exit(1);
    }
}

echo "\n✓ All migrations completed successfully!\n";
