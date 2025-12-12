<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

$config = require __DIR__ . '/../config/config.php';
if (file_exists(__DIR__ . '/../config/config.local.php')) {
    $localConfig = require __DIR__ . '/../config/config.local.php';
    $config = array_replace_recursive($config, $localConfig);
}

$db = new PDO('sqlite:' . $config['database']['path']);

echo "<pre>";

// Same query as API
$sql = "SELECT i.*, ic.name_de as category_name
        FROM ingredients i
        JOIN ingredient_categories ic ON ic.id = i.category_id
        WHERE i.is_active = 1
        ORDER BY i.name_de LIMIT 500";

$stmt = $db->query($sql);
$ingredients = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "Total ingredients returned: " . count($ingredients) . "\n\n";

// Count per category
$perCat = [];
foreach ($ingredients as $ing) {
    $cat = $ing['category_name'];
    $perCat[$cat] = ($perCat[$cat] ?? 0) + 1;
}

echo "Per category:\n";
foreach ($perCat as $cat => $count) {
    echo "  $cat: $count\n";
}

echo "</pre>";
