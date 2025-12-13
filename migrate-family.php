<?php
/**
 * Migration: Add family ownership to ingredients and recipes
 *
 * DELETE THIS FILE AFTER RUNNING!
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<pre style='font-family: monospace;'>\n";
echo "=== Migration: Add Family Ownership ===\n\n";

$config = require __DIR__ . '/config/config.php';
if (file_exists(__DIR__ . '/config/config.local.php')) {
    $localConfig = require __DIR__ . '/config/config.local.php';
    $config = array_replace_recursive($config, $localConfig);
}

try {
    $db = new PDO('sqlite:' . $config['database']['path']);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Check ingredients table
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

    // Create indexes
    echo "\nCreating indexes...\n";

    try {
        $db->exec("CREATE INDEX idx_ingredients_family ON ingredients(family_id)");
        echo "✓ Created index idx_ingredients_family\n";
    } catch (PDOException $e) {
        echo "- Index already exists\n";
    }

    try {
        $db->exec("CREATE INDEX idx_recipes_family ON recipes(family_id)");
        echo "✓ Created index idx_recipes_family\n";
    } catch (PDOException $e) {
        echo "- Index already exists\n";
    }

    echo "\n=== Migration Complete! ===\n\n";

    $systemIngredients = $db->query("SELECT COUNT(*) FROM ingredients WHERE family_id IS NULL")->fetchColumn();
    $systemRecipes = $db->query("SELECT COUNT(*) FROM recipes WHERE family_id IS NULL")->fetchColumn();

    echo "System ingredients: $systemIngredients\n";
    echo "System recipes: $systemRecipes\n";
    echo "\n⚠️  DELETE THIS FILE NOW!\n";

} catch (PDOException $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}

echo "</pre>\n";
