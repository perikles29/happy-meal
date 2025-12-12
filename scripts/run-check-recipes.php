<?php
$config = require __DIR__ . '/../config/config.php';
if (file_exists(__DIR__ . '/../config/config.local.php')) {
    $localConfig = require __DIR__ . '/../config/config.local.php';
    $config = array_replace_recursive($config, $localConfig);
}

$db = new PDO('sqlite:' . $config['database']['path']);

echo "<pre>";
echo "=== RECIPES CHECK ===\n\n";

$stmt = $db->query("SELECT COUNT(*) FROM recipes");
$count = $stmt->fetchColumn();
echo "Rezepte in DB: $count\n";

if ($count > 0) {
    echo "\nBeispiele:\n";
    $stmt = $db->query("SELECT id, name_de, meal_type, calories_per_serving FROM recipes LIMIT 5");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo "- {$row['name_de']} ({$row['meal_type']}) - {$row['calories_per_serving']} kcal\n";
    }
}

echo "</pre>";
