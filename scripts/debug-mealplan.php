<?php
/**
 * Debug full meal plan generation
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);
set_time_limit(180);

$config = require __DIR__ . '/../config/config.php';
if (file_exists(__DIR__ . '/../config/config.local.php')) {
    $localConfig = require __DIR__ . '/../config/config.local.php';
    $config = array_replace_recursive($config, $localConfig);
}

require __DIR__ . '/../vendor/autoload.php';

use App\Services\MealPlanGenerator;

echo "<pre style='font-family: monospace; font-size: 11px; white-space: pre-wrap;'>";
echo "=== DEBUG MEAL PLAN GENERATION ===\n\n";

$db = new PDO('sqlite:' . $config['database']['path']);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$familyId = 1;
$date = '2025-12-09';

// Get family profiles
$stmt = $db->prepare("
    SELECT p.*,
           CAST((julianday('now') - julianday(p.birth_date)) / 365.25 AS INTEGER) as age
    FROM profiles p
    WHERE p.family_id = ? AND p.is_active = 1
");
$stmt->execute([$familyId]);
$profiles = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "=== PROFILES ===\n";
echo "Count: " . count($profiles) . "\n";
foreach ($profiles as $p) {
    echo "- {$p['display_name']}: {$p['target_calories']} kcal, Age: {$p['age']}\n";
}

if (empty($profiles)) {
    die("\nERROR: Keine Profile gefunden für Family ID $familyId\n");
}

// Check for NULL values that might break the prompt
echo "\n=== CHECKING FOR NULL VALUES ===\n";
foreach ($profiles as $i => $p) {
    $nullFields = [];
    foreach (['display_name', 'current_weight_kg', 'height_cm', 'target_calories', 'target_protein_g'] as $field) {
        if (empty($p[$field])) {
            $nullFields[] = $field;
        }
    }
    if (!empty($nullFields)) {
        echo "Profile {$p['display_name']}: MISSING " . implode(', ', $nullFields) . "\n";
    } else {
        echo "Profile {$p['display_name']}: OK\n";
    }
}

// Test generation
echo "\n=== STARTING GENERATION ===\n";
echo "This may take 30-60 seconds...\n\n";

try {
    $generator = new MealPlanGenerator($db, $config);

    $startTime = microtime(true);
    $plan = $generator->generateDayPlan($familyId, $date);
    $duration = round(microtime(true) - $startTime, 2);

    echo "=== SUCCESS in {$duration}s ===\n\n";
    echo json_encode($plan, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

} catch (Exception $e) {
    echo "=== ERROR ===\n";
    echo "Message: " . $e->getMessage() . "\n\n";
    echo "Stack trace:\n" . $e->getTraceAsString() . "\n";
}

echo "\n\n=== DONE ===\n";
echo "</pre>";
