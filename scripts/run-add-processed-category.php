<?php
/**
 * Add "Verarbeitete Lebensmittel" category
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
echo "=== ADDING PROCESSED FOODS CATEGORY ===\n\n";

// Check if category exists
$stmt = $db->query("SELECT id FROM ingredient_categories WHERE name = 'processed'");
if ($stmt->fetch()) {
    echo "Category 'processed' already exists.\n";
} else {
    // Add new category after meat (sort_order 1.5 -> will be 2)
    $db->exec("UPDATE ingredient_categories SET sort_order = sort_order + 1 WHERE sort_order >= 2");
    $db->exec("INSERT INTO ingredient_categories (name, name_de, icon, sort_order) VALUES ('processed', 'Verarbeitete Lebensmittel', '🥓', 2)");
    echo "Added category: Verarbeitete Lebensmittel\n";
}

// Get the processed category ID
$stmt = $db->query("SELECT id FROM ingredient_categories WHERE name = 'processed'");
$processedCatId = $stmt->fetchColumn();

// Get meat category ID
$stmt = $db->query("SELECT id FROM ingredient_categories WHERE name = 'meat'");
$meatCatId = $stmt->fetchColumn();

// Move processed products from meat to processed category
$processedProducts = [
    'Frankfurter', 'Blutwurst', 'Käsekrainer', 'Geselchtes', 'Leberkäse',
    'Speck', 'Schinken', 'Bratwurst', 'Wiener', 'Debreziner', 'Knacker',
    'Extrawurst', 'Krakauer', 'Landjäger', 'Verhackert', 'Grammeln',
    'Leberwurst', 'Presswurst', 'Blunzn', 'Surfleisch', 'Selchfleisch',
    'Bauchspeck', 'Karreespeck', 'Prosciutto', 'Pancetta', 'Salami'
];

echo "\n=== MOVING PROCESSED PRODUCTS ===\n";
$moved = 0;

foreach ($processedProducts as $product) {
    $stmt = $db->prepare("UPDATE ingredients SET category_id = ? WHERE category_id = ? AND name_de LIKE ?");
    $stmt->execute([$processedCatId, $meatCatId, "%$product%"]);
    if ($stmt->rowCount() > 0) {
        echo "Moved: $product\n";
        $moved += $stmt->rowCount();
    }
}

echo "\nTotal moved: $moved products\n";

// Show categories
echo "\n=== CATEGORIES ===\n";
$stmt = $db->query("SELECT ic.*, COUNT(i.id) as count FROM ingredient_categories ic LEFT JOIN ingredients i ON i.category_id = ic.id GROUP BY ic.id ORDER BY ic.sort_order");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo "{$row['sort_order']}. {$row['name_de']} ({$row['name']}): {$row['count']} products\n";
}

echo "\n=== DONE ===\n";
echo "Delete this file after running!\n";
echo "</pre>";
