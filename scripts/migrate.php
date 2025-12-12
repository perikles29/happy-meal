<?php
/**
 * Auto Migration Script
 * Runs automatically on first request after deployment
 */

// Prevent direct access output
if (!isset($db)) {
    $dbPath = __DIR__ . '/../database/familymeal.db';
    if (!file_exists($dbPath)) {
        return;
    }
    $db = new PDO('sqlite:' . $dbPath);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $showOutput = true;
} else {
    $showOutput = false;
}

$migrations = [];

// Migration 001: Remove unnecessary categories
$migrations['001_remove_categories'] = function($db) {
    // Check if beverages category still exists
    $stmt = $db->query("SELECT id FROM ingredient_categories WHERE name = 'beverages'");
    if (!$stmt->fetch()) {
        return 'Already done';
    }

    // Delete ingredients in these categories
    $db->exec("DELETE FROM ingredients WHERE category_id IN (
        SELECT id FROM ingredient_categories WHERE name IN ('beverages', 'spices', 'sauces', 'other')
    )");

    // Clean up orphaned preferences
    $db->exec("DELETE FROM profile_ingredient_preferences WHERE ingredient_id NOT IN (SELECT id FROM ingredients)");

    // Clean up recipe ingredients
    $db->exec("DELETE FROM recipe_ingredients WHERE ingredient_id NOT IN (SELECT id FROM ingredients)");

    // Delete the categories
    $db->exec("DELETE FROM ingredient_categories WHERE name IN ('beverages', 'spices', 'sauces', 'other')");

    return 'Removed categories: beverages, spices, sauces, other';
};

// Create migrations table if not exists
$db->exec("CREATE TABLE IF NOT EXISTS migrations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT UNIQUE NOT NULL,
    executed_at DATETIME DEFAULT CURRENT_TIMESTAMP
)");

// Run pending migrations
$migrationResults = [];
foreach ($migrations as $name => $migration) {
    $stmt = $db->prepare("SELECT id FROM migrations WHERE name = ?");
    $stmt->execute([$name]);

    if ($stmt->fetch()) {
        continue; // Already executed
    }

    try {
        $result = $migration($db);
        $stmt = $db->prepare("INSERT INTO migrations (name) VALUES (?)");
        $stmt->execute([$name]);
        $migrationResults[$name] = $result;
    } catch (Exception $e) {
        error_log("Migration {$name} failed: " . $e->getMessage());
    }
}

// Only output if called directly
if ($showOutput && !empty($migrationResults)) {
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'migrations' => $migrationResults]);
    exit;
}
