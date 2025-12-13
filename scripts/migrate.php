<?php
/**
 * Auto Migration Script
 * Runs automatically on first request after deployment
 */

// Prevent direct access output
if (!isset($db)) {
    $config = require __DIR__ . '/../config/config.php';
    if (file_exists(__DIR__ . '/../config/config.local.php')) {
        $localConfig = require __DIR__ . '/../config/config.local.php';
        $config = array_replace_recursive($config, $localConfig);
    }
    
    $dbPath = $config['database']['path'];
    if (!file_exists($dbPath)) {
        return;
    }
    $db = new PDO('sqlite:' . $dbPath);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $showOutput = true;
} else {
    $showOutput = false;
}

// Create migrations table if not exists
$db->exec("CREATE TABLE IF NOT EXISTS migrations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT UNIQUE NOT NULL,
    executed_at DATETIME DEFAULT CURRENT_TIMESTAMP
)");

$executed = [];

// 1. Run Legacy PHP Migrations (Manual)
$legacyMigrations = [];
$legacyMigrations['001_remove_categories'] = function($db) {
    $stmt = $db->query("SELECT id FROM ingredient_categories WHERE name = 'beverages'");
    if (!$stmt->fetch()) return 'Skipped';
    
    $db->exec("DELETE FROM ingredients WHERE category_id IN (SELECT id FROM ingredient_categories WHERE name IN ('beverages', 'spices', 'sauces', 'other'))");
    $db->exec("DELETE FROM profile_ingredient_preferences WHERE ingredient_id NOT IN (SELECT id FROM ingredients)");
    $db->exec("DELETE FROM recipe_ingredients WHERE ingredient_id NOT IN (SELECT id FROM ingredients)");
    $db->exec("DELETE FROM ingredient_categories WHERE name IN ('beverages', 'spices', 'sauces', 'other')");
    return 'Executed';
};

foreach ($legacyMigrations as $name => $migration) {
    $stmt = $db->prepare("SELECT id FROM migrations WHERE name = ?");
    $stmt->execute([$name]);
    if ($stmt->fetch()) continue;

    try {
        $migration($db);
        $stmt = $db->prepare("INSERT INTO migrations (name) VALUES (?)");
        $stmt->execute([$name]);
        $executed[] = $name;
    } catch (Exception $e) {
        error_log("Legacy Migration {$name} failed: " . $e->getMessage());
    }
}

// 2. Run SQL File Migrations
$migrationDir = __DIR__ . '/../database/migrations';
if (is_dir($migrationDir)) {
    $files = glob($migrationDir . '/*.sql');
    sort($files); // Ensure order

    foreach ($files as $file) {
        $name = basename($file);
        
        $stmt = $db->prepare("SELECT id FROM migrations WHERE name = ?");
        $stmt->execute([$name]);
        if ($stmt->fetch()) continue;

        try {
            $sql = file_get_contents($file);
            $db->exec($sql);
            
            $stmt = $db->prepare("INSERT INTO migrations (name) VALUES (?)");
            $stmt->execute([$name]);
            $executed[] = $name;
        } catch (Exception $e) {
            error_log("SQL Migration {$name} failed: " . $e->getMessage());
        }
    }
}

// Only output if called directly
if ($showOutput && !empty($executed)) {
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'migrations' => $executed]);
    exit;
}
