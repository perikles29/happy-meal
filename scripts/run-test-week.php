<?php
/**
 * Test WEEK meal plan generation with batch processing
 * This generates 7 days sequentially and saves them to DB
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);
set_time_limit(600); // 10 minutes timeout (7 days x ~30s each)

$config = require __DIR__ . '/../config/config.php';
if (file_exists(__DIR__ . '/../config/config.local.php')) {
    $localConfig = require __DIR__ . '/../config/config.local.php';
    $config = array_replace_recursive($config, $localConfig);
}

require __DIR__ . '/../vendor/autoload.php';

use App\Services\MealPlanGenerator;

$db = new PDO('sqlite:' . $config['database']['path']);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "<pre style='font-family: monospace; font-size: 12px;'>";
echo "=== WEEKLY MEAL PLAN GENERATOR TEST ===\n\n";

// Get first family
$stmt = $db->query("SELECT id, family_name FROM families LIMIT 1");
$family = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$family) {
    die("Keine Familie gefunden!\n");
}

echo "Familie: {$family['family_name']} (ID: {$family['id']})\n\n";

// Check API key
if (empty($config['anthropic']['api_key']) || $config['anthropic']['api_key'] === 'sk-ant-xxxxx') {
    die("ERROR: Anthropic API Key nicht konfiguriert!\n");
}

echo "API Key: " . substr($config['anthropic']['api_key'], 0, 15) . "...\n";
echo "Model: " . ($config['anthropic']['model'] ?? 'claude-sonnet-4-20250514') . "\n\n";

// Calculate week start (Monday of current week)
$weekStart = date('Y-m-d', strtotime('monday this week'));
echo "Wochenstart: $weekStart\n\n";

try {
    $generator = new MealPlanGenerator($db, $config);

    echo "=== STARTE WOCHENPLAN-GENERIERUNG ===\n";
    echo "7 Tage werden nacheinander generiert (~30s pro Tag)...\n";
    echo "Geschätzte Gesamtdauer: ~3-4 Minuten\n\n";

    flush(); // Force output to browser

    $startTime = microtime(true);

    // Generate week plan with batch processing
    $result = $generator->generateWeekPlanBatch($family['id'], $weekStart, true);

    $totalDuration = round(microtime(true) - $startTime, 2);

    echo "\n=== ERGEBNIS ===\n\n";
    echo "Meal Plan ID: {$result['meal_plan_id']}\n";
    echo "Woche: {$result['week_start']} bis {$result['week_end']}\n";
    echo "Tage generiert: {$result['days_generated']}/7\n";
    echo "Fehler: {$result['days_failed']}\n";
    echo "Gesamtkosten: €" . number_format($result['total_cost'], 2) . "\n";
    echo "Gesamtdauer: {$totalDuration}s\n\n";

    if (!empty($result['errors'])) {
        echo "=== FEHLER ===\n";
        foreach ($result['errors'] as $err) {
            echo "- {$err['date']}: {$err['error']}\n";
        }
        echo "\n";
    }

    // Show summary per day
    echo "=== TAGESÜBERSICHT ===\n";
    foreach ($result['days'] as $day) {
        $date = $day['date'] ?? 'unknown';
        $dayName = $day['day_name'] ?? '';
        $cost = $day['day_summary']['total_cost'] ?? 0;
        $meals = array_keys($day['meals'] ?? []);
        echo "$dayName ($date): €" . number_format($cost, 2) . " - " . implode(', ', $meals) . "\n";
    }

    echo "\n=== GESPEICHERT IN DATENBANK ===\n";

    // Show what was saved
    $stmt = $db->prepare("SELECT COUNT(*) FROM generated_day_plans WHERE family_id = ?");
    $stmt->execute([$family['id']]);
    $dayPlans = $stmt->fetchColumn();
    echo "generated_day_plans: $dayPlans Einträge\n";

    $stmt = $db->prepare("SELECT COUNT(*) FROM generated_recipes WHERE family_id = ?");
    $stmt->execute([$family['id']]);
    $recipes = $stmt->fetchColumn();
    echo "generated_recipes (Cache): $recipes Einträge\n";

    $stmt = $db->prepare("SELECT COUNT(*) FROM meal_plans WHERE family_id = ?");
    $stmt->execute([$family['id']]);
    $mealPlans = $stmt->fetchColumn();
    echo "meal_plans: $mealPlans Einträge\n";

} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n\n";
    echo "Stack trace:\n" . $e->getTraceAsString() . "\n";
}

echo "\n=== DONE ===\n";
echo "</pre>";
