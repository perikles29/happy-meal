<?php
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
echo "=== PROFILE ALLERGY DEBUG ===\n\n";

// Check table structure
echo "=== PROFILES TABLE COLUMNS ===\n";
$stmt = $db->query("PRAGMA table_info(profiles)");
$columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($columns as $col) {
    if (str_starts_with($col['name'], 'allergy_')) {
        echo "  {$col['name']} ({$col['type']}) default: {$col['dflt_value']}\n";
    }
}

// Check a profile
echo "\n=== FIRST PROFILE WITH ALLERGIES ===\n";
$stmt = $db->query("SELECT * FROM profiles LIMIT 1");
$profile = $stmt->fetch(PDO::FETCH_ASSOC);

if ($profile) {
    echo "Profile: {$profile['display_name']} (ID: {$profile['id']})\n\n";
    foreach ($profile as $key => $value) {
        if (str_starts_with($key, 'allergy_')) {
            echo "  $key: " . ($value === null ? 'NULL' : $value) . "\n";
        }
    }
} else {
    echo "No profiles found!\n";
}

// Test update
echo "\n=== TEST: Update allergy_gluten to 1 ===\n";
if ($profile) {
    $db->exec("UPDATE profiles SET allergy_gluten = 1 WHERE id = {$profile['id']}");
    $stmt = $db->query("SELECT allergy_gluten FROM profiles WHERE id = {$profile['id']}");
    $result = $stmt->fetchColumn();
    echo "allergy_gluten after update: $result\n";

    // Reset
    $db->exec("UPDATE profiles SET allergy_gluten = 0 WHERE id = {$profile['id']}");
}

echo "\n=== DONE ===\n";
echo "</pre>";
