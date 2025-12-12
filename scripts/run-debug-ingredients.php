<?php
/**
 * Debug: Check ingredients in database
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

echo "<pre>";
echo "=== DATABASE DEBUG ===\n\n";

// Check categories
echo "=== CATEGORIES ===\n";
$stmt = $db->query("SELECT * FROM ingredient_categories ORDER BY sort_order");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo "{$row['id']}: {$row['name']} ({$row['name_de']})\n";
}

// Check ingredients per category
echo "\n=== INGREDIENTS PER CATEGORY ===\n";
$stmt = $db->query("
    SELECT ic.name, ic.name_de, COUNT(i.id) as count
    FROM ingredient_categories ic
    LEFT JOIN ingredients i ON i.category_id = ic.id
    GROUP BY ic.id
    ORDER BY ic.sort_order
");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo "{$row['name_de']}: {$row['count']}\n";
}

// Show all meat ingredients
echo "\n=== ALL MEAT INGREDIENTS ===\n";
$stmt = $db->query("
    SELECT i.id, i.name_de, i.category_id, i.is_active, ic.name as cat_name
    FROM ingredients i
    JOIN ingredient_categories ic ON ic.id = i.category_id
    WHERE ic.name = 'meat'
    ORDER BY i.name_de
");
$count = 0;
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo "{$row['id']}: {$row['name_de']} (is_active: {$row['is_active']})\n";
    $count++;
}
echo "\nTotal meat: $count\n";

// Show total ingredients
echo "\n=== TOTAL INGREDIENTS ===\n";
$stmt = $db->query("SELECT COUNT(*) as total FROM ingredients");
$total = $stmt->fetchColumn();
echo "Total: $total\n";

// Check for duplicate category IDs
echo "\n=== CATEGORY ID CHECK ===\n";
$stmt = $db->query("SELECT id, name FROM ingredient_categories WHERE name = 'meat'");
$row = $stmt->fetch(PDO::FETCH_ASSOC);
echo "Meat category ID: " . ($row ? $row['id'] : 'NOT FOUND') . "\n";

echo "\n=== DONE ===\n";
echo "</pre>";
