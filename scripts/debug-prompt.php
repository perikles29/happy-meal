<?php
/**
 * Debug the prompt being sent to Claude
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);

$config = require __DIR__ . '/../config/config.php';
if (file_exists(__DIR__ . '/../config/config.local.php')) {
    $localConfig = require __DIR__ . '/../config/config.local.php';
    $config = array_replace_recursive($config, $localConfig);
}

require __DIR__ . '/../vendor/autoload.php';

$db = new PDO('sqlite:' . $config['database']['path']);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "<pre style='font-family: monospace; font-size: 11px; white-space: pre-wrap;'>";

$familyId = 1;
$date = $_GET['date'] ?? '2025-12-08';

// Check what recipes are stored for this week
$weekStart = date('Y-m-d', strtotime('monday this week', strtotime($date)));

echo "=== CHECKING STORED DAY PLANS ===\n";
echo "Date: $date\n";
echo "Week Start: $weekStart\n\n";

$stmt = $db->prepare("
    SELECT plan_date, plan_data FROM generated_day_plans
    WHERE family_id = ?
    AND plan_date >= ?
    AND plan_date < ?
    ORDER BY plan_date
");
$stmt->execute([$familyId, $weekStart, $date]);

$usedRecipes = [];
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo "Day: {$row['plan_date']}\n";
    $data = json_decode($row['plan_data'], true);
    if (!empty($data['meals'])) {
        foreach ($data['meals'] as $type => $meal) {
            if (!empty($meal['name'])) {
                echo "  - $type: {$meal['name']}\n";
                $usedRecipes[] = $meal['name'];
            }
        }
    }
    echo "\n";
}

echo "=== EXCLUDE LIST ===\n";
echo "Count: " . count($usedRecipes) . "\n";
echo implode(', ', $usedRecipes) . "\n\n";

echo "=== LENGTH CHECK ===\n";
$excludeText = implode(', ', $usedRecipes);
echo "Exclude text length: " . strlen($excludeText) . " chars\n";

echo "</pre>";
