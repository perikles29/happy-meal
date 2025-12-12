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
echo "=== TEST PROFILE SAVE ===\n\n";

// Get profile ID 1
$profileId = 1;

// Simulate what the controller does
$data = [
    'allergy_gluten' => true,
    'allergy_lactose' => true,
];

// Filter allowed fields (same as controller)
$allowed = ['display_name', 'gender', 'birth_date', 'height_cm', 'current_weight_kg',
            'activity_level', 'goal', 'goal_intensity', 'avatar_color',
            // Allergien
            'allergy_gluten', 'allergy_lactose', 'allergy_nuts', 'allergy_peanuts',
            'allergy_eggs', 'allergy_soy', 'allergy_fish', 'allergy_shellfish',
            'allergy_celery', 'allergy_mustard', 'allergy_sesame', 'allergy_sulfites', 'allergy_lupin'];

$updateData = array_intersect_key($data, array_flip($allowed));

echo "Input data:\n";
print_r($data);

echo "\nFiltered update data:\n";
print_r($updateData);

// Convert boolean allergy values to integers
foreach ($updateData as $key => $value) {
    if (str_starts_with($key, 'allergy_')) {
        $updateData[$key] = $value ? 1 : 0;
    }
}

echo "\nAfter boolean conversion:\n";
print_r($updateData);

// Now actually update
if (!empty($updateData)) {
    $sets = [];
    foreach ($updateData as $key => $value) {
        $sets[] = "$key = :$key";
    }
    $sql = "UPDATE profiles SET " . implode(', ', $sets) . " WHERE id = :id";
    echo "\nSQL: $sql\n";

    $stmt = $db->prepare($sql);
    $updateData['id'] = $profileId;
    $stmt->execute($updateData);

    echo "\nRows affected: " . $stmt->rowCount() . "\n";
}

// Check result
echo "\n=== PROFILE AFTER UPDATE ===\n";
$stmt = $db->query("SELECT allergy_gluten, allergy_lactose FROM profiles WHERE id = $profileId");
$result = $stmt->fetch(PDO::FETCH_ASSOC);
print_r($result);

// Reset
$db->exec("UPDATE profiles SET allergy_gluten = 0, allergy_lactose = 0 WHERE id = $profileId");
echo "\n(Reset to 0)\n";

echo "\n=== DONE ===\n";
echo "</pre>";
