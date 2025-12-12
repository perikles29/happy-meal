<?php
/**
 * Run database migrations
 * Creates new tables for AI-generated meal plans and recipe caching
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);

$config = require __DIR__ . '/../config/config.php';
if (file_exists(__DIR__ . '/../config/config.local.php')) {
    $localConfig = require __DIR__ . '/../config/config.local.php';
    $config = array_replace_recursive($config, $localConfig);
}

$db = new PDO('sqlite:' . $config['database']['path']);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "<pre style='font-family: monospace; font-size: 12px;'>";
echo "=== DATABASE MIGRATION ===\n\n";

$success = 0;
$skipped = 0;
$failed = 0;

// Table 1: generated_recipes
echo "Creating generated_recipes... ";
try {
    $db->exec("
        CREATE TABLE IF NOT EXISTS generated_recipes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            family_id INTEGER NOT NULL,
            recipe_name TEXT NOT NULL,
            recipe_data TEXT NOT NULL,
            meal_type TEXT NOT NULL CHECK(meal_type IN ('breakfast', 'lunch', 'dinner', 'snack')),
            hash TEXT NOT NULL,
            times_used INTEGER DEFAULT 1,
            last_used_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            avg_rating DECIMAL(3,2),
            ai_model TEXT,
            generation_date DATE,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE CASCADE
        )
    ");
    echo "OK\n";
    $success++;
} catch (PDOException $e) {
    if (str_contains($e->getMessage(), 'already exists')) {
        echo "SKIP (exists)\n";
        $skipped++;
    } else {
        echo "FAIL: " . $e->getMessage() . "\n";
        $failed++;
    }
}

// Table 2: generated_day_plans
echo "Creating generated_day_plans... ";
try {
    $db->exec("
        CREATE TABLE IF NOT EXISTS generated_day_plans (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            family_id INTEGER NOT NULL,
            plan_date DATE NOT NULL,
            day_name TEXT,
            plan_data TEXT NOT NULL,
            status TEXT DEFAULT 'generated' CHECK(status IN ('generating', 'generated', 'active', 'completed', 'failed')),
            total_cost DECIMAL(10,2),
            ai_model TEXT,
            generation_time_seconds DECIMAL(6,2),
            rating INTEGER CHECK(rating BETWEEN 1 AND 5),
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(family_id, plan_date),
            FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE CASCADE
        )
    ");
    echo "OK\n";
    $success++;
} catch (PDOException $e) {
    if (str_contains($e->getMessage(), 'already exists')) {
        echo "SKIP (exists)\n";
        $skipped++;
    } else {
        echo "FAIL: " . $e->getMessage() . "\n";
        $failed++;
    }
}

// Table 3: meal_plan_days
echo "Creating meal_plan_days... ";
try {
    $db->exec("
        CREATE TABLE IF NOT EXISTS meal_plan_days (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            meal_plan_id INTEGER NOT NULL,
            generated_day_plan_id INTEGER NOT NULL,
            day_of_week INTEGER NOT NULL CHECK(day_of_week BETWEEN 1 AND 7),
            FOREIGN KEY (meal_plan_id) REFERENCES meal_plans(id) ON DELETE CASCADE,
            FOREIGN KEY (generated_day_plan_id) REFERENCES generated_day_plans(id) ON DELETE CASCADE
        )
    ");
    echo "OK\n";
    $success++;
} catch (PDOException $e) {
    if (str_contains($e->getMessage(), 'already exists')) {
        echo "SKIP (exists)\n";
        $skipped++;
    } else {
        echo "FAIL: " . $e->getMessage() . "\n";
        $failed++;
    }
}

// Indexes
echo "\nCreating indexes...\n";
$indexes = [
    "CREATE INDEX IF NOT EXISTS idx_generated_recipes_hash ON generated_recipes(hash)",
    "CREATE INDEX IF NOT EXISTS idx_generated_recipes_family ON generated_recipes(family_id, meal_type)",
    "CREATE INDEX IF NOT EXISTS idx_day_plans_family_date ON generated_day_plans(family_id, plan_date)",
    "CREATE INDEX IF NOT EXISTS idx_meal_plan_days ON meal_plan_days(meal_plan_id)",
];

foreach ($indexes as $idx) {
    preg_match('/idx_\w+/', $idx, $m);
    $name = $m[0] ?? 'unknown';
    echo "  $name... ";
    try {
        $db->exec($idx);
        echo "OK\n";
        $success++;
    } catch (PDOException $e) {
        echo "FAIL: " . $e->getMessage() . "\n";
        $failed++;
    }
}

echo "\n=== SUMMARY ===\n";
echo "Success: $success\n";
echo "Skipped: $skipped\n";
echo "Failed: $failed\n";

// Show new tables
echo "\n=== NEW TABLES ===\n";
$newTables = ['generated_recipes', 'generated_day_plans', 'meal_plan_days'];
foreach ($newTables as $table) {
    $exists = $db->query("SELECT name FROM sqlite_master WHERE type='table' AND name='$table'")->fetch();
    echo "- $table: " . ($exists ? "EXISTS" : "MISSING") . "\n";
}

echo "\n=== DONE ===\n";
echo "</pre>";
