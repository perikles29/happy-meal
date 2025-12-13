<?php
/**
 * Migration: Add family ownership to ingredients and recipes
 *
 * Run this script once on the server to add family_id columns.
 * family_id = NULL means system/global (read-only)
 * family_id = X means owned by family X (editable by that family)
 *
 * Usage: Open in browser or run via CLI
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<pre style='font-family: monospace;'>\n";
echo "=== Migration: Add Family Ownership ===\n\n";

// Load config
$config = require __DIR__ . '/../config/config.php';
if (file_exists(__DIR__ . '/../config/config.local.php')) {
    $localConfig = require __DIR__ . '/../config/config.local.php';
    $config = array_replace_recursive($config, $localConfig);
}

try {
    $db = new PDO('sqlite:' . $config['database']['path']);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Check if columns already exist
    $columns = $db->query("PRAGMA table_info(ingredients)")->fetchAll(PDO::FETCH_ASSOC);
    $hasColumn = false;
    foreach ($columns as $col) {
        if ($col['name'] === 'family_id') {
            $hasColumn = true;
            break;
        }
    }

    if ($hasColumn) {
        echo "✓ Column 'family_id' already exists in 'ingredients' table.\n";
    } else {
        echo "Adding 'family_id' column to 'ingredients' table... ";
        $db->exec("ALTER TABLE ingredients ADD COLUMN family_id INTEGER REFERENCES families(id) ON DELETE CASCADE");
        echo "OK\n";
    }

    // Check recipes table
    $columns = $db->query("PRAGMA table_info(recipes)")->fetchAll(PDO::FETCH_ASSOC);
    $hasColumn = false;
    foreach ($columns as $col) {
        if ($col['name'] === 'family_id') {
            $hasColumn = true;
            break;
        }
    }

    if ($hasColumn) {
        echo "✓ Column 'family_id' already exists in 'recipes' table.\n";
    } else {
        echo "Adding 'family_id' column to 'recipes' table... ";
        $db->exec("ALTER TABLE recipes ADD COLUMN family_id INTEGER REFERENCES families(id) ON DELETE CASCADE");
        echo "OK\n";
    }

    // Create indexes (ignore errors if they already exist)
    echo "\nCreating indexes...\n";

    try {
        $db->exec("CREATE INDEX idx_ingredients_family ON ingredients(family_id)");
        echo "✓ Created index idx_ingredients_family\n";
    } catch (PDOException $e) {
        echo "- Index idx_ingredients_family already exists or error: " . $e->getMessage() . "\n";
    }

    try {
        $db->exec("CREATE INDEX idx_recipes_family ON recipes(family_id)");
        echo "✓ Created index idx_recipes_family\n";
    } catch (PDOException $e) {
        echo "- Index idx_recipes_family already exists or error: " . $e->getMessage() . "\n";
    }

    echo "\n=== Migration Complete! ===\n\n";

    // Show stats
    $systemIngredients = $db->query("SELECT COUNT(*) FROM ingredients WHERE family_id IS NULL")->fetchColumn();
    $systemRecipes = $db->query("SELECT COUNT(*) FROM recipes WHERE family_id IS NULL")->fetchColumn();

    echo "Current data:\n";
    echo "- System ingredients (family_id = NULL): $systemIngredients\n";
    echo "- System recipes (family_id = NULL): $systemRecipes\n";
    echo "\nAll existing data remains as SYSTEM (read-only for families).\n";
    echo "New AI-generated recipes/ingredients will be owned by the family.\n";

} catch (PDOException $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    exit(1);
}

echo "</pre>\n";
